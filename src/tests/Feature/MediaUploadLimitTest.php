<?php

namespace Tests\Feature;

use App\Models\LanguagePack;
use App\Models\Resource;
use App\Models\Syllable;
use App\Models\Tile;
use App\Models\Word;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MediaUploadLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_tile_audio_slot_rejects_oversized_uploads(): void
    {
        $pack = LanguagePack::factory()->create();
        $tile = Tile::factory()->create(['languagepackid' => $pack->id]);
        foreach (['file', 'file2', 'file3'] as $field) {
            $audio = UploadedFile::fake()->create('tile.mp3', 0, 'audio/mpeg');
            $audio->sizeToReport = 50001;
            $this->actingAs($pack->owner)->patch("/languagepack/tiles/{$pack->id}", [
                'orderBy' => 'value',
                'items' => [['id' => $tile->id, 'languagepackid' => $pack->id, $field => $audio]],
            ])->assertSessionHasErrors("items.0.{$field}");
        }
    }

    public function test_syllable_and_resource_uploads_are_rejected_before_saving(): void
    {
        $pack = LanguagePack::factory()->create();
        $syllable = Syllable::factory()->create(['languagepackid' => $pack->id]);
        $audio = UploadedFile::fake()->create('syllable.mp3', 0, 'audio/mpeg');
        $audio->sizeToReport = 50001;
        $this->actingAs($pack->owner)->patch("/languagepack/syllables/{$pack->id}", [
            'items' => [['id' => $syllable->id, 'languagepackid' => $pack->id, 'color' => 1, 'file' => $audio]],
        ])->assertSessionHasErrors('items.0.file');
        $this->assertNull($syllable->fresh()->file_id);

        $resource = Resource::create(['languagepackid' => $pack->id, 'name' => 'resource', 'link' => 'https://example.com']);
        $image = UploadedFile::fake()->image('resource.png');
        $image->sizeToReport = 300001;
        $this->actingAs($pack->owner)->patch("/languagepack/resources/{$pack->id}", [
            'items' => [['id' => $resource->id, 'languagepackid' => $pack->id, 'name' => 'resource', 'link' => 'https://example.com', 'file' => $image]],
        ])->assertSessionHasErrors('items.0.file');
        $this->assertNull($resource->fresh()->file_id);
    }

    public function test_word_upload_is_rejected_before_saving_other_changes(): void
    {
        $pack = LanguagePack::factory()->create();
        $word = Word::factory()->create(['languagepackid' => $pack->id, 'value' => 'original']);
        $audio = UploadedFile::fake()->create('word.mp3', 0, 'audio/mpeg');
        $audio->sizeToReport = 50001;
        $this->actingAs($pack->owner)->patch("/languagepack/wordlist/{$pack->id}", [
            'orderBy' => 'value',
            'words' => [['id' => $word->id, 'languagepackid' => $pack->id, 'value' => 'changed', 'mixed_types' => '', 'audioFile' => $audio]],
        ])->assertSessionHasErrors('words.0.audioFile');
        $this->assertSame('original', $word->fresh()->value);
    }
}
