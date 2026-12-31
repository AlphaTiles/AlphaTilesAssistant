<?php

namespace Tests\Feature;

use App\Jobs\ImportMediaJob;
use App\Models\File;
use App\Models\LanguagePack;
use App\Models\User;
use App\Models\Word;
use App\Models\Tile;
use App\Models\Syllable;
use App\Services\GoogleService;
use App\Services\MediaImporter;
use Google\Service\Drive\DriveFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class MediaImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_replaces_selected_audio_and_leaves_other_media_and_words_unchanged(): void
    {
        Storage::fake('public');
        $pack = LanguagePack::factory()->create();
        $word = Word::factory()->create(['languagepackid' => $pack->id]);
        $otherPack = LanguagePack::factory()->create();
        $otherWord = Word::factory()->create(['languagepackid' => $otherPack->id]);
        $old = new File();
        $old->name = 'old.mp3';
        $old->type = 'audio';
        $old->file_path = "/storage/languagepacks/{$pack->id}/res/raw/word_999.mp3";
        $old->save();
        $word->audiofile_id = $old->id;
        $word->save();
        $folder = new DriveFile(['id' => 'audio-folder', 'name' => 'audio_words', 'mimeType' => 'application/vnd.google-apps.folder']);
        $incoming = new DriveFile(['id' => 'audio-file', 'name' => 'spoken-hello.mp3']);
        $unrelated = new DriveFile(['id' => 'other', 'name' => 'word_' . str_pad($otherWord->id, 3, '0', STR_PAD_LEFT) . '.mp3']);
        $drive = Mockery::mock(GoogleService::class);
        $drive->shouldReceive('listFiles')->with('root')->once()->andReturn([$folder]);
        $drive->shouldReceive('readExportWorksheet')->with(Mockery::type('array'), 'wordlist')->once()->andReturn([['FileName', 'Word'], ['spoken-hello', $word->value]]);
        $drive->shouldReceive('listFiles')->with('audio-folder')->once()->andReturn([$incoming, $unrelated]);
        $drive->shouldReceive('downloadFileContents')->with('audio-file')->once()->andReturn('new audio');

        $result = app(MediaImporter::class)->import($pack, $drive, 'root', ['audio']);

        $this->assertSame(1, $result['updated']);
        $this->assertSame([], $result['errors']);
        $word->refresh();
        $this->assertNotEquals($old->id, $word->audiofile_id);
        $this->assertNull($word->imagefile_id);
        $this->assertNull($otherWord->fresh()->audiofile_id);
        $this->assertSame('new audio', Storage::disk('public')->get(ltrim(str_replace('/storage/', '', $word->audioFile->file_path), '/')));
    }

    public function test_ambiguous_files_are_not_imported(): void
    {
        $pack = LanguagePack::factory()->create();
        $word = Word::factory()->create(['languagepackid' => $pack->id]);
        $base = 'word_' . str_pad($word->id, 3, '0', STR_PAD_LEFT);
        $folder = new DriveFile(['id' => 'images', 'name' => 'images_words', 'mimeType' => 'application/vnd.google-apps.folder']);
        $drive = Mockery::mock(GoogleService::class);
        $drive->shouldReceive('listFiles')->with('root')->andReturn([$folder]);
        $drive->shouldReceive('readExportWorksheet')->with(Mockery::type('array'), 'wordlist')->andReturn([['FileName', 'Word'], [$base, $word->value]]);
        $drive->shouldReceive('listFiles')->with('images')->andReturn([
            new DriveFile(['id' => 'a', 'name' => $base . '.jpg']),
            new DriveFile(['id' => 'b', 'name' => $base . '.png']),
        ]);
        $drive->shouldNotReceive('downloadFileContents');
        $result = app(MediaImporter::class)->import($pack, $drive, 'root', ['image']);
        $this->assertSame(0, $result['updated']);
        $this->assertCount(1, $result['errors']);
        $this->assertNull($word->fresh()->imagefile_id);
    }

    public function test_word_images_and_syllable_audio_use_names_from_their_worksheets(): void
    {
        Storage::fake('public');
        $pack = LanguagePack::factory()->create();
        $word = Word::factory()->create(['languagepackid' => $pack->id, 'value' => 'hello']);
        $syllable = Syllable::factory()->create(['languagepackid' => $pack->id, 'value' => 'ba']);
        $folder = fn ($id, $name) => new DriveFile(['id' => $id, 'name' => $name, 'mimeType' => 'application/vnd.google-apps.folder']);
        $drive = Mockery::mock(GoogleService::class);
        $drive->shouldReceive('listFiles')->with('root')->once()->andReturn([$folder('images', 'images_words'), $folder('syllables', 'audio_syllables_optional')]);
        $drive->shouldReceive('readExportWorksheet')->with(Mockery::type('array'), 'wordlist')->once()->andReturn([['filename', 'word'], ['picture-choice', 'hello']]);
        $drive->shouldReceive('readExportWorksheet')->with(Mockery::type('array'), 'syllables')->once()->andReturn([['syllable'], ['ba', '', '', '', 'spoken-ba']]);
        $drive->shouldReceive('listFiles')->with('images')->once()->andReturn([new DriveFile(['id' => 'image', 'name' => 'picture-choice.png'])]);
        $drive->shouldReceive('listFiles')->with('syllables')->once()->andReturn([new DriveFile(['id' => 'audio', 'name' => 'spoken-ba.mp3'])]);
        $drive->shouldReceive('downloadFileContents')->with('image')->once()->andReturn(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a1sAAAAASUVORK5CYII='));
        $drive->shouldReceive('downloadFileContents')->with('audio')->once()->andReturn('audio');
        $result = app(MediaImporter::class)->import($pack, $drive, 'root', ['word_image', 'syllable_audio']);
        $this->assertSame(['updated' => 2, 'errors' => []], $result);
        $this->assertSame('picture-choice.png', $word->fresh()->imageFile->name);
        $this->assertNull($word->fresh()->audiofile_id);
        $this->assertSame('spoken-ba.mp3', $syllable->fresh()->file->name);
    }

    public function test_duplicate_words_are_not_matched_to_an_arbitrary_record(): void
    {
        $pack = LanguagePack::factory()->create();
        Word::factory()->count(2)->create(['languagepackid' => $pack->id, 'value' => 'same']);
        $drive = Mockery::mock(GoogleService::class);
        $drive->shouldReceive('listFiles')->with('root')->andReturn([new DriveFile(['id' => 'audio', 'name' => 'audio_words', 'mimeType' => 'application/vnd.google-apps.folder'])]);
        $drive->shouldReceive('readExportWorksheet')->with(Mockery::type('array'), 'wordlist')->andReturn([['FileName', 'Word'], ['sound', 'same']]);
        $drive->shouldReceive('listFiles')->with('audio')->andReturn([new DriveFile(['id' => 'file', 'name' => 'sound.mp3'])]);
        $drive->shouldNotReceive('downloadFileContents');
        $result = app(MediaImporter::class)->import($pack, $drive, 'root', ['word_audio']);
        $this->assertSame(0, $result['updated']);
        $this->assertCount(1, $result['errors']);
    }

    public function test_tile_and_syllable_audio_match_the_names_used_by_drive_export(): void
    {
        Storage::fake('public');
        $pack = LanguagePack::factory()->create();
        $tile = Tile::factory()->create(['languagepackid' => $pack->id, 'type2' => 'C', 'type3' => 'C']);
        $syllable = Syllable::factory()->create(['languagepackid' => $pack->id]);
        foreach (['file_id' => 'first', 'file2_id' => 'second', 'file3_id' => 'third'] as $column => $name) {
            $file = new File();
            $file->name = $name . '.mp3';
            $file->type = 'audio';
            $file->file_path = "/storage/languagepacks/{$pack->id}/res/raw/tile_{$tile->id}_{$name}.mp3";
            $file->save();
            $tile->$column = $file->id;
        }
        $tile->save();
        $originalSyllableFile = new File();
        $originalSyllableFile->name = 'original-name.mp3';
        $originalSyllableFile->type = 'audio';
        $originalSyllableFile->file_path = "/storage/languagepacks/{$pack->id}/res/raw/old-syllable.mp3";
        $originalSyllableFile->save();
        $syllable->file_id = $originalSyllableFile->id;
        $syllable->save();

        $folder = fn ($id, $name) => new DriveFile(['id' => $id, 'name' => $name, 'mimeType' => 'application/vnd.google-apps.folder']);
        $drive = Mockery::mock(GoogleService::class);
        $drive->shouldReceive('listFiles')->with('root')->once()->andReturn([
            $folder('tiles', 'audio_tiles_optional'), $folder('syllables', 'audio_syllables_optional'),
        ]);
        $drive->shouldReceive('readExportWorksheet')->with(Mockery::type('array'), 'gametiles')->once()->andReturn([
            ['tiles'], [$tile->value, '', '', '', 'C', 'first', '', 'C', 'second', 'C', 'third'],
        ]);
        $drive->shouldReceive('listFiles')->with('tiles')->once()->andReturn([
            new DriveFile(['id' => 'first', 'name' => 'first.mp3']),
            new DriveFile(['id' => 'second', 'name' => 'second.mp3']),
            new DriveFile(['id' => 'third', 'name' => 'third.mp3']),
        ]);
        $drive->shouldReceive('readExportWorksheet')->with(Mockery::type('array'), 'syllables')->once()->andReturn([['Syllable'], [$syllable->value, '', '', '', 'syllable_' . str_pad($syllable->id, 3, '0', STR_PAD_LEFT)]]);
        $drive->shouldReceive('listFiles')->with('syllables')->once()->andReturn([
            new DriveFile(['id' => 'syllable', 'name' => 'syllable_' . str_pad($syllable->id, 3, '0', STR_PAD_LEFT) . '.mp3']),
        ]);
        foreach (['first', 'second', 'third', 'syllable'] as $name) {
            $drive->shouldReceive('downloadFileContents')->with($name)->once()->andReturn('audio-' . $name);
        }
        $result = app(MediaImporter::class)->import($pack, $drive, 'root', ['tile_audio', 'syllable_audio']);

        $this->assertSame(['updated' => 4, 'errors' => []], $result);
        $tile->refresh();
        foreach (['file' => 'first', 'file2' => 'second', 'file3' => 'third'] as $relation => $name) {
            $this->assertSame($name . '.mp3', $tile->$relation->name);
            $this->assertSame('audio-' . $name, Storage::disk('public')->get("languagepacks/{$pack->id}/res/raw/tile_{$tile->id}_{$name}.mp3"));
        }
        $syllable->refresh();
        $this->assertNotEquals($originalSyllableFile->id, $syllable->file_id);
        $this->assertSame('audio-syllable', Storage::disk('public')->get("languagepacks/{$pack->id}/res/raw/old-syllable.mp3"));
    }

    public function test_tile_audio_uses_sheet_audio_name_even_when_the_tile_has_no_existing_file(): void
    {
        Storage::fake('public');
        $pack = LanguagePack::factory()->create();
        $tile = Tile::factory()->create(['languagepackid' => $pack->id, 'value' => 'a']);
        $drive = Mockery::mock(GoogleService::class);
        $drive->shouldReceive('listFiles')->with('root')->andReturn([
            new DriveFile(['id' => 'tiles', 'name' => 'audio_tiles_optional', 'mimeType' => 'application/vnd.google-apps.folder']),
        ]);
        $drive->shouldReceive('readExportWorksheet')->with(Mockery::type('array'), 'gametiles')->andReturn([
            ['tiles'], ['a', '', '', '', 'C', 'new-audio'],
        ]);
        $drive->shouldReceive('listFiles')->with('tiles')->andReturn([new DriveFile(['id' => 'a', 'name' => 'new-audio.mp3'])]);
        $drive->shouldReceive('downloadFileContents')->with('a')->once()->andReturn('updated audio');
        $result = app(MediaImporter::class)->import($pack, $drive, 'root', ['tile_audio']);
        $this->assertSame(['updated' => 1, 'errors' => []], $result);
        $this->assertSame('new-audio.mp3', $tile->fresh()->file->name);
    }

    public function test_duplicate_tile_export_names_are_not_guessed(): void
    {
        $pack = LanguagePack::factory()->create();
        $file = new File();
        $file->name = 'shared.mp3';
        $file->type = 'audio';
        $file->file_path = "/storage/languagepacks/{$pack->id}/res/raw/shared.mp3";
        $file->save();
        Tile::factory()->count(2)->create(['languagepackid' => $pack->id, 'value' => 'a', 'file_id' => $file->id]);
        $drive = Mockery::mock(GoogleService::class);
        $drive->shouldReceive('listFiles')->with('root')->andReturn([
            new DriveFile(['id' => 'tiles', 'name' => 'audio_tiles_optional', 'mimeType' => 'application/vnd.google-apps.folder']),
        ]);
        $drive->shouldReceive('readExportWorksheet')->with(Mockery::type('array'), 'gametiles')->andReturn([['tiles'], ['a', '', '', '', 'C', 'shared']]);
        $drive->shouldReceive('listFiles')->with('tiles')->andReturn([new DriveFile(['id' => 'a', 'name' => 'shared.mp3'])]);
        $drive->shouldNotReceive('downloadFileContents');
        $result = app(MediaImporter::class)->import($pack, $drive, 'root', ['tile_audio']);
        $this->assertSame(0, $result['updated']);
        $this->assertCount(1, $result['errors']);
    }

    public function test_dispatch_accepts_multiple_media_types(): void
    {
        Queue::fake();
        $pack = LanguagePack::factory()->create();
        $response = $this->actingAs($pack->owner)
            ->withSession(['socialite_token' => 'token', 'socialite_refresh_token' => 'refresh', 'locale' => 'es'])
            ->postJson(route('languagepack.media-import.store', $pack), [
                'folderId' => 'folder', 'types' => ['word_image', 'tile_audio', 'syllable_audio'],
            ]);
        $response->assertOk()->assertJsonStructure(['jobId']);
        Queue::assertPushed(ImportMediaJob::class, fn ($job) => $job->packId === $pack->id
            && $job->types === ['word_image', 'tile_audio', 'syllable_audio'] && $job->locale === 'es');
    }

    public function test_import_page_preselects_the_requested_tab(): void
    {
        $pack = LanguagePack::factory()->create();
        $this->actingAs($pack->owner)->withSession([
            'socialite_token' => 'token', 'socialite_refresh_token' => 'refresh', 'drive_permissions_time' => now(),
        ])->get(route('languagepack.media-import.create', ['languagePack' => $pack, 'section' => 'tiles']))
            ->assertOk()->assertSee('value="tile_audio" checked', false)
            ->assertSee('value="syllable_audio"', false);
    }

    public function test_import_errors_use_the_active_language(): void
    {
        $previousLocale = app()->getLocale();
        try {
            app()->setLocale('fr');
            $pack = LanguagePack::factory()->create();
            $drive = Mockery::mock(GoogleService::class);
            $drive->shouldReceive('listFiles')->with('root')->andReturn([]);
            $result = app(MediaImporter::class)->import($pack, $drive, 'root', ['tile_audio']);
            $this->assertSame('Un seul dossier audio_tiles_optional était attendu ; 0 dossier(s) trouvé(s).', $result['errors'][0]);
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    public function test_unrelated_user_cannot_start_an_import(): void
    {
        $pack = LanguagePack::factory()->create();
        $this->actingAs(User::factory()->create())->post(route('languagepack.media-import.store', $pack), [
            'folderId' => 'folder', 'types' => ['audio'],
        ])->assertForbidden();
    }
}
