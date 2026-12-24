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
    private const MAX_IMAGE_DIMENSION = 512;
    private const MIN_EXPORT_EXECUTION_TIME = 300;
    private array $resizedImages = [];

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
        $originalExecutionTime = (int) ini_get('max_execution_time');
        $extendExecutionTime = $originalExecutionTime > 0 && $originalExecutionTime < self::MIN_EXPORT_EXECUTION_TIME;
        if ($extendExecutionTime) {
            set_time_limit(self::MIN_EXPORT_EXECUTION_TIME);
        }

        try {
            return $this->generateZip();
        } finally {
            if ($extendExecutionTime) {
                set_time_limit($originalExecutionTime);
            }
        }
    }

    private function generateZip(): string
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
            ->with('file')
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
                $value = $setting['value'] !== null && $setting['value'] !== '' ? $setting['value'] : 'none';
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
            ->with(['file', 'file2', 'file3'])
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
            $this->saveFile(3, $tile, $zip, $zipFileName);
        }

        return $tilesFile;
    }

    public function generateWordlistFile(string $wordlistFileName, ZipArchive $zip, string $zipFileName): string
    {
        $this->resizedImages = [];
        $words = Word::where('languagepackid', $this->languagePack->id)
            ->with(['audioFile', 'imageFile'])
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
                . NoteExportFormatter::format($note->text) . self::SEPARATOR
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
            ->with('file')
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
            ->with('file')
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
            if ($item->include) {
                $this->saveFile(1, $item, $zip, $zipFileName);
            }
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

        $pathInfo = pathinfo($file);
        $newFilename = $pathInfo['filename'] . '_2.' . $pathInfo['extension'];
        if (isset($this->resizedImages[$newFilename])) {
            return;
        }
        $tempFilePath = "{$this->tempDir}/{$newFilename}";
        $imageInfo = getimagesize($fullPath);
        if ($imageInfo === false) {
            return;
        }

        [$width, $height] = $imageInfo;
        if ($width <= self::MAX_IMAGE_DIMENSION && $height <= self::MAX_IMAGE_DIMENSION) {
            copy($fullPath, $tempFilePath);
        } elseif (!$this->resizeImage($fullPath, $tempFilePath, $imageInfo)) {
            return;
        }

        if ($zip->addFile($tempFilePath, "{$zipFileName}/res/drawable/{$newFilename}")) {
            $this->resizedImages[$newFilename] = true;
        }
    }

    private function resizeImage(string $sourcePath, string $destinationPath, array $imageInfo): bool
    {
        [$width, $height, $type] = $imageInfo;
        $ratio = min(self::MAX_IMAGE_DIMENSION / $width, self::MAX_IMAGE_DIMENSION / $height);
        $newWidth = max(1, (int) ($width * $ratio));
        $newHeight = max(1, (int) ($height * $ratio));

        // GD decodes the entire source image before resizing it.
        $originalLimit = ini_get('memory_limit');
        $limitBytes = $this->memoryLimitInBytes($originalLimit);
        $requiredBytes = (int) (memory_get_usage(true) + ($width * $height * 8)
            + ($newWidth * $newHeight * 8) + 32 * 1024 * 1024);
        $limitRaised = $limitBytes !== -1 && $requiredBytes > $limitBytes;
        if ($limitRaised && ini_set('memory_limit', (string) $requiredBytes) === false) {
            throw new \RuntimeException('Unable to allocate enough memory to resize export image: ' . basename($sourcePath));
        }

        $sourceImage = null;
        $resizedImage = null;
        try {
            $sourceImage = match ($type) {
                IMAGETYPE_PNG => imagecreatefrompng($sourcePath),
                IMAGETYPE_JPEG => imagecreatefromjpeg($sourcePath),
                IMAGETYPE_GIF => imagecreatefromgif($sourcePath),
                default => null,
            };
            if (!$sourceImage) {
                return false;
            }

            $resizedImage = imagecreatetruecolor($newWidth, $newHeight);
            if ($type === IMAGETYPE_PNG) {
                imagealphablending($resizedImage, false);
                imagesavealpha($resizedImage, true);
                $transparent = imagecolorallocatealpha($resizedImage, 255, 255, 255, 127);
                imagefilledrectangle($resizedImage, 0, 0, $newWidth, $newHeight, $transparent);
            }

            imagecopyresampled($resizedImage, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            match ($type) {
                IMAGETYPE_PNG => imagepng($resizedImage, $destinationPath, 9),
                IMAGETYPE_JPEG => imagejpeg($resizedImage, $destinationPath, 90),
                IMAGETYPE_GIF => imagegif($resizedImage, $destinationPath),
            };

            return true;
        } finally {
            if ($sourceImage) {
                imagedestroy($sourceImage);
            }
            if ($resizedImage) {
                imagedestroy($resizedImage);
            }
            unset($sourceImage, $resizedImage);
            if ($limitRaised) {
                ini_set('memory_limit', $originalLimit);
            }
        }
    }

    private function memoryLimitInBytes(string $limit): int
    {
        $value = (int) $limit;
        if ($value < 0) {
            return -1;
        }

        switch (strtolower(substr(trim($limit), -1))) {
            case 'g': $value *= 1024;
            case 'm': $value *= 1024;
            case 'k': $value *= 1024;
        }

        return $value;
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
