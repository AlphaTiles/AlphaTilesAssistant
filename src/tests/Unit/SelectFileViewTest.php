<?php

namespace Tests\Unit;

use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class SelectFileViewTest extends TestCase
{
    public function test_previews_use_the_actual_stored_filename(): void
    {
        foreach ([
            ['game', 1, 'game_123.mp3'],
            ['syllable', 1, 'syllable_123.mp3'],
            ['tile', 1, 'tile_123_1.mp3'],
            ['tile', 2, 'tile_123_2.mp3'],
            ['resource', 1, 'resource custom.png'],
        ] as [$prefix, $nr, $filename]) {
            $fileField = $nr > 1 ? "file{$nr}" : 'file';
            $idField = $nr > 1 ? "file{$nr}_id" : 'file_id';
            $item = (object) [
                'id' => 123,
                'languagepackid' => 5,
                'type2' => 'C',
                $fileField => (object) ['id' => 9, 'file_path' => "/storage/languagepacks/5/res/raw/{$filename}"],
                $idField => 9,
            ];
            $html = view('components.select-file', [
                'nr' => $nr, 'key' => '0', 'prefix' => $prefix,
                'item' => $item, 'errorKeys' => null, 'errors' => new ViewErrorBag(),
            ])->render();

            $this->assertStringContainsString('/languagepack/items/5/download/' . rawurlencode($filename) . '?', $html);
            $this->assertStringContainsString("items[0][{$idField}]", $html);
        }
    }

    public function test_missing_file_relation_keeps_the_file_id_without_rendering_a_preview(): void
    {
        $html = view('components.select-file', [
            'nr' => 1, 'key' => '0', 'prefix' => 'game',
            'item' => (object) ['id' => 123, 'languagepackid' => 5, 'file' => null, 'file_id' => 9],
            'errorKeys' => null, 'errors' => new ViewErrorBag(),
        ])->render();

        $this->assertStringContainsString('items[0][file_id]', $html);
        $this->assertStringNotContainsString('<audio', $html);
    }
}
