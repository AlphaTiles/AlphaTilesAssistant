<?php

namespace App\Services;

use App\Models\{File, Game, GameSetting, Key, LanguagePack, LanguageSetting, Note, Resource, Syllable, Tile, Word};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class LanguagePackDuplicator
{
    public const SECTIONS = [
        'lang_info' => ['Lang Info', LanguageSetting::class, []],
        'tiles' => ['Tiles', Tile::class, ['file_id', 'file2_id', 'file3_id']],
        'wordlist' => ['Wordlist', Word::class, ['audiofile_id', 'imagefile_id']],
        'keyboard' => ['Keyboard', Key::class, []],
        'syllables' => ['Syllables', Syllable::class, ['file_id']],
        'resources' => ['Resources', Resource::class, ['file_id']],
        'game_settings' => ['Settings', GameSetting::class, []],
        'games' => ['Games', Game::class, ['file_id']],
        'notes' => ['Notes', Note::class, []],
    ];

    public function duplicate(LanguagePack $source, int $userId, string $name, array $sections): LanguagePack
    {
        $target = null;
        $files = [];
        try {
            return DB::transaction(function () use ($source, $userId, $name, $sections, &$target, &$files) {
                $target = LanguagePack::create(['user_id' => $userId, 'name' => $name]);
                foreach (self::SECTIONS as $section => [, $model, $fileFields]) {
                    if (!in_array($section, $sections, true)) {
                        continue;
                    }
                    foreach ($model::where('languagepackid', $source->id)->get() as $item) {
                        $copy = $item->replicate();
                        $copy->languagepackid = $target->id;
                        foreach ($fileFields as $field) {
                            if ($item->$field) {
                                $copy->$field = $this->copyFile($item->$field, $target, $files);
                            }
                        }
                        if ($section === 'game_settings' && $item->name === 'google_services_json' && $item->value) {
                            $copy->value = $this->copyFile($item->value, $target, $files);
                        }
                        if ($section === 'lang_info' && $item->name === 'lang_name_english') {
                            $copy->value = $name;
                        }
                        $copy->save();
                    }
                }
                return $target;
            });
        } catch (Throwable $e) {
            if ($target) {
                Storage::disk('public')->deleteDirectory("languagepacks/{$target->id}");
            }
            throw $e;
        }
    }

    private function copyFile(int $id, LanguagePack $target, array &$files): int
    {
        if (isset($files[$id])) {
            return $files[$id];
        }
        $file = File::findOrFail($id);
        $path = preg_replace('#^/?storage/(?:public/)?#', '', $file->file_path);
        $destination = "languagepacks/{$target->id}/res/raw/" . basename($path);
        $disk = Storage::disk('public');
        if (!$disk->exists($path) || !$disk->copy($path, $destination)) {
            throw new RuntimeException("Unable to copy file: {$file->name}");
        }
        $copy = $file->replicate();
        $copy->file_path = '/storage/' . $destination;
        $copy->save();
        return $files[$id] = $copy->id;
    }
}
