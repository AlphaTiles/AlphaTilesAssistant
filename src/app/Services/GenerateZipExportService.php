<?php

namespace App\Services;

use ZipArchive;
use App\Models\Key;
use App\Models\Game;
use App\Models\Note;
use App\Models\Tile;
use App\Models\Word;
use App\Models\Resource;
use App\Models\Syllable;
use App\Enums\LangInfoEnum;
use App\Models\GameSetting;
use App\Enums\FieldTypeEnum;
use App\Models\LanguagePack;
use App\Enums\GameSettingEnum;
use App\Models\LanguageSetting;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\Model;
use App\Repositories\LangInfoRepository;
use App\Repositories\GameSettingsRepository;
use App\Services\Traits\FormatSpaceTrait;
use App\Services\Traits\ResolvesGoogleServicesFile;

class GenerateZipExportService
{
    use FormatSpaceTrait;
    use ResolvesGoogleServicesFile;

    protected string $tempDir;
    protected LanguagePack $languagePack;
    public const SEPARATOR = "\t";

    public function __construct(LanguagePack $languagePack, ?string $tempDir = null)
    {
        $this->languagePack = $languagePack;
        $this->tempDir = $tempDir ?? sys_get_temp_dir() . '/temp_files';
        if (!file_exists($this->tempDir)) {
            mkdir($this->tempDir);
        }
    }

    public function handle(): string
    {
        $gameSettingsRepositoryClass = GameSettingsRepository::class;
        $appId = app($gameSettingsRepositoryClass)->getAppId($this->languagePack->id);

        $zipFileName = $appId;
        $zipFile = $this->tempDir . '/' . $appId . '.zip';

        $zip = new ZipArchive();
        $zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $tilesFileName = 'aa_langinfo.txt';
        $tilesFile = $this->generateLanginfoFile($tilesFileName, $zip, $zipFileName);
        $zip->addFile($tilesFile, "{$zipFileName}/res/raw/{$tilesFileName}");

        $notesFileName = 'aa_notes.txt';
        $notesFile = $this->generateNotesFile($notesFileName);
        $zip->addFile($notesFile, "{$zipFileName}/res/raw/{$notesFileName}");

        $tilesFileName = 'aa_gametiles.txt';
        $tilesFile = $this->generateTilesFile($tilesFileName, $zip, $zipFileName);
        $zip->addFile($tilesFile, "{$zipFileName}/res/raw/{$tilesFileName}");

        $wordlistFileName = 'aa_wordlist.txt';
        $wordsFile = $this->generateWordlistFile($wordlistFileName, $zip, $zipFileName);
        $zip->addFile($wordsFile, "{$zipFileName}/res/raw/{$wordlistFileName}");

        $keyboardFileName = 'aa_keyboard.txt';
        $keyboardFile = $this->generateKeyboardFile($keyboardFileName);
        $zip->addFile($keyboardFile, "{$zipFileName}/res/raw/{$keyboardFileName}");

        $syllablesFileName = 'aa_syllables.txt';
        $syllableFile = $this->generateSyllablesFile($syllablesFileName, $zip, $zipFileName);
        $zip->addFile($syllableFile, "{$zipFileName}/res/raw/{$syllablesFileName}");

        $settingsFileName = 'aa_settings.txt';
        $settingsFile = $this->generateSettingsFile($settingsFileName, $zip, $zipFileName);
        $zip->addFile($settingsFile, "{$zipFileName}/res/raw/{$settingsFileName}");

        $resourcesFileName = 'aa_resources.txt';
        $resourcesFile = $this->generateResourcesFile($resourcesFileName, $zip, $zipFileName);
        $zip->addFile($resourcesFile, "{$zipFileName}/res/raw/{$resourcesFileName}");

        $settingsFileName = 'aa_share.txt';
        $settingsFile = $this->generateShareFile($settingsFileName, $zip, $zipFileName);
        $zip->addFile($settingsFile, "{$zipFileName}/res/raw/{$settingsFileName}");

        $gamesFileName = 'aa_games.txt';
        $gamesFile = $this->generateGamesFile($gamesFileName, $zip, $zipFileName);
        $zip->addFile($gamesFile, "{$zipFileName}/res/raw/{$gamesFileName}");

        // add google-services.json to the zip root if it exists for this language pack
        $publicGoogleServices = $this->getGoogleServicesAbsolutePath();
        if (!empty($publicGoogleServices) && file_exists($publicGoogleServices)) {
            $zip->addFile($publicGoogleServices, "{$zipFileName}/google-services.json");
        }

        // add aa_colors.txt file if it exists
        $colorsFile = storage_path("app/public/languagepacks/{$this->languagePack->id}/res/raw/aa_colors.txt");
        if (file_exists($colorsFile)) {
            $zip->addFile($colorsFile, "{$zipFileName}/res/raw/aa_colors.txt");
        }

        // add aa_names.txt file if it exists
        $namesFile = storage_path("app/public/languagepacks/{$this->languagePack->id}/res/raw/aa_names.txt");
        if (file_exists($namesFile)) {
            $zip->addFile($namesFile, "{$zipFileName}/res/raw/aa_names.txt");
        }

        $fontPath = resource_path('font');
        $this->addFolderToZip($fontPath, $zip, "{$zipFileName}/res/font/");

        $avatarPath = resource_path('images/avatars');
        $this->addFolderToZip($avatarPath, $zip, "{$zipFileName}/res/drawable/");

        $settingsPath = resource_path('settings');
        $this->addFolderToZip($settingsPath, $zip, "{$zipFileName}/res/raw/");

        if (!$zip->close()) {
            throw new \RuntimeException('Could not finish the language pack ZIP.');
        }

        return $zipFile;
    }

    public function generateLanginfoFile(string $fileName, ZipArchive $zip, string $zipFileName): string
    {
        return $this->returnSettingValues(['Item', 'Answer'], $fileName, LangInfoRepository::class);
    }

    public function generateSettingsFile(string $fileName, ZipArchive $zip, string $zipFileName): string
    {
        return $this->returnSettingValues(['Setting', 'Value'], $fileName, GameSettingsRepository::class);
    }

    public function generateResourcesFile(string $fileName, ZipArchive $zip, string $zipFileName): string
    {
        $items = Resource::where('languagepackid', $this->languagePack->id)
            ->orderBy('name')
            ->get();
        $fileContent = "Name\tLink\tImage\n";

        foreach ($items as $item) {
            $file1 = $item->file ? basename($item->file->file_path) : 'X';
            $file1 = str_replace('.png', '', $file1);

            $fileContent .= "{$item->name}" . self::SEPARATOR .
            "{$item->link}" . self::SEPARATOR .
            "{$file1}" . self::SEPARATOR . "\n";
        }

        $file = "{$this->tempDir}/{$fileName}";
        file_put_contents($file, $fileContent);

        foreach ($items as $item) {
            $this->saveFile(1, $item, $zip, $zipFileName);
        }

        return $file;        
    }

    public function generateShareFile(string $fileName, ZipArchive $zip, string $zipFileName): string
    {
        $repositoryClass = GameSettingsRepository::class;
        $fileContent = "Link\n";
        $settings = app($repositoryClass)->getSettings(false, $this->languagePack);
        foreach ($settings as $setting) {
            if($setting['name'] === GameSettingEnum::SHARE_LINK->value) {
                $fileContent .= $setting['value'];
            }
        }

        $file = "{$this->tempDir}/{$fileName}";
        file_put_contents($file, $fileContent);

        return $file;

    }


    protected function returnSettingValues(array $headerValues, string $fileName, string $repositoryClass): string
    {
        $fileContent = "{$headerValues[0]}\t{$headerValues[1]}\n";
        $settings = app($repositoryClass)->getSettings(false, $this->languagePack);
        foreach ($settings as $setting) {
            if($setting['name'] === GameSettingEnum::SHARE_LINK->value) {
                continue;
            }

            if ($setting['type'] === FieldTypeEnum::CHECKBOX) {
                $value = $setting['value'] ? 'TRUE' : 'FALSE';
            } else {
                $value = !empty($setting['value']) ? $setting['value'] : 'none';
            }
            $fileContent .= $setting['export_key'] . self::SEPARATOR . $value . "\n";
        }

        $file = "{$this->tempDir}/{$fileName}";
        file_put_contents($file, $fileContent);

        return $file;

    }

    public function generateTilesFile(string $tilesFileName, ZipArchive $zip, string $zipFileName): string
    {
        $tiles = Tile::where('languagepackid', $this->languagePack->id)
            ->orderByConfig($this->languagePack, 'tile_orderby')
            ->get();
        $fileContent = "tiles\tOr1\tOr2\tOr3\tType\tAudioName\tUpper\t" .
                        "Type2\tAudioName2\tType3\tAudioName3\t" .
                        "Duration1\tDuration2\tDuration3\t" .
                        "FirstAppearsInStage...\tFirstAppearsInStage...(Type2)\t" .
                        "FirstAppearsInStage...(Type3)\n";

        foreach ($tiles as $tile) {
            $file1 = $tile->file ? basename($tile->file->file_path) : 'X';
            $file1 = str_replace('.mp3', '', $file1);
            $type1 = !empty($tile->type) ? $tile->type : 'none';
            $file2 = $tile->file2 ? basename($tile->file2->file_path) : 'X';
            $file2 = str_replace('.mp3', '', $file2);
            $type2 = !empty($tile->type2) ? $tile->type2 : 'none';
            $file3 = $tile->file3 ? basename($tile->file3->file_path) : 'X';
            $file3 = str_replace('.mp3', '', $file3);
            $type3 = !empty($tile->type3) ? $tile->type3 : 'none';
            $stage1 = $tile->stage ?? '-';
            $stage2 = $tile->stage2 ?? '-';
            $stage3 = $tile->stage3 ?? '-';

            $tileValue = $this->formatSpace($tile->value);
            $or1 = $this->formatSpace($tile->or_1);
            $or2 = $this->formatSpace($tile->or_2);
            $or3 = $this->formatSpace($tile->or_3);
            $upper = $this->formatSpace($tile->upper);

            $fileContent .= "{$tileValue}" . self::SEPARATOR .
            "{$or1}" . self::SEPARATOR .
            "{$or2}" . self::SEPARATOR .
            "{$or3}" . self::SEPARATOR .
            "{$type1}" . self::SEPARATOR .
            "{$file1}" . self::SEPARATOR .
            "{$upper}" . self::SEPARATOR .
            "{$type2}" . self::SEPARATOR .
            "{$file2}" . self::SEPARATOR .
            "{$type3}" . self::SEPARATOR .
            "{$file3}" . self::SEPARATOR .
            "0"  . self::SEPARATOR . "0"  . self::SEPARATOR . "0" . self::SEPARATOR .
            "{$stage1}"  . self::SEPARATOR . "{$stage2}"  . self::SEPARATOR . "{$stage3}" . "\n";
        }

        $tilesFile = "{$this->tempDir}/{$tilesFileName}";
        file_put_contents($tilesFile, $fileContent);

        foreach ($tiles as $tile) {
            $this->saveFile(1, $tile, $zip, $zipFileName);
            $this->saveFile(2, $tile, $zip, $zipFileName);
            $this->saveFile(3, $tile, $zip, $zipFileName);
        }

        return $tilesFile;
    }

    public function generateWordlistFile(string $wordlistFileName, ZipArchive $zip, string $zipFileName): string
    {
        $words = Word::where('languagepackid', $this->languagePack->id)
            ->orderByConfig($this->languagePack, 'word_orderby')
            ->get();
        $localLangName = LanguageSetting::where('languagepackid', $this->languagePack->id)
            ->where('name', LangInfoEnum::LANG_NAME_LOCAL->value)->first()->value;
        $fileContent = "FileName\t$localLangName\tDuration\tMixedTypes\tAdjustment\t" .
                        "FirstAppearsInStage(IFOverrulingDefault)...\n";

        foreach ($words as $word) {
            $mixedTypes = !empty($word->mixed_types) ? $word->mixed_types : '-';
            $storagePath = "/storage/languagepacks/{$this->languagePack->id}/res/raw/";
            $fileName = '';
            if (isset($word->audioFile->file_path)) {
                $fileName = str_replace($storagePath, '', $word->audioFile->file_path);
                $fileName = str_replace('.mp3', '', $fileName);
            }
            $stage = $word->stage ?? '-';
            $fileContent .= "{$fileName}" . self::SEPARATOR .
            "{$word->value}" . self::SEPARATOR .
            "0" . self::SEPARATOR .
            "{$mixedTypes}" . self::SEPARATOR .
            "0" . self::SEPARATOR .
            "{$stage}" . "\n";

            $this->saveWordlistFile($word, $zip, $zipFileName);
        }

        $wordlistFile = "{$this->tempDir}/{$wordlistFileName}";
        file_put_contents($wordlistFile, $fileContent);

        return $wordlistFile;
    }

    public function generateKeyboardFile(string $fileName): string
    {
        $keys = Key::where('languagepackid', $this->languagePack->id)
            ->orderBy('id')
            ->get();
        $fileContent = "keys\ttheme_color\n";

        foreach ($keys as $keyItem) {
            $keyValue = $this->formatSpace($keyItem->value);
            $fileContent .= "{$keyValue}" . self::SEPARATOR . "{$keyItem->color}\n";
        }

        $file = "{$this->tempDir}/{$fileName}";
        file_put_contents($file, $fileContent);

        return $file;
    }

    public function generateNotesFile(string $fileName): string
    {
        $notes = Note::where('languagepackid', $this->languagePack->id)
            ->orderBy('id')
            ->get();
        $fileContent = "#" . self::SEPARATOR . "Note" . self::SEPARATOR . "CreatedAt" . self::SEPARATOR . "UpdatedAt\n";

        $i = 1;
        foreach ($notes as $note) {
            $fileContent .= "{$i}" . self::SEPARATOR
                . "{$note->text}" . self::SEPARATOR
                . $note->created_at?->format('Y-m-d H:i:s') . self::SEPARATOR
                . $note->updated_at?->format('Y-m-d H:i:s') . "\n";
            $i++;
        }

        $file = "{$this->tempDir}/{$fileName}";
        file_put_contents($file, $fileContent);

        return $file;
    }

    public function generateSyllablesFile(string $syllablesFileName, ZipArchive $zip, string $zipFileName): string
    {
        $items = Syllable::where('languagepackid', $this->languagePack->id)
            ->orderBy('value')
            ->get();
        $fileContent = "Syllable\tOr1\tOr2\tOr3\tType\tSyllableAudioName\tDuration\t" .
                        "Color\n";

        foreach ($items as $item) {
            $file1 = $item->file ? basename($item->file->file_path) : 'X';
            $file1 = str_replace('.mp3', '', $file1);

            $syllableValue = $this->formatSpace($item->value);
            $or1 = $this->formatSpace($item->or_1);
            $or2 = $this->formatSpace($item->or_2);
            $or3 = $this->formatSpace($item->or_3);

            $fileContent .= "{$syllableValue}" . self::SEPARATOR .
            "{$or1}" . self::SEPARATOR .
            "{$or2}" . self::SEPARATOR .
            "{$or3}" . self::SEPARATOR .
            "{$file1}" . self::SEPARATOR .
            "0" . self::SEPARATOR .
            "{$item->color}" . self::SEPARATOR . "\n";
        }

        $syllablesFile = "{$this->tempDir}/{$syllablesFileName}";
        file_put_contents($syllablesFile, $fileContent);

        foreach ($items as $item) {
            $this->saveFile(1, $item, $zip, $zipFileName);
        }

        return $syllablesFile;
    }    

public function generateGamesFile(string $fileName, ZipArchive $zip, string $zipFileName): string
    {
        $items = Game::where('languagepackid', $this->languagePack->id)
            ->orderBy('order')
            ->get();
        $fileContent = "Door\tCountry\tChallengeLevel\tColor\tInstructionAudio\tAudioDuration\tSyllOrTile\t" .
                        "StagesIncluded\tFriendly Name\tLookBackWindow\tReqAccuracy\tMinAttempts\n";

        $door = 1;
        foreach ($items as $item) {
            if (!$item->include) {
                continue;
            }
            $file = $item->file ? basename($item->file->file_path) : 'X';
            $file = str_replace('.mp3', '', $file);
            $stagesIncluded = $item->stages_included ?? '-';

            $lookBackWindow = $item->look_back_window ?? 10;
            $reqAccuracy = $item->req_accuracy ?? 0.9;
            $minAttempts = $item->min_attempts ?? 10;

            $fileContent .= "{$door}" . self::SEPARATOR .
            "{$item->country}" . self::SEPARATOR .
            "{$item->level}" . self::SEPARATOR .
            "{$item->color}" . self::SEPARATOR .
            "{$file}" . self::SEPARATOR .
            "{$item->audio_duration}" . self::SEPARATOR .
            "{$item->syll_or_tile}" . self::SEPARATOR .
            "{$stagesIncluded}" . self::SEPARATOR .
            "{$item->friendly_name}" . self::SEPARATOR .
            "{$lookBackWindow}" . self::SEPARATOR .
            "{$reqAccuracy}" . self::SEPARATOR .
            "{$minAttempts}" . self::SEPARATOR . "\n";
            $door++;
        }

        $exportFile = "{$this->tempDir}/{$fileName}";
        file_put_contents($exportFile, $fileContent);

        foreach ($items as $item) {
            $this->saveFile(1, $item, $zip, $zipFileName);
        }

        return $exportFile;
    }    

    private function saveFile(int $nr, Model $item, ZipArchive $zip, string $zipFileName): void
    {
        $fileRelation = $nr > 1 ? "file{$nr}" : 'file';

        if ($item->{$fileRelation}) {
            $file = $item->{$fileRelation}->file_path;
            $extension = pathinfo($file, PATHINFO_EXTENSION);
            $fileName = basename($file);
            $resourceFile = "app/public/languagepacks/{$this->languagePack->id}/res/raw/{$fileName}";
            $outputFolder = 'raw';
            if ($extension === 'png') {
                $outputFolder = 'drawable';
            }
            $outputFolderPath = "{$zipFileName}/res/{$outputFolder}/{$fileName}";
            $zip->addFile(storage_path($resourceFile), $outputFolderPath);
        }
    }

    private function saveWordlistFile(Word $word, ZipArchive $zip, string $zipFileName): void
    {
        if ($word->audioFile) {
            $file = basename($word->audioFile->file_path);
            $resourceFile = "app/public/languagepacks/{$this->languagePack->id}/res/raw/{$file}";
            $outputFolder = "{$zipFileName}/res/raw/{$file}";
            if (file_exists(storage_path($resourceFile))) {
                $zip->addFile(storage_path($resourceFile), $outputFolder);
            }
        }

        if ($word->imageFile) {
            $file = basename($word->imageFile->file_path);
            $resourceFile = "app/public/languagepacks/{$this->languagePack->id}/res/raw/{$file}";
            $outputFolder = "{$zipFileName}/res/drawable/{$file}";
            if (file_exists(storage_path($resourceFile))) {
                $zip->addFile(storage_path($resourceFile), $outputFolder);
                
                // Create a second image file with _2 suffix
                $this->createAndAddResizedImage($word->imageFile->file_path, $zip, $zipFileName);
            }
        }
    }

    private function createAndAddResizedImage(string $originalFilePath, ZipArchive $zip, string $zipFileName): void
    {
        $file = basename($originalFilePath);
        $resourceFile = "app/public/languagepacks/{$this->languagePack->id}/res/raw/{$file}";
        $fullPath = storage_path($resourceFile);
        
        if (!file_exists($fullPath)) {
            return;
        }

        // Get file extension and name without extension
        $pathInfo = pathinfo($file);
        $extension = $pathInfo['extension'];
        $filename = $pathInfo['filename'];
        
        // Create new filename with _2 suffix
        $newFilename = $filename . '_2.' . $extension;
        $tempFilePath = "{$this->tempDir}/{$newFilename}";
        
        // Get image dimensions
        $imageInfo = getimagesize($fullPath);
        if ($imageInfo === false) {
            return;
        }
        
        list($width, $height) = $imageInfo;
        
        // Check if resizing is needed
        if ($width > 512 || $height > 512) {
            // Calculate new dimensions maintaining aspect ratio
            $ratio = min(512 / $width, 512 / $height);
            $newWidth = (int)($width * $ratio);
            $newHeight = (int)($height * $ratio);
            
            // Create image resource based on type
            $sourceImage = null;
            switch ($imageInfo[2]) {
                case IMAGETYPE_PNG:
                    $sourceImage = imagecreatefrompng($fullPath);
                    break;
                case IMAGETYPE_JPEG:
                    $sourceImage = imagecreatefromjpeg($fullPath);
                    break;
                case IMAGETYPE_GIF:
                    $sourceImage = imagecreatefromgif($fullPath);
                    break;
                default:
                    return;
            }
            
            if (!$sourceImage) {
                return;
            }
            
            // Create new image with resized dimensions
            $resizedImage = imagecreatetruecolor($newWidth, $newHeight);
            
            // Preserve transparency for PNG images
            if ($imageInfo[2] === IMAGETYPE_PNG) {
                imagealphablending($resizedImage, false);
                imagesavealpha($resizedImage, true);
                $transparent = imagecolorallocatealpha($resizedImage, 255, 255, 255, 127);
                imagefilledrectangle($resizedImage, 0, 0, $newWidth, $newHeight, $transparent);
            }
            
            // Resize the image
            imagecopyresampled($resizedImage, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            
            // Save the resized image
            switch ($imageInfo[2]) {
                case IMAGETYPE_PNG:
                    imagepng($resizedImage, $tempFilePath, 9);
                    break;
                case IMAGETYPE_JPEG:
                    imagejpeg($resizedImage, $tempFilePath, 90);
                    break;
                case IMAGETYPE_GIF:
                    imagegif($resizedImage, $tempFilePath);
                    break;
            }
            
            // Free memory
            imagedestroy($sourceImage);
            imagedestroy($resizedImage);
        } else {
            // If no resizing needed, just copy the file
            copy($fullPath, $tempFilePath);
        }
        
        // Add the new file to the zip
        $outputFolder = "{$zipFileName}/res/drawable/{$newFilename}";
        $zip->addFile($tempFilePath, $outputFolder);
    }

    private function addFolderToZip($folder, $zip, $outputFolder)
    {
        // Ensure output folder ends with / for proper path concatenation
        if (substr($outputFolder, -1) !== '/') {
            $outputFolder .= '/';
        }
        
        if (!is_dir($folder)) {
            return;
        }
        
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($folder),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        $addedDirs = [];

        foreach ($files as $name => $file) {
            if (!$file->isDir()) {
                $filePath = $file->getRealPath();
                $relativePath = substr($filePath, strlen($folder) + 1);
                
                // Add directory entry if not already added
                $dirPath = dirname($relativePath);
                if ($dirPath !== '.' && !isset($addedDirs[$dirPath])) {
                    $zip->addEmptyDir($outputFolder . $dirPath);
                    $addedDirs[$dirPath] = true;
                }
                
                $zip->addFile($filePath, $outputFolder . $relativePath);
            }
        }
    }   

}
