<?php

namespace Tests\Feature;

use App\Models\{File, GameSetting, LanguagePack, LanguageSetting, Tile, User, Word};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DuplicateLanguagePackTest extends TestCase
{
    use RefreshDatabase;

    public function test_selected_tabs_and_files_are_copied_independently(): void
    {
        Storage::fake('public');
        $pack = LanguagePack::factory()->create();
        $path = "languagepacks/{$pack->id}/res/raw/tile_001.mp3";
        Storage::disk('public')->put($path, 'audio');
        $file = new File();
        $file->name = 'audio.mp3';
        $file->file_path = '/storage/' . $path;
        $file->save();
        LanguageSetting::create(['languagepackid' => $pack->id, 'name' => 'lang_name_english', 'value' => $pack->name]);
        Tile::factory()->create(['languagepackid' => $pack->id, 'file_id' => $file->id]);
        Word::factory()->create(['languagepackid' => $pack->id]);
        GameSetting::create(['languagepackid' => $pack->id, 'name' => 'google_services_json', 'value' => $file->id]);

        $this->actingAs($pack->owner)->post(route('languagepack.duplicate.store', $pack), [
            'name' => 'My copy', 'sections' => ['lang_info' => '1', 'tiles' => '1', 'wordlist' => '0', 'game_settings' => '1'],
        ])->assertRedirect('/dashboard');

        $copy = LanguagePack::where('name', 'My copy')->firstOrFail();
        $this->assertSame($pack->user_id, $copy->user_id);
        $this->assertSame('My copy', $copy->langInfo()->where('name', 'lang_name_english')->firstOrFail()->value);
        $this->assertCount(0, $copy->words);
        $newFile = $copy->tiles()->firstOrFail()->file;
        $this->assertNotEquals($file->id, $newFile->id);
        $this->assertEquals($newFile->id, $copy->gameSettings()->where('name', 'google_services_json')->firstOrFail()->value);
        Storage::disk('public')->assertExists("languagepacks/{$copy->id}/res/raw/tile_001.mp3");
        Storage::disk('public')->delete($path);
        $this->assertSame('audio', Storage::disk('public')->get("languagepacks/{$copy->id}/res/raw/tile_001.mp3"));
    }

    public function test_unrelated_users_cannot_duplicate_a_pack(): void
    {
        $pack = LanguagePack::factory()->create();
        $this->actingAs(User::factory()->create())->post(route('languagepack.duplicate.store', $pack), [
            'name' => 'Copy', 'sections' => ['tiles' => '1'],
        ])->assertForbidden();
    }
}
