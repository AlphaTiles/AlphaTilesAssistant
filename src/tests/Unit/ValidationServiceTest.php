<?php
namespace Tests\Unit;

use App\Models\Key;
use Tests\TestCase;
use App\Models\File;
use App\Models\Game;
use App\Models\Resource;
use App\Enums\FileTypeEnum;
use App\Models\Tile;
use App\Models\Word;
use App\Models\Syllable;
use Illuminate\Support\Arr;
use App\Enums\ErrorTypeEnum;
use App\Enums\ErrorLevelEnum;
use App\Enums\GameSettingEnum;
use App\Enums\TabEnum;
use App\Models\GameSetting;
use App\Models\LanguagePack;
use App\Services\CountTilesService;
use App\Services\ParseWordsIntoTilesService;
use App\Services\ValidationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;


class ValidationServiceTest extends TestCase
{
    public function test_existing_oversized_media_is_reported_for_each_tab(): void
    {
        Storage::fake('public');
        $makeFile = function (string $name, int $size, ?string $type = null): File {
            $path = "languagepacks/{$this->languagePack->id}/res/raw/{$name}";
            Storage::disk('public')->put($path, str_repeat('x', $size));
            $file = new File(['name' => $name, 'file_path' => '/storage/' . $path]);
            $file->type = $type;
            $file->save();
            return $file;
        };

        $audio = $makeFile('word.mp3', 50001, FileTypeEnum::AUDIO->value);
        $image = $makeFile('word.png', 300001, FileTypeEnum::IMAGE->value);
        Word::factory()->create(['languagepackid' => $this->languagePack->id, 'audiofile_id' => $audio->id, 'imagefile_id' => $image->id]);
        $tileAudio = $makeFile('tile.mp3', 50001);
        Tile::factory()->create(['languagepackid' => $this->languagePack->id, 'file2_id' => $tileAudio->id]);
        Syllable::factory()->create(['languagepackid' => $this->languagePack->id, 'file_id' => $tileAudio->id]);
        $resourceImage = $makeFile('resource.png', 300001);
        Resource::create(['languagepackid' => $this->languagePack->id, 'name' => 'resource', 'link' => 'https://example.com', 'file_id' => $resourceImage->id]);

        foreach ([
            [TabEnum::WORD, ErrorTypeEnum::LARGE_WORD_AUDIO, 'word.mp3'],
            [TabEnum::WORD, ErrorTypeEnum::LARGE_WORD_IMAGE, 'word.png'],
            [TabEnum::TILE, ErrorTypeEnum::LARGE_TILE_AUDIO, 'tile.mp3'],
            [TabEnum::SYLLABLE, ErrorTypeEnum::LARGE_SYLLABLE_AUDIO, 'tile.mp3'],
            [TabEnum::RESOURCE, ErrorTypeEnum::LARGE_RESOURCE_IMAGE, 'resource.png'],
        ] as [$tab, $type, $filename]) {
            $errors = $this->validationService->handle($tab);
            $this->assertSame(ErrorLevelEnum::WARNING, $type->level());
            $this->assertStringContainsString($filename, $errors[$type->value][0]['value']);
        }
    }

    public function test_game_audio_size_warning_checks_existing_files_in_this_language_pack(): void
    {
        Storage::fake('public');
        $largePath = 'languagepacks/' . $this->languagePack->id . '/res/raw/game_large.mp3';
        $smallPath = 'languagepacks/' . $this->languagePack->id . '/res/raw/game_small.mp3';
        Storage::disk('public')->put($largePath, str_repeat('a', 300001));
        Storage::disk('public')->put($smallPath, str_repeat('a', 300000));
        $large = File::create(['name' => 'large.mp3', 'file_path' => '/storage/' . $largePath]);
        $small = File::create(['name' => 'small.mp3', 'file_path' => '/storage/' . $smallPath]);
        Game::factory()->create(['languagepackid' => $this->languagePack->id, 'file_id' => $large->id]);
        Game::factory()->create(['languagepackid' => $this->languagePack->id, 'file_id' => $small->id]);

        $type = ErrorTypeEnum::LARGE_GAME_AUDIO;
        $errors = $this->validationService->handle(TabEnum::GAME);
        $this->assertSame(ErrorLevelEnum::WARNING, $type->level());
        $this->assertCount(1, $errors[$type->value]);
        $this->assertStringContainsString('game_large.mp3', $errors[$type->value][0]['value']);
    }

    public function test_share_requires_a_second_row_and_is_critical(): void
    {
        $type = ErrorTypeEnum::SHARE_TOO_FEW_ROWS;
        $errors = $this->validationService->handle(TabEnum::GAME_SETTINGS);
        $this->assertArrayHasKey($type->value, $errors);
        $this->assertSame(ErrorLevelEnum::CRITICAL, $type->level());
        $this->assertSame(TabEnum::GAME_SETTINGS->name(), $errors[$type->value][0]['tab']);

        $setting = GameSetting::create([
            'languagepackid' => $this->languagePack->id,
            'name' => GameSettingEnum::SHARE_LINK->value,
            'value' => '   ',
        ]);
        $this->assertArrayHasKey($type->value, $this->validationService->handle(TabEnum::GAME_SETTINGS));

        $setting->update(['value' => 'https://example.com']);
        $this->assertArrayNotHasKey($type->value, $this->validationService->handle(TabEnum::GAME_SETTINGS));
    }
    private LanguagePack $languagePack;
    private ValidationService $validationService;

    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Create language pack
        $this->languagePack = LanguagePack::factory()->create();
        
        // Create keys
        $keys = ['a', 'b', 'c'];
        foreach ($keys as $key) {
            Key::factory()->create([
                'value' => $key,
                'languagepackid' => $this->languagePack->id
            ]);
        }

        // Create tiles
        $tiles = ['a', 'á', 'b', 'c', 'ch', 'h', 'sch'];
        foreach ($tiles as $tile) {
            Tile::factory()->create([
                'value' => $tile,
                'languagepackid' => $this->languagePack->id
            ]);
        }
        
        // Create words
        $words = ['Katze', 'Rát', 'Hund', 'Frosch', 'Kuh', 'Buch', 'Milch'];
        foreach ($words as $word) {
            Word::factory()->create([
                'value' => $word,
                'languagepackid' => $this->languagePack->id,
            ]);
        }

        $this->validationService = new ValidationService($this->languagePack);
    }

    public function test_check_key_exists_in_words()
    {
        // Add a key that does not appear in any seeded word.
        Key::factory()->create([
            'value' => 'q',
            'languagepackid' => $this->languagePack->id,
        ]);

        $result = $this->validationService->handle();

        $this->assertArrayHasKey(ErrorTypeEnum::KEY_NOT_USED_IN_WORDS->value, $result);

        $keyErrors = collect($result[ErrorTypeEnum::KEY_NOT_USED_IN_WORDS->value]);
        $values = $keyErrors->pluck('value')->toArray();

        $this->assertContains('q', $values);
    }

    public function test_check_key_not_used_in_words()
    {
        // Clear default words and keys
        Word::query()->where('languagepackid', $this->languagePack->id)->delete();
        Key::query()->where('languagepackid', $this->languagePack->id)->delete();

        // Add one used key and one unused key
        Key::factory()->create([
            'value' => 'a',
            'languagepackid' => $this->languagePack->id,
        ]);
        Key::factory()->create([
            'value' => 'z',
            'languagepackid' => $this->languagePack->id,
        ]);

        Word::factory()->create([
            'value' => 'aaa',
            'languagepackid' => $this->languagePack->id,
        ]);

        $result = $this->validationService->handle();

        $this->assertArrayHasKey(ErrorTypeEnum::KEY_NOT_USED_IN_WORDS->value, $result);

        $keyErrors = collect($result[ErrorTypeEnum::KEY_NOT_USED_IN_WORDS->value]);
        $errorValues = $keyErrors->pluck('value')->toArray();

        $this->assertContains('z', $errorValues);
        $this->assertNotContains('a', $errorValues);
    }

    public function test_check_tile_usage()
    {
        $result = $this->validationService->handle();

        $this->assertArrayHasKey(ErrorTypeEnum::TILE_USAGE->value, $result);
        
        $tileErrors = collect($result[ErrorTypeEnum::TILE_USAGE->value]);
        
        // Tiles that should have errors (used less than 5 times)
        $expectedUnderusedTiles = ['a', 'b', 'c', 'ch', 'h', 'sch'];
        
        foreach ($expectedUnderusedTiles as $tile) {
            $this->assertTrue(
                $tileErrors->contains(function ($error) use ($tile) {
                    return str_starts_with($error['value'], $tile);
                }),
                "Should contain error for underused tile '$tile'"
            );
        }

        $values = $tileErrors->pluck('value')->toArray();
        $this->assertEquals([
            "a (1)",
            "á (1)",
            "b (1)",
            "c (0)",
            "ch (2)",
            "h (2)",
            "sch (1)"
        ], $values);
    }

    public function test_check_parsing_words_into_keys_with_missing_character()
    {
        // Clear default words and add test words
        Word::query()->where('languagepackid', $this->languagePack->id)->delete();

        Word::factory()->create([
            'value' => 'Tür',
            'languagepackid' => $this->languagePack->id,
        ]);

        $result = $this->validationService->handle();

        $this->assertArrayHasKey(ErrorTypeEnum::PARSE_WORD_INTO_KEYS->value, $result);

        $keyParseErrors = collect($result[ErrorTypeEnum::PARSE_WORD_INTO_KEYS->value]);
        $this->assertTrue(
            $keyParseErrors->contains(function ($error) {
                return str_contains($error['value'], 'Tür') && str_contains($error['value'], 'ü');
            }),
            "Should contain error for word 'Tür' with missing character 'ü'"
        );
    }

    public function test_check_parsing_words_into_keys_successful_parse()
    {
        // Clear default words and keys
        Word::query()->where('languagepackid', $this->languagePack->id)->delete();
        Key::query()->where('languagepackid', $this->languagePack->id)->delete();

        // Add keys for all characters in German word 'Katze'
        foreach (str_split('katze') as $char) {
            Key::factory()->create([
                'value' => $char,
                'languagepackid' => $this->languagePack->id
            ]);
        }

        Word::factory()->create([
            'value' => 'Katze',
            'languagepackid' => $this->languagePack->id,
        ]);

        $result = $this->validationService->handle();

        // Should not have key parse errors
        $this->assertArrayNotHasKey(ErrorTypeEnum::PARSE_WORD_INTO_KEYS->value, $result);
    }

    public function test_check_parsing_words_into_keys_multiple_missing()
    {
        // Clear default words and keys
        Word::query()->where('languagepackid', $this->languagePack->id)->delete();
        Key::query()->where('languagepackid', $this->languagePack->id)->delete();

        // Add only 'h' as key
        Key::factory()->create([
            'value' => 'h',
            'languagepackid' => $this->languagePack->id
        ]);

        Word::factory()->create([
            'value' => 'hello',
            'languagepackid' => $this->languagePack->id,
        ]);

        $result = $this->validationService->handle();

        $this->assertArrayHasKey(ErrorTypeEnum::PARSE_WORD_INTO_KEYS->value, $result);

        $keyParseErrors = collect($result[ErrorTypeEnum::PARSE_WORD_INTO_KEYS->value]);
        $errorValue = $keyParseErrors->first()['value'];

        $this->assertStringContainsString('hello', $errorValue);
        $this->assertStringContainsString('e', $errorValue);
        $this->assertStringContainsString('l', $errorValue);
        $this->assertStringContainsString('o', $errorValue);
    }

    public function test_space_placeholder_key_is_counted_as_used_in_words_with_spaces()
    {
        $testLanguagePack = LanguagePack::factory()->create();
        $validationService = new ValidationService($testLanguagePack);

        foreach (['a', 'b', '[space]'] as $keyValue) {
            Key::factory()->create([
                'value' => $keyValue,
                'languagepackid' => $testLanguagePack->id,
            ]);
        }

        Word::factory()->create([
            'value' => 'a b',
            'languagepackid' => $testLanguagePack->id,
        ]);

        $errors = $validationService->checkKeyExistsInWords([]);

        $this->assertSame([], $errors);
    }


    public function test_format_parsed_tiles_does_not_duplicate_space_placeholder_for_words_with_whitespace()
    {
        $parseWordsIntoTilesService = new ParseWordsIntoTilesService($this->languagePack);

        $formattedTiles = $parseWordsIntoTilesService->formatParsedTilesForDisplay('Ka tze', [
            (object) ['value' => ' '],
        ]);

        $this->assertSame(['[space]'], $formattedTiles);
    }

    public function test_parse_words_into_tiles_formats_space_as_placeholder()
    {
        Tile::factory()->create([
            'value' => ' ',
            'languagepackid' => $this->languagePack->id,
        ]);

        Word::factory()->create([
            'value' => 'a b q',
            'languagepackid' => $this->languagePack->id,
        ]);

        $result = $this->validationService->handle();

        $this->assertArrayHasKey(ErrorTypeEnum::PARSE_WORD_INTO_TILES->value, $result);

        $parseErrors = collect($result[ErrorTypeEnum::PARSE_WORD_INTO_TILES->value]);
        $errorEntry = $parseErrors->first(fn ($entry) => str_contains($entry['value'], 'a b q'));
        $errorValue = $errorEntry['value'] ?? '';

        $this->assertStringContainsString('[space]', $errorValue);
    }

    public function test_check_parsing_words_into_tiles_does_not_error_when_space_tile_covers_word()
    {
        $testLanguagePack = LanguagePack::factory()->create();
        $validationService = new ValidationService($testLanguagePack);

        foreach (['k', 'a', 't', 'z', 'e', '[space]'] as $tileValue) {
            Tile::factory()->create([
                'value' => $tileValue,
                'languagepackid' => $testLanguagePack->id,
            ]);
        }

        Word::factory()->create([
            'value' => 'Ka tze',
            'languagepackid' => $testLanguagePack->id,
        ]);

        $errors = $validationService->checkParsingWordsIntoTiles([]);

        $this->assertSame([], $errors);
    }

    public function test_count_tiles_includes_literal_spaces_for_space_tiles()
    {
        $testLanguagePack = LanguagePack::factory()->create();
        $validationService = new ValidationService($testLanguagePack);
        $countTilesService = new CountTilesService($testLanguagePack);

        Tile::factory()->create([
            'value' => '[space]',
            'languagepackid' => $testLanguagePack->id,
        ]);
        Tile::factory()->create([
            'value' => 'a',
            'languagepackid' => $testLanguagePack->id,
        ]);
        Tile::factory()->create([
            'value' => 'b',
            'languagepackid' => $testLanguagePack->id,
        ]);

        Word::factory()->create([
            'value' => 'a b',
            'languagepackid' => $testLanguagePack->id,
        ]);

        $tileUsage = $countTilesService->handle();

        $this->assertSame(1, $tileUsage['[space]'] ?? 0);
        $this->assertSame(1, $tileUsage['a'] ?? 0);
        $this->assertSame(1, $tileUsage['b'] ?? 0);
        $this->assertCount(3, $tileUsage);
    }

    public function test_parse_words_into_tiles()
    {
        $result = $this->validationService->handle();

        $this->assertArrayHasKey(ErrorTypeEnum::PARSE_WORD_INTO_TILES->value, $result);
        
        $parseErrors = collect($result[ErrorTypeEnum::PARSE_WORD_INTO_TILES->value]);
        
        $values = $parseErrors->pluck('value')->toArray();
        $this->assertEquals([            
            "Katze - the tiles parsed (simple parsing) are: a",
            "Rát - the tiles parsed (simple parsing) are: á",
            "Hund - the tiles parsed (simple parsing) are: h",
            "Frosch - the tiles parsed (simple parsing) are: sch",
            "Kuh - the tiles parsed (simple parsing) are: h",
            "Buch - the tiles parsed (simple parsing) are: b, ch",
            "Milch - the tiles parsed (simple parsing) are: ch"
        ], $values);
    }    

    public function test_check_duplicates()
    {
        // Create duplicate words
        Word::factory()->create([
            'value' => 'Katze', // Duplicate of existing word
            'languagepackid' => $this->languagePack->id,
        ]);
        
        Word::factory()->create([
            'value' => 'Hund', // Another duplicate
            'languagepackid' => $this->languagePack->id,
        ]);

        $result = $this->validationService->handle();

        $this->assertArrayHasKey(ErrorTypeEnum::DUPLICATE_WORD->value, $result);
        
        $duplicateErrors = collect($result[ErrorTypeEnum::DUPLICATE_WORD->value]);
        
        // Check that we have exactly 2 duplicate errors
        $this->assertCount(2, $duplicateErrors);
        
        // Verify specific duplicate words are detected
        $duplicateWords = $duplicateErrors->pluck('value')->toArray();
        $this->assertContains('Katze', $duplicateWords);
        $this->assertContains('Hund', $duplicateWords);
        
        // Verify error structure
        $firstError = $duplicateErrors->first();
        $this->assertEquals(ErrorTypeEnum::DUPLICATE_WORD, $firstError['type']);
        $this->assertEquals(ErrorTypeEnum::DUPLICATE_WORD->tab()->name(), $firstError['tab']);
    }

    public function test_check_duplicates_with_different_cases()
    {
        // Create word with different case
        Word::factory()->create([
            'value' => 'katze', // lowercase version of existing 'Katze'
            'languagepackid' => $this->languagePack->id,
        ]);

        $result = $this->validationService->handle();

        $duplicateErrors = collect($result[ErrorTypeEnum::DUPLICATE_WORD->value]);
        
        // Verify case-insensitive duplicate detection
        $this->assertCount(1, $duplicateErrors);
        $this->assertEquals('Katze', $duplicateErrors->first()['value']);
    }

    public function test_check_word_files_missing()
    {
        // Create a separate language pack for this test
        $testLanguagePack = LanguagePack::factory()->create();
        $validationService = new ValidationService($testLanguagePack);

        // Create actual files using FileFactory
        $audioFile = File::factory()->audio()->create();
        $imageFile = File::factory()->image()->create();

        // Create a word with no audio or image files
        Word::factory()->create([
            'value' => 'TestWord',
            'languagepackid' => $testLanguagePack->id,
            'audiofile_id' => null,
            'imagefile_id' => null
        ]);

        // Create a word with only missing audio file
        Word::factory()->create([
            'value' => 'AudioMissing',
            'languagepackid' => $testLanguagePack->id,
            'audiofile_id' => null,
            'imagefile_id' => $imageFile->id
        ]);

        // Create a word with only missing image file
        Word::factory()->create([
            'value' => 'ImageMissing',
            'languagepackid' => $testLanguagePack->id,
            'audiofile_id' => $audioFile->id,
            'imagefile_id' => null
        ]);

        $result = $validationService->handle();

        // Check for audio file errors
        $audioErrors = collect($result[ErrorTypeEnum::MISSING_WORD_AUDIO_FILE->value]);
        $this->assertCount(2, $audioErrors);
        $audioErrorWords = $audioErrors->pluck('value')->toArray();
        $this->assertContains('TestWord', $audioErrorWords);
        $this->assertContains('AudioMissing', $audioErrorWords);

        // Check for image file errors
        $imageErrors = collect($result[ErrorTypeEnum::MISSING_WORD_IMAGE_FILE->value]);
        $this->assertCount(2, $imageErrors);
        $imageErrorWords = $imageErrors->pluck('value')->toArray();
        $this->assertContains('TestWord', $imageErrorWords);
        $this->assertContains('ImageMissing', $imageErrorWords);

        // Verify error structure
        $firstAudioError = $audioErrors->first();
        $this->assertEquals(ErrorTypeEnum::MISSING_WORD_AUDIO_FILE, $firstAudioError['type']);
        $this->assertEquals(ErrorTypeEnum::MISSING_WORD_AUDIO_FILE->tab()->name(), $firstAudioError['tab']);

        $firstImageError = $imageErrors->first();
        $this->assertEquals(ErrorTypeEnum::MISSING_WORD_IMAGE_FILE, $firstImageError['type']);
        $this->assertEquals(ErrorTypeEnum::MISSING_WORD_IMAGE_FILE->tab()->name(), $firstImageError['tab']);
    }

    public function test_check_tile_distractors()
    {
        $testLanguagePack = LanguagePack::factory()->create();
        $validationService = new ValidationService($testLanguagePack);

        // Create tile with no distractors
        Tile::factory()->create([
            'value' => 'ch',
            'languagepackid' => $testLanguagePack->id,
            'or_1' => null,
            'or_2' => null,
            'or_3' => null
        ]);

        // Create tile with partial distractors
        Tile::factory()->create([
            'value' => 'sch',
            'languagepackid' => $testLanguagePack->id,
            'or_1' => 'sh',
            'or_2' => null,
            'or_3' => null
        ]);

        // Create tile with all distractors (should not trigger error)
        Tile::factory()->create([
            'value' => 'a',
            'languagepackid' => $testLanguagePack->id,
            'or_1' => 'e',
            'or_2' => 'i',
            'or_3' => 'o'
        ]);

        $result = $validationService->handle();

        $tileErrors = $result[ErrorTypeEnum::EMPTY_DISTRACTOR_TILE->value];

        // Should have 2 tiles with distractor errors
        $this->assertCount(2, $tileErrors);
        
        // Verify the tiles with missing distractors
        $errorTiles = collect($tileErrors)->pluck('value')->toArray();
        $this->assertContains('ch', $errorTiles);
        $this->assertContains('sch', $errorTiles);
        $this->assertNotContains('a', $errorTiles);

        // Verify error structure
        $firstError = $tileErrors[0];
        $this->assertEquals(ErrorTypeEnum::EMPTY_DISTRACTOR_TILE, $firstError['type']);
        $this->assertEquals(ErrorTypeEnum::EMPTY_DISTRACTOR_TILE->tab()->name(), $firstError['tab']);
    }

    public function test_check_syllable_distractors()
    {
        // Create a separate language pack for this test
        $testLanguagePack = LanguagePack::factory()->create();
        $validationService = new ValidationService($testLanguagePack);

        // Create syllable with no distractors
        Syllable::factory()->create([
            'value' => 'ba',
            'languagepackid' => $testLanguagePack->id,
            'or_1' => null,
            'or_2' => null,
            'or_3' => null
        ]);

        // Create syllable with partial distractors
        Syllable::factory()->create([
            'value' => 'be',
            'languagepackid' => $testLanguagePack->id,
            'or_1' => 'bi',
            'or_2' => null,
            'or_3' => null
        ]);

        // Create syllable with all distractors (should not trigger error)
        Syllable::factory()->create([
            'value' => 'bo',
            'languagepackid' => $testLanguagePack->id,
            'or_1' => 'bu',
            'or_2' => 'ba',
            'or_3' => 'bi'
        ]);

        $result = $validationService->handle();

        $syllableErrors = $result[ErrorTypeEnum::EMPTY_DISTRACTOR_SYLLABLE->value];

        // Should have 2 syllables with distractor errors
        $this->assertCount(2, $syllableErrors);
        
        // Verify the syllables with missing distractors
        $errorSyllables = collect($syllableErrors)->pluck('value')->toArray();
        $this->assertContains('ba', $errorSyllables);
        $this->assertContains('be', $errorSyllables);
        $this->assertNotContains('bo', $errorSyllables);

        // Verify error structure
        $firstError = $syllableErrors[0];
        $this->assertEquals(ErrorTypeEnum::EMPTY_DISTRACTOR_SYLLABLE, $firstError['type']);
        $this->assertEquals(ErrorTypeEnum::EMPTY_DISTRACTOR_SYLLABLE->tab()->name(), $firstError['tab']);
    }

    public function test_check_types_requires_type_for_space_tile(): void
    {
        $testLanguagePack = LanguagePack::factory()->create();
        $validationService = new ValidationService($testLanguagePack);

        // Tile with null type and value [space]
        Tile::factory()->create([
            'value' => '[space]',
            'type' => null,
            'languagepackid' => $testLanguagePack->id
        ]);

        // Normal tile with null type
        Tile::factory()->create([
            'value' => 'x',
            'type' => null,
            'languagepackid' => $testLanguagePack->id
        ]);

        $result = $validationService->handle();

        $typeErrors = $result[ErrorTypeEnum::EMPTY_TYPE_TILE->value];

        // Should flag both '[space]' and 'x' because type is required for all tiles
        $this->assertCount(2, $typeErrors);
        $errorValues = collect($typeErrors)->pluck('value')->toArray();
        $this->assertContains('[space]', $errorValues);
        $this->assertContains('x', $errorValues);
    }
}
