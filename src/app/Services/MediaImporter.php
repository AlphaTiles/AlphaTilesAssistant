<?php

namespace App\Services;

use App\Models\File;
use App\Models\LanguagePack;
use App\Models\Word;
use App\Models\Tile;
use App\Models\Syllable;
use App\Services\Traits\FormatSpaceTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class MediaImporter
{
    use FormatSpaceTrait;
    public const TYPES = ['word_audio', 'word_image', 'tile_audio', 'syllable_audio'];

    /** Match existing records by their values and media by the names in the export sheet. */
    public function import(LanguagePack $pack, GoogleService $drive, string $folderId, array $types): array
    {
        $folderFiles = $drive->listFiles($folderId);
        $definitions = [
            'word_audio' => ['audio_words', 'wordlist', Word::class, 1, [['audioFile', 'audiofile_id', 0, 'audio']]],
            'word_image' => ['images_words', 'wordlist', Word::class, 1, [['imageFile', 'imagefile_id', 0, 'image']]],
            'tile_audio' => ['audio_tiles_optional', 'gametiles', Tile::class, 0, [['file', 'file_id', 5, 'audio'], ['file2', 'file2_id', 8, 'audio'], ['file3', 'file3_id', 10, 'audio']]],
            'syllable_audio' => ['audio_syllables_optional', 'syllables', Syllable::class, 0, [['file', 'file_id', 4, 'audio']]],
        ];
        $updated = 0;
        $errors = [];
        $worksheets = [];
        foreach ($types as $type) {
            $type = ['audio' => 'word_audio', 'image' => 'word_image'][$type] ?? $type;
            if (!isset($definitions[$type])) {
                throw new RuntimeException('Unknown media type.');
            }
            [$folderName, $worksheet, $model, $valueColumn, $slots] = $definitions[$type];
            $matches = collect($folderFiles)->filter(fn ($folder) => $folder->getName() === $folderName && $folder->getMimeType() === 'application/vnd.google-apps.folder');
            if ($matches->count() !== 1) {
                $errors[] = __('Expected one :folder folder; found :count.', ['folder' => $folderName, 'count' => $matches->count()]);
                continue;
            }
            try {
                if (!array_key_exists($worksheet, $worksheets)) {
                    $worksheets[$worksheet] = $drive->readExportWorksheet($folderFiles, $worksheet);
                }
                $result = $this->importWorksheetMedia($pack, $drive, $worksheets[$worksheet], $matches->first()->getId(), $model, $valueColumn, $slots);
                $updated += $result['updated'];
                $errors = array_merge($errors, $result['errors']);
            } catch (Throwable $e) {
                report($e);
                $errors[] = __('Could not import media from :folder: :message', ['folder' => $folderName, 'message' => $e->getMessage()]);
            }
        }
        return ['updated' => $updated, 'errors' => $errors];
    }

    private function importWorksheetMedia(LanguagePack $pack, GoogleService $drive, array $rows, string $folderId, string $model, int $valueColumn, array $slots): array
    {
        $valueKey = fn ($value) => $model === Syllable::class
            ? ($this->formatSpace($value) ?? '')
            : ($model === Tile::class ? $this->normalizeSpaceTokenForComparison($value) : ($value ?? ''));
        $items = $model::with(array_column($slots, 0))->where('languagepackid', $pack->id)->get()
            ->groupBy(fn ($item) => $valueKey($item->value));
        $rowCounts = [];
        foreach (array_slice($rows, 1) as $row) {
            $value = $valueKey(isset($row[$valueColumn]) ? (string) $row[$valueColumn] : null);
            if ($value !== '') {
                $rowCounts[$value] = ($rowCounts[$value] ?? 0) + 1;
            }
        }
        $files = [];
        foreach ($drive->listFiles($folderId) as $file) {
            $files[mb_strtolower($file->getName())][] = $file;
        }
        $updated = 0;
        $errors = [];
        foreach (array_slice($rows, 1) as $row) {
            $value = $valueKey(isset($row[$valueColumn]) ? (string) $row[$valueColumn] : null);
            if ($value === '') {
                continue;
            }
            $matching = $items->get($value, collect());
            if ($matching->count() !== 1 || $rowCounts[$value] !== 1) {
                $errors[] = __('Cannot uniquely match item :value; its media was not imported.', ['value' => $value]);
                continue;
            }
            $item = $matching->first();
            foreach ($slots as [$relation, $column, $nameColumn, $type]) {
                $name = trim((string) ($row[$nameColumn] ?? ''));
                if ($name === '' || strtolower($name) === 'x') {
                    continue;
                }
                $extensions = $type === 'audio' ? ['mp3'] : ['png', 'jpg', 'jpeg'];
                $providedExtension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $candidates = in_array($providedExtension, $extensions, true) ? [$name] : array_map(fn ($extension) => $name . '.' . $extension, $extensions);
                $matches = [];
                foreach ($candidates as $candidate) {
                    $matches = array_merge($matches, $files[mb_strtolower($candidate)] ?? []);
                }
                if (count($matches) !== 1) {
                    $errors[] = __('Expected one media file for :name; found :count.', ['name' => $name, 'count' => count($matches)]);
                    continue;
                }
                $file = $matches[0];
                $filename = $file->getName();
                $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                try {
                    $contents = $drive->downloadFileContents($file->getId());
                    $limit = $type === 'audio' ? ValidationService::MAX_AUDIO_BYTES : ValidationService::MAX_IMAGE_BYTES;
                    if (strlen($contents) === 0 || strlen($contents) > $limit) {
                        throw new RuntimeException(__('File must be non-empty and no larger than :limit bytes.', ['limit' => $limit]));
                    }
                    if ($type === 'image' && !@getimagesizefromstring($contents)) {
                        throw new RuntimeException(__('File is not a valid image.'));
                    }
                    $prefix = $model === Tile::class ? 'tile' : ($model === Syllable::class ? 'syllable' : 'word');
                    $suffix = $model === Tile::class ? '_' . ($column === 'file_id' ? 1 : ($column === 'file2_id' ? 2 : 3)) : '';
                    $storedName = $prefix . '_' . str_pad($item->id, 3, '0', STR_PAD_LEFT) . $suffix . '.' . $extension;
                    $this->replace($item, $column, $item->$relation, $type, $extension, $filename, $contents, $storedName);
                    $updated++;
                } catch (Throwable $e) {
                    report($e);
                    $errors[] = "{$filename}: {$e->getMessage()}";
                }
            }
        }
        return ['updated' => $updated, 'errors' => $errors];
    }

    private function replace(Model $item, string $column, ?File $media, string $type, string $extension, string $name, string $contents, ?string $storedName = null): void
    {
        // Keep the existing stored filename, which can differ from the exported name.
        $base = $media && $media->file_path
            ? pathinfo($media->file_path, PATHINFO_FILENAME)
            : pathinfo($storedName ?? $name, PATHINFO_FILENAME);
        $path = "languagepacks/{$item->languagepackid}/res/raw/{$base}.{$extension}";
        $disk = Storage::disk('public');
        // Preserve the existing file if updating the database fails.
        $previous = $disk->exists($path) ? $disk->get($path) : null;
        if (!$disk->put($path, $contents)) {
            throw new RuntimeException(__('Could not save the file.'));
        }
        try {
            DB::transaction(function () use ($item, $column, $type, $name, $path) {
                $file = new File();
                $file->name = $name;
                $file->type = $type;
                $file->file_path = '/storage/' . $path;
                $file->save();
                $item->$column = $file->id;
                $item->save();
            });
        } catch (Throwable $e) {
            $previous === null ? $disk->delete($path) : $disk->put($path, $previous);
            throw $e;
        }
    }
}
