<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Game;
use App\Models\User;
use App\Models\LanguagePack;
use App\Enums\RequiredAssetsEnum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class GamesControllerTest extends TestCase
{
    use RefreshDatabase;

    private LanguagePack $languagePack;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->languagePack = LanguagePack::factory()->create();
        $this->user         = $this->languagePack->owner;
    }

    private function url(array $query = []): string
    {
        $base = "/languagepack/games/{$this->languagePack->id}";
        return $query ? $base . '?' . http_build_query($query) : $base;
    }

    private function ids($items): \Illuminate\Support\Collection
    {
        return $items->getCollection()->pluck('id');
    }

    /** @test */
    public function default_filter_shows_only_included_games(): void
    {
        $includedGame = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'include' => true,
            'basic' => false,
            'order' => 1,
        ]);
        $excludedGame = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'include' => false,
            'basic' => true,
            'order' => 2,
        ]);

        $response = $this->actingAs($this->user)->get($this->url());

        $response->assertOk();
        $response->assertViewHas('requiredAssetsFilter', 'my_games');
        $response->assertViewHas('items', function ($items) use ($includedGame, $excludedGame) {
            $ids = $this->ids($items);
            return $ids->contains($includedGame->id) && !$ids->contains($excludedGame->id);
        });
    }

    /** @test */
    public function my_games_filter_shows_only_selected_games_and_unsets_show_excluded(): void
    {
        $includedGame = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'include' => true,
            'order' => 1,
        ]);
        $excludedGame = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'include' => false,
            'order' => 2,
        ]);

        $response = $this->actingAs($this->user)->get($this->url([
            'show_excluded' => 0,
            'required_assets_filter' => 'my_games',
        ]));

        $response->assertOk();
        $response->assertViewHas('showExcludedGames', false);
        $response->assertViewHas('requiredAssetsFilter', 'my_games');
        $response->assertViewHas('items', function ($items) use ($includedGame, $excludedGame) {
            $ids = $this->ids($items);
            return $ids->contains($includedGame->id) && !$ids->contains($excludedGame->id);
        });
    }

    /** @test */
    public function show_excluded_shows_all_games(): void
    {
        $basic    = Game::factory()->create(['languagepackid' => $this->languagePack->id, 'basic' => true,  'order' => 1]);
        $nonBasic = Game::factory()->create(['languagepackid' => $this->languagePack->id, 'basic' => false, 'order' => 2]);

        $response = $this->actingAs($this->user)->get($this->url(['show_excluded' => 1]));

        $response->assertOk();
        $response->assertViewHas('items', function ($items) use ($basic, $nonBasic) {
            $ids = $this->ids($items);
            return $ids->contains($basic->id) && $ids->contains($nonBasic->id);
        });
    }

    /** @test */
    public function required_assets_filter_ta_shows_only_ta_games(): void
    {
        $taGame = Game::factory()->create([
            'languagepackid'  => $this->languagePack->id,
            'basic'           => true,
            'required_assets' => RequiredAssetsEnum::TA->value,
            'order'           => 1,
        ]);
        $otherGame = Game::factory()->create([
            'languagepackid'  => $this->languagePack->id,
            'basic'           => true,
            'required_assets' => RequiredAssetsEnum::SB_T->value,
            'order'           => 2,
        ]);

        $response = $this->actingAs($this->user)->get($this->url([
            'show_excluded'          => 1,
            'required_assets_filter' => RequiredAssetsEnum::TA->value,
        ]));

        $response->assertOk();
        $response->assertViewHas('items', function ($items) use ($taGame, $otherGame) {
            $ids = $this->ids($items);
            return $ids->contains($taGame->id) && !$ids->contains($otherGame->id);
        });
    }

    /** @test */
    public function required_assets_filter_sbt_shows_only_sbt_games(): void
    {
        $sbtGame = Game::factory()->create([
            'languagepackid'  => $this->languagePack->id,
            'basic'           => true,
            'required_assets' => RequiredAssetsEnum::SB_T->value,
            'order'           => 1,
        ]);
        $sbtSaGame = Game::factory()->create([
            'languagepackid'  => $this->languagePack->id,
            'basic'           => true,
            'required_assets' => RequiredAssetsEnum::SB_T_SA->value,
            'order'           => 2,
        ]);

        $response = $this->actingAs($this->user)->get($this->url([
            'show_excluded'          => 1,
            'required_assets_filter' => RequiredAssetsEnum::SB_T->value,
        ]));

        $response->assertOk();
        $response->assertViewHas('items', function ($items) use ($sbtGame, $sbtSaGame) {
            $ids = $this->ids($items);
            return $ids->contains($sbtGame->id) && !$ids->contains($sbtSaGame->id);
        });
    }

    /** @test */
    public function required_assets_filter_sbt_sa_shows_only_sbt_sa_games(): void
    {
        $sbtSaGame = Game::factory()->create([
            'languagepackid'  => $this->languagePack->id,
            'basic'           => true,
            'required_assets' => RequiredAssetsEnum::SB_T_SA->value,
            'order'           => 1,
        ]);
        $taGame = Game::factory()->create([
            'languagepackid'  => $this->languagePack->id,
            'basic'           => true,
            'required_assets' => RequiredAssetsEnum::TA->value,
            'order'           => 2,
        ]);

        $response = $this->actingAs($this->user)->get($this->url([
            'show_excluded'          => 1,
            'required_assets_filter' => RequiredAssetsEnum::SB_T_SA->value,
        ]));

        $response->assertOk();
        $response->assertViewHas('items', function ($items) use ($sbtSaGame, $taGame) {
            $ids = $this->ids($items);
            return $ids->contains($sbtSaGame->id) && !$ids->contains($taGame->id);
        });
    }

    /** @test */
    public function abs_filter_shows_only_abs_games(): void
    {
        $absGame = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'basic'          => false,
            'abs'            => true,
            'order'          => 1,
        ]);
        $normalGame = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'basic'          => true,
            'abs'            => false,
            'order'          => 2,
        ]);

        $response = $this->actingAs($this->user)->get($this->url([
            'show_excluded'          => 1,
            'required_assets_filter' => 'abs',
        ]));

        $response->assertOk();
        $response->assertViewHas('items', function ($items) use ($absGame, $normalGame) {
            $ids = $this->ids($items);
            return $ids->contains($absGame->id) && !$ids->contains($normalGame->id);
        });
    }

    /** @test */
    public function all_filter_excludes_abs_games(): void
    {
        $absGame = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'abs'            => true,
            'order'          => 1,
        ]);
        $normalGame = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'abs'            => false,
            'order'          => 2,
        ]);

        $response = $this->actingAs($this->user)->get($this->url([
            'show_excluded'          => 1,
            'required_assets_filter' => 'all',
        ]));

        $response->assertOk();
        $response->assertViewHas('items', function ($items) use ($absGame, $normalGame) {
            $ids = $this->ids($items);
            return !$ids->contains($absGame->id) && $ids->contains($normalGame->id);
        });
    }

    /** @test */
    public function required_assets_filter_applies_without_show_excluded(): void
    {
        $taIncluded = Game::factory()->create([
            'languagepackid'  => $this->languagePack->id,
            'include'         => true,
            'required_assets' => RequiredAssetsEnum::TA->value,
            'order'           => 1,
        ]);
        $otherIncluded = Game::factory()->create([
            'languagepackid'  => $this->languagePack->id,
            'include'         => true,
            'required_assets' => null,
            'order'           => 2,
        ]);
        $taExcluded = Game::factory()->create([
            'languagepackid'  => $this->languagePack->id,
            'include'         => false,
            'required_assets' => RequiredAssetsEnum::TA->value,
            'order'           => 3,
        ]);

        // TA filter without show_excluded should show only included TA games
        $response = $this->actingAs($this->user)->get($this->url([
            'required_assets_filter' => RequiredAssetsEnum::TA->value,
        ]));

        $response->assertOk();
        $response->assertViewHas('requiredAssetsFilter', RequiredAssetsEnum::TA->value);
        $response->assertViewHas('items', function ($items) use ($taIncluded, $otherIncluded, $taExcluded) {
            $ids = $this->ids($items);
            return $ids->contains($taIncluded->id)
                && !$ids->contains($otherIncluded->id)
                && !$ids->contains($taExcluded->id);
        });
    }

    /** @test */
    public function games_from_other_language_packs_are_not_shown(): void
    {
        $ownGame  = Game::factory()->create(['languagepackid' => $this->languagePack->id, 'basic' => true, 'order' => 1]);
        $otherLp  = LanguagePack::factory()->create();
        $otherGame = Game::factory()->create(['languagepackid' => $otherLp->id, 'basic' => true, 'order' => 1]);

        $response = $this->actingAs($this->user)->get($this->url(['show_excluded' => 1]));

        $response->assertOk();
        $response->assertViewHas('items', function ($items) use ($ownGame, $otherGame) {
            $ids = $this->ids($items);
            return $ids->contains($ownGame->id) && !$ids->contains($otherGame->id);
        });
    }

    /** @test */
    public function update_resequences_doors_for_included_games_only(): void
    {
        $g1 = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'order' => 10,
            'include' => false,
            'door' => null,
            'color' => 1,
        ]);
        $g2 = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'order' => 20,
            'include' => true,
            'door' => 99,
            'color' => 1,
        ]);
        $g3 = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'order' => 30,
            'include' => false,
            'door' => null,
            'color' => 1,
        ]);
        $g4 = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'order' => 40,
            'include' => true,
            'door' => 88,
            'color' => 1,
        ]);

        $response = $this->actingAs($this->user)
            ->patch("/languagepack/games/{$this->languagePack->id}", [
                'items' => [
                    [
                        'id' => $g1->id,
                        'languagepackid' => $this->languagePack->id,
                        'color' => 1,
                        'stages_included' => null,
                        'include' => '1',
                    ],
                    [
                        'id' => $g2->id,
                        'languagepackid' => $this->languagePack->id,
                        'color' => 1,
                        'stages_included' => null,
                    ],
                    [
                        'id' => $g3->id,
                        'languagepackid' => $this->languagePack->id,
                        'color' => 1,
                        'stages_included' => null,
                        'include' => '1',
                    ],
                    [
                        'id' => $g4->id,
                        'languagepackid' => $this->languagePack->id,
                        'color' => 1,
                        'stages_included' => null,
                        'include' => '1',
                    ],
                ],
            ]);

        $response->assertRedirect();

        $g1->refresh();
        $g2->refresh();
        $g3->refresh();
        $g4->refresh();

        $this->assertTrue($g1->include);
        $this->assertFalse($g2->include);
        $this->assertTrue($g3->include);
        $this->assertTrue($g4->include);

        $this->assertSame(1, $g1->door);
        $this->assertNull($g2->door);
        $this->assertSame(2, $g3->door);
        $this->assertSame(3, $g4->door);
    }

    /** @test */
    public function update_saves_look_back_window_req_accuracy_and_min_attempts(): void
    {
        $game = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'order' => 1,
            'include' => true,
            'color' => 1,
            'look_back_window' => 10,
            'req_accuracy' => 0.9,
            'min_attempts' => 10,
        ]);

        $response = $this->actingAs($this->user)
            ->patch("/languagepack/games/{$this->languagePack->id}", [
                'items' => [
                    [
                        'id' => $game->id,
                        'languagepackid' => $this->languagePack->id,
                        'color' => 1,
                        'include' => '1',
                        'look_back_window' => 15,
                        'req_accuracy' => 0.85,
                        'min_attempts' => 20,
                    ],
                ],
            ]);

        $response->assertRedirect();
        $game->refresh();

        $this->assertEquals(15, $game->look_back_window);
        $this->assertEquals(0.85, $game->req_accuracy);
        $this->assertEquals(20, $game->min_attempts);
    }

    /** @test */
    public function update_saves_uploaded_game_audio_instruction(): void
    {
        Storage::fake('public');

        $game = Game::factory()->create([
            'languagepackid' => $this->languagePack->id,
            'order' => 1,
            'include' => true,
            'color' => 1,
        ]);
        $fileName = 'game_' . str_pad($game->id, 3, '0', STR_PAD_LEFT) . '.mp3';
        $filePath = "languagepacks/{$this->languagePack->id}/res/raw/{$fileName}";

        $response = $this->actingAs($this->user)
            ->patch("/languagepack/games/{$this->languagePack->id}", [
                'items' => [
                    [
                        'id' => $game->id,
                        'languagepackid' => $this->languagePack->id,
                        'color' => 1,
                        'include' => '1',
                        'file' => UploadedFile::fake()->create('instructions.mp3', 100, 'audio/mpeg'),
                    ],
                ],
            ]);

        $response->assertRedirect();
        $game->refresh();

        $this->assertNotNull($game->file_id);
        $this->assertDatabaseHas('files', [
            'id' => $game->file_id,
            'name' => 'instructions.mp3',
            'file_path' => "/storage/{$filePath}",
        ]);
        Storage::disk('public')->assertExists($filePath);
    }

    /** @test */
    public function oversized_instruction_audio_is_rejected_without_replacing_existing_audio(): void
    {
        Storage::fake('public');
        $game = Game::factory()->create(['languagepackid' => $this->languagePack->id, 'include' => true]);
        $path = 'languagepacks/' . $this->languagePack->id . '/res/raw/game_' . str_pad($game->id, 3, '0', STR_PAD_LEFT) . '.mp3';
        Storage::disk('public')->put($path, 'existing audio');
        $upload = UploadedFile::fake()->create('instructions.mp3', 0, 'audio/mpeg');
        $upload->sizeToReport = 300001;

        $response = $this->actingAs($this->user)->patch($this->url(), [
            'items' => [[
                'id' => $game->id,
                'languagepackid' => $this->languagePack->id,
                'color' => 1,
                'include' => '1',
                'file' => $upload,
            ]],
        ]);

        $response->assertSessionHasErrors('items.0.file');
        $this->assertSame('existing audio', Storage::disk('public')->get($path));
    }
}
