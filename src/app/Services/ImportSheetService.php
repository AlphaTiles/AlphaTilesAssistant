<?php

namespace App\Services;

use Exception;
use Google\Client;
use App\Services\SeededGameCatalog;
use App\Models\Game;
use App\Models\Key;
use App\Models\File;
use App\Models\Note;
use App\Models\Resource;
use App\Models\Tile;
use App\Models\Word;
use App\Models\Syllable;
use App\Enums\FileTypeEnum;
use App\Enums\ImportStatus;
use App\Enums\LangInfoEnum;
use App\Models\LanguagePack;
use App\Models\LanguageSetting;
use App\Services\Traits\FormatSpaceTrait;
use Google\Service\Sheets;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ImportSheetService
{    
    use FormatSpaceTrait;

    protected GoogleService $googleService;
    protected Sheets $googleSheet;
    protected LanguagePack $languagePack;
    protected string $spreadSheetId;
    protected string $sheetType;
    protected $spreadsheet;
    protected string $folderId;

    public function __construct(LanguagePack $languagePack, string $googleToken, string $folderId, ?string $refreshToken = null)
    {
        $client = new Client();
        if ($refreshToken) {
            $client->setClientId(config('services.google.client_id'));
            $client->setClientSecret(config('services.google.client_secret'));
        }
        $client->setAccessToken($googleToken);
        if ($refreshToken && $client->isAccessTokenExpired()) {
            $credentials = $client->fetchAccessTokenWithRefreshToken($refreshToken);
            if (empty($credentials['access_token'])) {
                throw new \RuntimeException('Google did not return a refreshed access token for the import.');
            }
        }
        if ($refreshToken) {
            $client->setTokenCallback(function ($cacheKey, $accessToken) use ($client, $refreshToken) {
                $client->setAccessToken([
                    'access_token' => $accessToken,
                    'expires_in' => 3600,
                    'created' => time(),
                    'refresh_token' => $refreshToken,
                ]);
            });
        }
        $this->languagePack = $languagePack;    
        $this->googleService = new GoogleService($this->languagePack, $googleToken, 'import', $refreshToken);
        $this->googleSheet = new Sheets($client);    
        $this->folderId = $folderId;
    }

    public function readAndSaveData(string $spreadSheetId, string $sheetType)
    {
        $this->spreadSheetId = $spreadSheetId;
        $this->sheetType = $sheetType;

        if($sheetType === 'xlsx') {
            $downloadPath = storage_path(config('app.xlsx.path'));
            $this->spreadsheet = IOFactory::load($downloadPath);    
        }

        try {
            $this->saveNotes('notes');
            $this->saveLanginfo('langinfo');
            $this->saveTiles('gametiles');
            $this->saveWords('wordlist');
            app(GameSeeder::class)->seedIfEmpty($this->languagePack->id);
            $this->saveGames('games');
            $this->saveKeyboard('keyboard');
            $this->saveSyllables('syllables');
            $this->saveResources('resources');

            $this->languagePack->import_status = ImportStatus::SUCCESS->value;
            Log::error("import complete");
        } catch(Exception $ex) {
            Log::error('import exception thrown');
            Log::error($ex->getMessage());
            Log::error($ex->getTraceAsString());            
            $this->languagePack->import_status = ImportStatus::FAILED->value;    
        } finally {
            $this->languagePack->save();
        }
                
    }

    private function getWorksheetRows(string $worksheetName): array
    {
        Log::error($worksheetName);
        if($this->sheetType === 'xlsx') {
            $worksheet = $this->spreadsheet->getSheetByName($worksheetName);
            return $worksheet->toArray();
        }

        $response = $this->googleSheet->spreadsheets_values->get($this->spreadSheetId, $worksheetName);

        return $response->getValues();    
    }


    private function saveLanginfo(string $worksheetName)
    {        
        $rows = $this->getWorksheetRows($worksheetName);

        $langInfoExportLabels = [];
        foreach(LangInfoEnum::cases() as $langInfoEnum) {
            $langInfoExportLabels[$langInfoEnum->value] = $langInfoEnum->exportKey();
        }

        $key = 0;
        $settings = [];
        foreach ($rows as $row) {
            $langInfoEnumKey = array_search($row[0], $langInfoExportLabels);

            if($langInfoEnumKey && $langInfoEnumKey !== LangInfoEnum::LANG_NAME_LOCAL) {
                $settings[$key]['languagepackid'] = $this->languagePack->id;
                $settings[$key]['name'] = LangInfoEnum::from($langInfoEnumKey)->value;
                $settings[$key]['value'] = $row[1];
                $key++;
            }
        }     

        if (!empty($settings)) {
            LanguageSetting::insert($settings);
        }
    }

    private function saveTiles(string $worksheetName)
    {
        $rows = $this->getWorksheetRows($worksheetName);

        $firstRow = true;
        foreach ($rows as $row) {
            if ($firstRow) {
                $firstRow = false;
                continue; 
            }

            if(!empty($row[0])) {
                $tile['languagepackid'] = $this->languagePack->id;
                $tile['value'] = $this->normalizeSpacePlaceholderForStorage($row[0] ?? null);
                $tile['or_1'] = $this->normalizeSpacePlaceholderForStorage($row[1] ?? null);
                $tile['or_2'] = $this->normalizeSpacePlaceholderForStorage($row[2] ?? null);
                $tile['or_3'] = $this->normalizeSpacePlaceholderForStorage($row[3] ?? null);
                $tile['type'] = $row[4];
                $tile['upper'] = $this->normalizeSpacePlaceholderForStorage($row[6] ?? '');
                $type2 = null;
                if(isset($row[7])) {    
                    $type2 = trim($row[7]) === 'none' ? null : $row[7];
                }
                $tile['type2'] = $type2;
                $type3 = null;
                if(isset($row[9])) {    
                    $type3 = trim($row[9]) === 'none' ? null : $row[9];                
                }
                $tile['type3'] = $type3;
                $stage = null;
                if(isset($row[14])) {    
                    $stage = $row[14] === '-' ? null : $row[14];
                }
                $tile['stage'] = $stage;
                $stage2 = null;
                if(isset($row[15])) {    
                    $stage2 = $row[15] === '-' ? null : $row[15];
                }
                $tile['stage2'] = $stage2;
                $stage3 = null;
                if(isset($row[16])) {    
                    $stage3 = $row[16] === '-' ? null : $row[16];
                }   
                $tile['stage3'] = $stage3;

                $myTile = Tile::create($tile);

                $this->uploadTileFile(1, $myTile, $row[5] ?? null);
                $this->uploadTileFile(2, $myTile, $row[8] ?? null);
                $this->uploadTileFile(3, $myTile, $row[10] ?? null);
            }

            
        }            
    }

    private function uploadTileFile(int $fileNr, Tile $myTile, ?string $fileName): void
    {
        if(empty($fileName)) {
            return;
        }

        if(strtolower($fileName) === 'x') {
            return;
        }

        $file = $fileName . '.mp3';
        $driveFileId = $this->googleService->getFileIdByFileName($file, 'audio_tiles_optional', $this->folderId);

        if(empty($driveFileId)) {
            return;
        }
        
        $path = "public/languagepacks/{$this->languagePack->id}/res/raw/";
        $fileNr = 1;
        $newFileName = "tile_" .  str_pad($myTile->id, 3, '0', STR_PAD_LEFT) . '_' . $fileNr . '.mp3';
        $this->googleService->saveFile($path, $driveFileId, $newFileName);
        
        $fileModel = new File();
        $fileModel->name = $file;
        $fileModel->file_path = '/storage/' . $path . $newFileName;
        $fileModel->save();
        $myTile->file_id = $fileModel->id;
        $myTile->save();
    }

    private function saveWords(string $worksheetName)
    {
        $rows = $this->getWorksheetRows($worksheetName);
        
        $firstRow = true;
        foreach ($rows as $row) {
            if ($firstRow) {
                $firstRow = false;
                continue; 
            }

            $wordValue = $row[1] ?? null;
            if (empty($wordValue)) {
                continue;
            }

            $word['languagepackid'] = $this->languagePack->id;
            $word['value'] = $wordValue;
            $word['mixed_types'] = $row[3] ?? '';

            $myWord = Word::create($word);

            $fileBaseName = $row[0] ?? null;
            if (!empty($fileBaseName)) {
                $this->uploadWordFile($myWord, $fileBaseName, FileTypeEnum::AUDIO);
                $this->uploadWordFile($myWord, $fileBaseName, FileTypeEnum::IMAGE);
            }
        }            
    }    

    private function uploadWordFile(Word $myWord, string $fileName, FileTypeEnum $fileTypeEnum): void
    {
        if(strtolower($fileName) === 'x') {
            return;
        }

        $folder = $fileTypeEnum === FileTypeEnum::AUDIO ? 'audio_words' : 'images_words';                
        $extensions = $fileTypeEnum === FileTypeEnum::AUDIO ? ['mp3'] : ['png', 'jpg', 'jpeg'];
        $driveFileId = null;
        $file = '';
        $extension = '';
        foreach ($extensions as $candidateExtension) {
            $candidateFile = $fileName . '.' . $candidateExtension;
            $candidateFileId = $this->googleService->getFileIdByFileName($candidateFile, $folder, $this->folderId);
            if (!empty($candidateFileId)) {
                $file = $candidateFile;
                $extension = $candidateExtension;
                $driveFileId = $candidateFileId;
                break;
            }
        }
        
        if(empty($driveFileId)) {
            return;
        }
        
        $path = "public/languagepacks/{$this->languagePack->id}/res/raw/";
        $newFileName = "word_" .  str_pad($myWord->id, 3, '0', STR_PAD_LEFT) . '.' . $extension;
        $this->googleService->saveFile($path, $driveFileId, $newFileName);
        
        $fileModel = new File();
        $fileModel->name = $file;
        $fileModel->type = $fileTypeEnum->value;
        $fileModel->file_path = '/storage' . str_replace('public', '', $path) . $newFileName;
        $fileModel->save();
        $columnName = $fileTypeEnum === FileTypeEnum::AUDIO ? 'audiofile_id' : 'imagefile_id';
        $myWord->{$columnName} = $fileModel->id;
        $myWord->save();
    }

    private function saveKeyboard(string $worksheetName)
    {
        $rows = $this->getWorksheetRows($worksheetName);

        $firstRow = true;
        $data = [];
        $key = 0;
        foreach ($rows as $row) {
            if ($firstRow) {
                $firstRow = false;
                continue; 
            }

            if(!empty($row[0])) {
                $data[$key]['languagepackid'] = $this->languagePack->id;
                $data[$key]['value'] = $this->normalizeSpacePlaceholderForStorage($row[0] ?? null);
                $data[$key]['color'] = $row[1] ?? null;
                $key++;
            }
        }

        if (!empty($data)) {
            Key::insert($data);
        }
    }

    private function saveNotes(string $worksheetName): void
    {
        $rows = $this->getWorksheetRows($worksheetName);

        $firstRow = true;
        $data = [];
        $key = 0;
        foreach ($rows as $row) {
            if ($firstRow) {
                $firstRow = false;
                continue;
            }

            if (!empty($row[1])) {
                $data[$key]['languagepackid'] = $this->languagePack->id;
                $data[$key]['text'] = $row[1];
                $data[$key]['created_at'] = $this->parseDateOrNow($row[2] ?? null);
                $data[$key]['updated_at'] = $this->parseDateOrNow($row[3] ?? null);
                $key++;
            }
        }

        if (!empty($data)) {
            Note::insert($data);
        }
    }

    private function saveResources(string $worksheetName): void
    {
        try {
            $rows = $this->getWorksheetRows($worksheetName);
        } catch (\Throwable $throwable) {
            Log::info("Skipping missing resources worksheet: {$worksheetName}");
            return;
        }

        foreach ($rows as $rowIndex => $row) {
            // The first row contains the Name, Link, Image column headers.
            if ($rowIndex === 0) {
                continue;
            }

            $link = trim((string) ($row[1] ?? ''));
            if ($link === '') {
                continue;
            }

            $resource = Resource::create([
                'languagepackid' => $this->languagePack->id,
                'name' => $this->nullableTrimmedValue($row[0] ?? null),
                'link' => $link,
            ]);

            $imageBaseName = trim((string) ($row[2] ?? ''));
            if ($imageBaseName !== '' && strtolower($imageBaseName) !== 'x') {
                $this->uploadResourceImage($resource, $imageBaseName);
            }
        }
    }

    private function uploadResourceImage(Resource $resource, string $imageBaseName): void
    {
        $imageBaseName = preg_replace('/\.(png|jpe?g)$/i', '', trim($imageBaseName));
        $imageFileName = null;
        $driveFileId = null;
        foreach (['jpg', 'png'] as $extension) {
            $candidateFileName = $imageBaseName . '.' . $extension;
            $candidateDriveFileId = $this->googleService->getFileIdByFileName(
                $candidateFileName,
                'images_resources_optional',
                $this->folderId
            );

            if (!empty($candidateDriveFileId)) {
                $imageFileName = $candidateFileName;
                $driveFileId = $candidateDriveFileId;
                break;
            }
        }

        if (empty($driveFileId)) {
            return;
        }

        $path = "public/languagepacks/{$this->languagePack->id}/res/raw/";
        $extension = pathinfo($imageFileName, PATHINFO_EXTENSION);
        $newFileName = 'resource_' . str_pad((string) $resource->id, 3, '0', STR_PAD_LEFT) . '_1.' . $extension;
        $this->googleService->saveFile($path, $driveFileId, $newFileName);

        $fileModel = new File();
        $fileModel->name = $imageFileName;
        $fileModel->file_path = '/storage/languagepacks/' . $this->languagePack->id . '/res/raw/' . $newFileName;
        $fileModel->save();

        $resource->file_id = $fileModel->id;
        $resource->save();
    }

    private function parseDateOrNow(?string $value): string
    {
        if (empty($value)) {
            return now()->format('Y-m-d H:i:s');
        }

        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (Exception) {
            return now()->format('Y-m-d H:i:s');
        }
    }

    private function saveGames(string $worksheetName): void
    {
        try {
            $rows = $this->getWorksheetRows($worksheetName);
        } catch (\Throwable $throwable) {
            Log::info("Skipping missing games worksheet: {$worksheetName}");
            return;
        }

        $seededGameCatalog = app(SeededGameCatalog::class);
        $seededSignatures = $seededGameCatalog->getSeededGameSignatures();
        $matchedSeededSignatures = [];

        Game::where('languagepackid', $this->languagePack->id)
            ->where('include', true)
            ->update(['include' => false]);

        $sheetPosition = 0;

        foreach ($rows as $rowIndex => $row) {
            if ($rowIndex === 0 || empty($row[1])) {
                continue;
            }

            $sheetPosition++;
            $sheetOrder = $this->resolveDoorValue($row[0] ?? null, $sheetPosition);
            $gameData = [
                'languagepackid' => $this->languagePack->id,
                'include' => true,
                'basic' => true,
                'door' => $sheetOrder,
                'order' => $sheetOrder,
                'country' => trim((string) ($row[1] ?? '')),
                'level' => (int) ($row[2] ?? 0),
                'color' => (int) ($row[3] ?? 0),
                'audio_duration' => $this->nullableTrimmedValue($row[5] ?? null),
                'syll_or_tile' => trim((string) ($row[6] ?? '')),
                'stages_included' => $this->resolveStagesIncluded($row[7] ?? null),
                'friendly_name' => $this->nullableTrimmedValue($row[8] ?? null),
                'look_back_window' => is_numeric($this->nullableTrimmedValue($row[9] ?? null)) ? (int) $row[9] : 10,
                'req_accuracy' => is_numeric($this->nullableTrimmedValue($row[10] ?? null)) ? (float) $row[10] : 0.9,
                'min_attempts' => is_numeric($this->nullableTrimmedValue($row[11] ?? null)) ? (int) $row[11] : 10,
                'file_id' => null,
                'required_assets' => null,
                'abs' => false,
            ];

            $signature = $seededGameCatalog->buildSeededSignature(
                $gameData['country'],
                $gameData['level'],
                $gameData['color'],
                $gameData['syll_or_tile'],
                $gameData['friendly_name'],
                $gameData['abs']
            );
            // A seeded catalog row can stand in for the first imported version
            // of a game. Further rows with the same game signature represent
            // additional stage versions and must remain separate records.
            if (isset($seededSignatures[$signature]) && !isset($matchedSeededSignatures[$signature])) {
                $game = $this->markExistingSeededGameAsIncluded($gameData);
                if ($game) {
                    $matchedSeededSignatures[$signature] = true;
                    $this->uploadGameFile($game, $row[4] ?? null);
                    continue;
                }
            }

            $game = Game::create($gameData);

            $this->uploadGameFile($game, $row[4] ?? null);
        }
    }

    private function markExistingSeededGameAsIncluded(array $gameData): ?Game
    {
        $query = Game::where('languagepackid', $this->languagePack->id)
            ->where('country', $gameData['country'])
            ->where('level', $gameData['level'])
            ->where('color', $gameData['color'])
            ->where('syll_or_tile', $gameData['syll_or_tile'])
            ->where('abs', $gameData['abs']);

        if ($gameData['friendly_name'] === null) {
            $query->whereNull('friendly_name');
        } else {
            $query->where('friendly_name', $gameData['friendly_name']);
        }

        $seededGame = $query->first();
        if ($seededGame) {
            $seededGame->update([
                'include' => true,
                'door' => $gameData['door'],
                'order' => $gameData['order'],
                'country' => $gameData['country'],
                'level' => $gameData['level'],
                'color' => $gameData['color'],
                'audio_duration' => $gameData['audio_duration'],
                'syll_or_tile' => $gameData['syll_or_tile'],
                'stages_included' => $gameData['stages_included'],
                'friendly_name' => $gameData['friendly_name'],
                'look_back_window' => $gameData['look_back_window'],
                'req_accuracy' => $gameData['req_accuracy'],
                'min_attempts' => $gameData['min_attempts'],
            ]);
        }

        return $seededGame;
    }

    private function uploadGameFile(Game $game, ?string $fileName): void
    {
        $fileName = trim((string) $fileName);
        if ($fileName === '' || in_array(strtolower($fileName), ['x', 'nawhilemponly', 'zz_no_audio_needed'], true)) {
            $game->file_id = null;
            $game->save();
            return;
        }

        $file = preg_match('/\.mp3$/i', $fileName) ? $fileName : $fileName . '.mp3';
        $driveFileId = $this->googleService->getFileIdByFileName($file, 'audio_instructions_optional', $this->folderId);

        if (empty($driveFileId)) {
            Log::warning('Game instruction audio not found during import', ['file' => $file, 'game_id' => $game->id]);
            return;
        }

        $path = "public/languagepacks/{$this->languagePack->id}/res/raw/";
        $newFileName = 'game_' . str_pad($game->id, 3, '0', STR_PAD_LEFT) . '.mp3';
        $this->googleService->saveFile($path, $driveFileId, $newFileName);

        $fileModel = new File();
        $fileModel->name = $file;
        $fileModel->file_path = '/storage' . str_replace('public', '', $path) . $newFileName;
        $fileModel->save();

        $game->file_id = $fileModel->id;
        $game->save();
    }

    private function resolveDoorValue(mixed $doorValue, int $defaultDoor): int
    {
        $door = $this->nullableTrimmedValue($doorValue);

        return is_numeric($door) ? (int) $door : $defaultDoor;
    }

    private function resolveStagesIncluded(mixed $stagesIncluded): ?int
    {
        $value = $this->nullableTrimmedValue($stagesIncluded);

        if ($value === null || $value === '-') {
            return null;
        }

        return (int) $value;
    }

    private function nullableTrimmedValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmedValue = trim((string) $value);

        return $trimmedValue === '' ? null : $trimmedValue;
    }

    private function saveSyllables(string $worksheetName): void
    {
        $rows = $this->getWorksheetRows($worksheetName);

        $firstRow = true;
        foreach ($rows as $row) {
            if ($firstRow) {
                $firstRow = false;
                continue;
            }

            if (empty($row[0])) {
                continue;
            }

            $syllable = Syllable::create([
                'languagepackid' => $this->languagePack->id,
                'value' => $this->normalizeEmbeddedSpacesForStorage($row[0] ?? null),
                'or_1' => $this->normalizeEmbeddedSpacesForStorage($row[1] ?? null),
                'or_2' => $this->normalizeEmbeddedSpacesForStorage($row[2] ?? null),
                'or_3' => $this->normalizeEmbeddedSpacesForStorage($row[3] ?? null),
                'color' => $row[6] ?? null,
            ]);

            $this->uploadSyllableFile($syllable, $row[4] ?? null);
        }
    }

    private function uploadSyllableFile(Syllable $syllable, ?string $fileName): void
    {
        if (empty($fileName) || strtolower($fileName) === 'x') {
            return;
        }

        $file = $fileName . '.mp3';
        $driveFileId = $this->googleService->getFileIdByFileName($file, 'audio_syllables_optional', $this->folderId);

        if (empty($driveFileId)) {
            return;
        }

        $path = "public/languagepacks/{$this->languagePack->id}/res/raw/";
        $newFileName = 'syllable_' . str_pad($syllable->id, 3, '0', STR_PAD_LEFT) . '.mp3';
        $this->googleService->saveFile($path, $driveFileId, $newFileName);

        $fileModel = new File();
        $fileModel->name = $file;
        $fileModel->file_path = '/storage' . str_replace('public', '', $path) . $newFileName;
        $fileModel->save();

        $syllable->file_id = $fileModel->id;
        $syllable->save();
    }

}
