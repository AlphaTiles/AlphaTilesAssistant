<?php

namespace App\Services;

use App\Models\File;
use App\Models\LanguagePack;
use App\Models\Word;
use App\Models\Tile;
use App\Models\Syllable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class MediaImporter
{
    public const TYPES = ['word_audio', 'word_image', 'tile_audio', 'syllable_audio'];

    /** Replace media whose exported filename uniquely matches a record in this pack. */
    public function import(LanguagePack $pack, GoogleService $drive, string $folderId, array $types): array
    {
        $folders = collect($drive->listFiles($folderId));
        $updated = 0;
        $errors = [];
        foreach ($types as $type) {
            $type = ['audio' => 'word_audio', 'image' => 'word_image'][$type] ?? $type;
            $definitions = [
                'word_audio' => ['audio_words', Word::class, ['audioFile' => 'audiofile_id'], 'audio'],
                'word_image' => ['images_words', Word::class, ['imageFile' => 'imagefile_id'], 'image'],
                'tile_audio' => ['audio_tiles_optional', Tile::class, ['file' => 'file_id', 'file2' => 'file2_id', 'file3' => 'file3_id'], 'audio'],
                'syllable_audio' => ['audio_syllables_optional', Syllable::class, ['file' => 'file_id'], 'audio'],
            ];
            if (!isset($definitions[$type])) {
                throw new RuntimeException('Unknown media type.');
            }
            [$folderName, $model, $relations, $mediaType] = $definitions[$type];
            $matches = $folders->filter(fn ($folder) => $folder->getName() === $folderName && $folder->getMimeType() === 'application/vnd.google-apps.folder');
            if ($matches->count() !== 1) {
                $errors[] = __('Expected one :folder folder; found :count.', ['folder' => $folderName, 'count' => $matches->count()]);
                continue;
            }
            $names = [];
            $items = $model::with(array_keys($relations))->where('languagepackid', $pack->id)->get();
            foreach ($items as $item) {
                foreach ($relations as $relation => $column) {
                    $media = $item->$relation;
                    if ($type === 'tile_audio') {
                        // The tile export uses the upload's original name, not its stored path.
                        if (!$media || !$media->name) {
                            continue;
                        }
                        $base = pathinfo($media->name, PATHINFO_FILENAME);
                    } elseif ($type === 'syllable_audio') {
                        // The syllable export always uses its current ID, even after duplication.
                        $base = 'syllable_' . str_pad($item->id, 3, '0', STR_PAD_LEFT);
                    } else {
                        $base = $media && $media->file_path
                            ? pathinfo($media->file_path, PATHINFO_FILENAME)
                            : 'word_' . str_pad($item->id, 3, '0', STR_PAD_LEFT);
                    }
                    $names[strtolower($base)][] = [$item, $column, $media];
                }
            }
            $seen = [];
            $files = $drive->listFiles($matches->first()->getId());
            // Only filenames exported for this pack are accepted, and each must match one audio slot or image.
            $counts = [];
            foreach ($files as $file) {
                $extension = strtolower(pathinfo($file->getName(), PATHINFO_EXTENSION));
                $base = strtolower(pathinfo($file->getName(), PATHINFO_FILENAME));
                if (isset($names[$base]) && ($mediaType === 'audio' ? $extension === 'mp3' : in_array($extension, ['png', 'jpg', 'jpeg'], true))) {
                    $counts[$base] = ($counts[$base] ?? 0) + 1;
                }
            }
            foreach ($files as $file) {
                $extension = strtolower(pathinfo($file->getName(), PATHINFO_EXTENSION));
                $base = strtolower(pathinfo($file->getName(), PATHINFO_FILENAME));
                if (!isset($counts[$base]) || !($mediaType === 'audio' ? $extension === 'mp3' : in_array($extension, ['png', 'jpg', 'jpeg'], true))) {
                    continue;
                }
                if ($counts[$base] > 1 || count($names[$base]) !== 1) {
                    if (!isset($seen[$base])) {
                        $errors[] = __('Ambiguous filename :name; no file was imported for it.', ['name' => $base]);
                        $seen[$base] = true;
                    }
                    continue;
                }
                [$item, $column, $media] = $names[$base][0];
                try {
                    $contents = $drive->downloadFileContents($file->getId());
                    $limit = $mediaType === 'audio' ? ValidationService::MAX_AUDIO_BYTES : ValidationService::MAX_IMAGE_BYTES;
                    if (strlen($contents) === 0 || strlen($contents) > $limit) {
                        throw new RuntimeException(__('File must be non-empty and no larger than :limit bytes.', ['limit' => $limit]));
                    }
                    if ($mediaType === 'image' && !@getimagesizefromstring($contents)) {
                        throw new RuntimeException(__('File is not a valid image.'));
                    }
                    $this->replace($item, $column, $media, $mediaType, $extension, $file->getName(), $contents);
                    $updated++;
                } catch (Throwable $e) {
                    report($e);
                    $errors[] = "{$file->getName()}: {$e->getMessage()}";
                }
            }
        }
        return ['updated' => $updated, 'errors' => $errors];
    }

    private function replace(Model $item, string $column, ?File $media, string $type, string $extension, string $name, string $contents): void
    {
        // Keep the existing stored filename, which can differ from the exported name.
        $base = $media && $media->file_path
            ? pathinfo($media->file_path, PATHINFO_FILENAME)
            : pathinfo($name, PATHINFO_FILENAME);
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
