<?php

namespace Tests\Unit;

use ZipArchive;
use App\Models\Key;
use App\Models\Game;
use Tests\TestCase;
use App\Models\File;
use App\Models\Tile;
use App\Models\Note;
use App\Models\Syllable;
use Google\Service\Drive;
use App\Models\GameSetting;
use App\Models\LanguagePack;
use App\Models\LanguageSetting;
use App\Enums\ExportStatus;
use App\Enums\LangInfoEnum;
use App\Enums\GameSettingEnum;
use App\Services\LogToDatabaseService;
use App\Services\GenerateZipExportService;
use App\Services\ExportSheetService;
use App\Services\GoogleService;
use Google\Service\Sheets;
use Mockery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

class ExportServiceTest extends TestCase
{
    use RefreshDatabase;

    private LanguagePack $languagePack;

    protected function setUp(): void
    {
        parent::setUp();

        $this->languagePack = LanguagePack::factory()->create();

        LanguageSetting::create([
            'languagepackid' => $this->languagePack->id,
            'name' => LangInfoEnum::LANG_NAME_LOCAL->value,
            'value' => 'TestLang'
        ]);
    }

    public function test_settings_export_preserves_new_defaults(): void
    {
        $service = new GenerateZipExportService($this->languagePack);
        $path = $service->generateSettingsFile('aa_settings.txt', new ZipArchive(), 'testApp');
        $content = file_get_contents($path);

        $this->assertStringContainsString("17. Can the player make additional attempts after an initial incorrect response?\tFALSE\n", $content);
        $this->assertStringContainsString("18. Italy Deck Size\t54\n", $content);
        $this->assertStringContainsString("19. Selection Method for Word Search\t2\n", $content);
        $this->assertStringContainsString("20. Stand-in base for combining tiles\t \n", $content);
        $this->assertStringContainsString("21. Minimum milliseconds on splash screen\t0\n", $content);
        $this->assertStringContainsString("22. View memory cards for _ milliseconds\t800\n", $content);
    }

    public function test_space_placeholder_is_converted_to_empty_space_in_tiles_export(): void
    {
        Tile::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'value' => '[space]',
            'upper' => '[space]',
            'or_1' => '[space]',
            'or_2' => 'a',
            'or_3' => '[space]',
        ]);

        $zip = new ZipArchive();
        $exportService = new GenerateZipExportService($this->languagePack);
        $filePath = $exportService->generateTilesFile('aa_gametiles.txt', $zip, 'testApp');

        $content = file_get_contents($filePath);
        $lines = explode("\n", trim($content));
        
        $this->assertGreaterThan(1, count($lines));
        $columns = explode("\t", $lines[1]);

        // Columns: tiles, Or1, Or2, Or3, Type, AudioName, Upper...
        $this->assertEquals(' ', $columns[0]); // Tile value
        $this->assertEquals(' ', $columns[1]); // Or1
        $this->assertEquals('a', $columns[2]); // Or2
        $this->assertEquals(' ', $columns[3]); // Or3
        $this->assertEquals(' ', $columns[6]); // Upper
        $this->assertSame('-', $columns[11]); // No iconic word is configured.
        $this->assertSame('0', $columns[12]);
        $this->assertCount(17, $columns);
    }

    public function test_space_placeholder_is_converted_to_empty_space_in_syllables_export(): void
    {
        Syllable::create([
            'languagepackid' => $this->languagePack->id,
            'value' => '[space]',
            'or_1' => '[space]',
            'or_2' => 'ba',
            'or_3' => '[space]',
            'color' => 1
        ]);

        $zip = new ZipArchive();
        $exportService = new GenerateZipExportService($this->languagePack);
        $filePath = $exportService->generateSyllablesFile('aa_syllables.txt', $zip, 'testApp');

        $content = file_get_contents($filePath);
        $lines = explode("\n", trim($content));

        $this->assertGreaterThan(1, count($lines));
        $columns = explode("\t", $lines[1]);

        // Columns: Syllable, Or1, Or2, Or3...
        $this->assertEquals(' ', $columns[0]); // Syllable value
        $this->assertEquals(' ', $columns[1]); // Or1
        $this->assertEquals('ba', $columns[2]); // Or2
        $this->assertEquals(' ', $columns[3]); // Or3
        $this->assertSame('1', $columns[6]);
        $this->assertCount(7, $columns);
        $this->assertSame("Syllable\tOr1\tOr2\tOr3\tSyllableAudioName\tDuration\tColor", $lines[0]);
    }

    public function test_tiles_export_includes_secondary_audio(): void
    {
        $dir = "languagepacks/{$this->languagePack->id}/res/raw";
        $name = 'tile_second_'.bin2hex(random_bytes(6)).'.mp3';
        Storage::disk('public')->put("{$dir}/{$name}", 'secondary audio');
        $file = File::create(['name' => $name, 'file_path' => "/storage/{$dir}/{$name}"]);
        Tile::factory()->create(['languagepackid' => $this->languagePack->id, 'file2_id' => $file->id]);
        $zipPath = tempnam(sys_get_temp_dir(), 'tile-zip-');
        $zip = new ZipArchive();
        try {
            $this->assertTrue($zip->open($zipPath, ZipArchive::OVERWRITE));
            (new GenerateZipExportService($this->languagePack))->generateTilesFile('aa_gametiles.txt', $zip, 'testapp');
            $zip->close();
            $this->assertTrue($zip->open($zipPath));
            $this->assertSame('secondary audio', $zip->getFromName("testapp/res/raw/{$name}"));
            $zip->close();
        } finally {
            @unlink($zipPath);
            Storage::disk('public')->delete("{$dir}/{$name}");
        }
    }

    public function test_embedded_space_placeholder_is_converted_in_syllables_export(): void
    {
        Syllable::create([
            'languagepackid' => $this->languagePack->id,
            'value' => 'Ku[space]',
            'or_1' => 'Ku[space]',
            'or_2' => 'ba',
            'or_3' => '[space]ka',
            'color' => 1
        ]);

        $zip = new ZipArchive();
        $exportService = new GenerateZipExportService($this->languagePack);
        $filePath = $exportService->generateSyllablesFile('aa_syllables.txt', $zip, 'testApp');

        $content = file_get_contents($filePath);
        $lines = explode("\n", trim($content));

        $this->assertGreaterThan(1, count($lines));
        $columns = explode("\t", $lines[1]);

        $this->assertEquals('Ku ', $columns[0]);
        $this->assertEquals('Ku ', $columns[1]);
        $this->assertEquals('ba', $columns[2]);
        $this->assertEquals(' ka', $columns[3]);
    }

    public function test_uppercase_space_placeholder_is_converted_to_empty_space(): void
    {
        Tile::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'value' => '[SPACE]',
            'upper' => '[SPACE]',
            'or_1' => '[SPACE]',
            'or_2' => 'b',
            'or_3' => '[SPACE]',
        ]);

        $zip = new ZipArchive();
        $exportService = new GenerateZipExportService($this->languagePack);
        $filePath = $exportService->generateTilesFile('aa_gametiles.txt', $zip, 'testApp');

        $content = file_get_contents($filePath);
        $lines = explode("\n", trim($content));

        $this->assertGreaterThan(1, count($lines));
        $columns = explode("\t", $lines[1]);

        $this->assertEquals(' ', $columns[0]); // Tile value
        $this->assertEquals(' ', $columns[1]); // Or1
        $this->assertEquals(' ', $columns[3]); // Or3
        $this->assertEquals(' ', $columns[6]); // Upper
    }

    public function test_space_placeholder_is_converted_to_empty_space_in_keyboard_export(): void
    {
        Key::create([
            'languagepackid' => $this->languagePack->id,
            'value' => '[space]',
            'color' => '4',
        ]);

        $exportService = new GenerateZipExportService($this->languagePack);
        $filePath = $exportService->generateKeyboardFile('aa_keyboard.txt');

        $content = file_get_contents($filePath);
        $lines = explode("\n", trim($content));

        $this->assertGreaterThan(1, count($lines));
        $columns = explode("\t", $lines[1]);

        $this->assertEquals(' ', $columns[0]);
        $this->assertEquals('4', $columns[1]);
    }

    public function test_notes_are_written_to_the_zip_export_with_defaults_for_missing_timestamps(): void
    {
        $note = Note::create([
            'languagepackid' => $this->languagePack->id,
            'text' => "first\r\nline\nnext\rlast\tpart",
        ]);
        Note::create([
            'languagepackid' => $this->languagePack->id,
            'text' => 'second note',
        ]);

        $exportService = new GenerateZipExportService($this->languagePack);
        $filePath = $exportService->generateNotesFile('aa_notes.txt');

        $content = file_get_contents($filePath);
        $lines = explode("\n", trim($content));

        $this->assertCount(3, $lines); // header + 2 notes

        $firstColumns = explode("\t", $lines[1]);
        $this->assertEquals('1', $firstColumns[0]);
        $this->assertEquals('first line next last part', $firstColumns[1]);
        $this->assertCount(4, $firstColumns);
        $this->assertSame("first\r\nline\nnext\rlast\tpart", $note->fresh()->text);
        $this->assertNotEmpty($firstColumns[2]); // created_at defaulted
        $this->assertNotEmpty($firstColumns[3]); // updated_at defaulted

        $secondColumns = explode("\t", $lines[2]);
        $this->assertEquals('2', $secondColumns[0]);
        $this->assertEquals('second note', $secondColumns[1]);
    }

    public function test_google_services_file_is_uploaded_to_drive_root(): void
    {
        Storage::disk('public')->put("languagepacks/{$this->languagePack->id}/res/raw/google_services.json", '{"project_info":{}}');

        $file = File::create([
            'name' => 'google_services.json',
            'file_path' => "/storage/languagepacks/{$this->languagePack->id}/res/raw/google_services.json",
        ]);

        GameSetting::create([
            'languagepackid' => $this->languagePack->id,
            'name' => GameSettingEnum::GOOGLE_SERVICES_JSON->value,
            'value' => (string) $file->id,
        ]);

        $exportService = new ExportSheetService($this->languagePack, 'token', 'drive-root-folder');

        $fakeFilesApi = new class {
            public array $calls = [];
            public array $deleted = [];

            public function create($metadata, array $options)
            {
                $this->calls[] = [
                    'metadata' => $metadata,
                    'options' => $options,
                ];

                return (object) ['id' => 'uploaded-file-id'];
            }

            public function listFiles(array $options)
            {
                return (object) [
                    'files' => [
                        (object) ['id' => 'old-google-services-id'],
                    ],
                ];
            }

            public function delete(string $id, array $options)
            {
                $this->deleted[] = [
                    'id' => $id,
                    'options' => $options,
                ];
            }
        };

        $fakeDriveService = new class($fakeFilesApi) extends Drive {
            public function __construct(private object $fakeFilesApi)
            {
                $this->files = $this->fakeFilesApi;
            }
        };

        $this->setProtectedProperty($exportService, 'driveService', $fakeDriveService);
        $this->setProtectedProperty($exportService, 'logService', new class extends LogToDatabaseService {
            public array $calls = [];

            public function __construct()
            {
            }

            public function handle(string $message, ExportStatus $status): void
            {
                $this->calls[] = compact('message', 'status');
            }
        });

        $method = new \ReflectionMethod(ExportSheetService::class, 'uploadGoogleServicesFileToDriveRoot');
        $method->setAccessible(true);
        $method->invoke($exportService);

        $calls = $fakeFilesApi->calls;
        $deleted = $fakeFilesApi->deleted;

        $this->assertCount(1, $deleted);
        $this->assertSame('old-google-services-id', $deleted[0]['id']);
        $this->assertCount(1, $calls);
        $this->assertSame('google-services.json', $calls[0]['metadata']->name);
        $this->assertSame(['drive-root-folder'], $calls[0]['metadata']->parents);
        $this->assertSame('application/json', $calls[0]['options']['mimeType']);
        $this->assertSame('{"project_info":{}}', $calls[0]['options']['data']);
    }

    public function test_google_services_file_is_added_to_zip_root(): void
    {
        Storage::disk('public')->put("languagepacks/{$this->languagePack->id}/res/raw/custom_google_services.json", '{"project_info":{"project_id":"demo"}}');

        $file = File::create([
            'name' => 'custom_google_services.json',
            'file_path' => "/storage/languagepacks/{$this->languagePack->id}/res/raw/custom_google_services.json",
        ]);

        GameSetting::create([
            'languagepackid' => $this->languagePack->id,
            'name' => GameSettingEnum::GOOGLE_SERVICES_JSON->value,
            'value' => (string) $file->id,
        ]);

        GameSetting::create([
            'languagepackid' => $this->languagePack->id,
            'name' => GameSettingEnum::APP_ID->value,
            'value' => 'testapp',
        ]);

        $zipPath = (new GenerateZipExportService($this->languagePack))->handle();

        $zip = new ZipArchive();
        $zip->open($zipPath);

        $this->assertNotFalse($zip->locateName('testapp/google-services.json'));
        $this->assertSame('{"project_info":{"project_id":"demo"}}', $zip->getFromName('testapp/google-services.json'));

        $zip->close();
    }


    /** @test */
    public function games_file_includes_look_back_window_req_accuracy_and_min_attempts(): void
    {
        Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'order' => 1,
            'include' => true,
            'look_back_window' => 15,
            'req_accuracy' => 0.85,
            'min_attempts' => 25,
        ]);

        $exportService = new GenerateZipExportService($this->languagePack);
        $zip = new ZipArchive();
        $gamesFile = $exportService->generateGamesFile('aa_games.txt', $zip, 'testzip');
        $content = file_get_contents($gamesFile);

        $this->assertStringContainsString("LookBackWindow\tReqAccuracy\tMinAttempts\tDoorTextColor", $content);
        $this->assertStringContainsString("\t15\t85\t25\t-\n", $content);
        $this->assertStringNotContainsString('Friendly Name', $content);
    }

    public function test_zip_exports_only_included_game_audio_and_references_its_filename(): void
    {
        $suffix = bin2hex(random_bytes(6));
        $dir = "languagepacks/{$this->languagePack->id}/res/raw";
        $includedName = "included_{$suffix}.mp3";
        $excludedName = "excluded_{$suffix}.mp3";
        Storage::disk('local')->put("public/{$dir}/{$includedName}", 'included audio');
        Storage::disk('local')->put("public/{$dir}/{$excludedName}", 'excluded audio');
        $included = File::create(['name' => 'included.mp3', 'file_path' => "/storage/{$dir}/{$includedName}"]);
        $excluded = File::create(['name' => 'excluded.mp3', 'file_path' => "/storage/{$dir}/{$excludedName}"]);
        Game::factory()->create(['languagepackid' => $this->languagePack->id, 'include' => true, 'file_id' => $included->id]);
        Game::factory()->create(['languagepackid' => $this->languagePack->id, 'include' => false, 'file_id' => $excluded->id]);
        $zipPath = tempnam(sys_get_temp_dir(), 'game-zip-');
        $zip = new ZipArchive();

        try {
            $this->assertTrue($zip->open($zipPath, ZipArchive::OVERWRITE));
            $gamesFile = (new GenerateZipExportService($this->languagePack))->generateGamesFile('aa_games.txt', $zip, 'testapp');
            $zip->addFile($gamesFile, 'testapp/res/raw/aa_games.txt');
            $zip->close();
            $this->assertTrue($zip->open($zipPath));
            $this->assertSame('included audio', $zip->getFromName("testapp/res/raw/{$includedName}"));
            $this->assertFalse($zip->locateName("testapp/res/raw/{$excludedName}"));
            $this->assertStringContainsString(pathinfo($includedName, PATHINFO_FILENAME), $zip->getFromName('testapp/res/raw/aa_games.txt'));
            $zip->close();
        } finally {
            @unlink($zipPath);
            Storage::disk('local')->delete(["public/{$dir}/{$includedName}", "public/{$dir}/{$excludedName}"]);
        }
    }

    public function test_drive_export_uploads_game_audio_with_matching_sheet_reference(): void
    {
        Storage::fake('public');
        $path = "languagepacks/{$this->languagePack->id}/res/raw/instruction.mp3";
        Storage::disk('public')->put($path, 'game instruction audio');
        $file = File::create(['name' => 'instruction.mp3', 'file_path' => '/storage/' . $path]);
        $game = Game::factory()->create(['languagepackid' => $this->languagePack->id, 'include' => true, 'file_id' => $file->id]);
        $service = new ExportSheetService($this->languagePack, 'token', 'root');
        $google = Mockery::mock(GoogleService::class);
        $google->shouldReceive('folderExists')->once()->with('audio_instructions_optional', 'root')->andReturn(null);
        $google->shouldReceive('createFolder')->once()->with('audio_instructions_optional', 'root', true)->andReturn('audio-folder');
        $this->setProtectedProperty($service, 'googleService', $google);
        $files = new class {
            public array $calls = [];
            public function create($metadata, array $options) { $this->calls[] = [$metadata, $options]; }
        };
        $drive = new class($files) extends Drive {
            public function __construct(object $files) { $this->files = $files; }
        };
        $this->setProtectedProperty($service, 'driveService', $drive);
        $values = new class {
            public array $written = [];
            public function clear(...$args) {}
            public function update($id, $range, $body, $params) { $this->written = $body->getValues(); }
        };
        $sheets = new class($values) extends Sheets {
            public function __construct(object $values) {
                $this->spreadsheets_values = $values;
                $this->spreadsheets = new class {
                    public function get($id) { return (object) ['sheets' => [(object) ['properties' => (object) ['title' => 'games']]]]; }
                };
            }
        };
        $this->setProtectedProperty($service, 'googleSheet', $sheets);
        $this->setProtectedProperty($service, 'logService', new class extends LogToDatabaseService {
            public function __construct() {}
            public function handle(string $message, ExportStatus $status): void {}
        });

        (new \ReflectionMethod(ExportSheetService::class, 'gamesSheet'))->invoke($service, 'spreadsheet');

        $expectedName = 'game_' . str_pad($game->id, 3, '0', STR_PAD_LEFT);
        $this->assertCount(1, $files->calls);
        $this->assertSame($expectedName . '.mp3', $files->calls[0][0]->name);
        $this->assertSame(['audio-folder'], $files->calls[0][0]->parents);
        $this->assertSame('game instruction audio', $files->calls[0][1]['data']);
        $this->assertSame($expectedName, $values->written[1][4]);
    }

    private function setProtectedProperty(object $object, string $property, mixed $value): void
    {
        $reflection = new \ReflectionObject($object);
        $property = $reflection->getProperty($property);
        $property->setAccessible(true);
        $property->setValue($object, $value);
    }
}
