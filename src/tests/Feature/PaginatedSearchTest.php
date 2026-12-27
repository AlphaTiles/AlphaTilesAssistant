<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\LanguagePack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaginatedSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_controls_are_hidden_without_games_but_remain_available_when_search_has_no_matches(): void
    {
        $pack = LanguagePack::factory()->create();
        $this->actingAs($pack->owner)->get("/languagepack/games/{$pack->id}")
            ->assertOk()->assertDontSee('id="paginated-search-form"', false)
            ->assertDontSee('id="games-filter-form"', false);

        Game::factory()->create(['languagepackid' => $pack->id, 'friendly_name' => 'Apple', 'include' => false]);
        $this->get("/languagepack/games/{$pack->id}?search=missing")
            ->assertOk()->assertSee('id="paginated-search-form"', false)
            ->assertSee('id="games-filter-form"', false)
            ->assertSee('No matching results found.');
    }

    public function test_search_filters_before_pagination_and_preserves_the_query(): void
    {
        config(['pagination.default' => 1]);
        $pack = LanguagePack::factory()->create();
        Game::factory()->create(['languagepackid' => $pack->id, 'friendly_name' => 'a_apple', 'order' => 1]);
        $match = Game::factory()->create(['languagepackid' => $pack->id, 'friendly_name' => 'b_apple', 'order' => 2]);
        Game::factory()->create(['languagepackid' => $pack->id, 'friendly_name' => 'cXapple', 'order' => 3]);
        $otherPack = LanguagePack::factory()->create();
        Game::factory()->create(['languagepackid' => $otherPack->id, 'friendly_name' => 'other_apple']);

        $response = $this->actingAs($pack->owner)->get("/languagepack/games/{$pack->id}?search=_apple&page=2");
        $response->assertOk()->assertViewHas('items', function ($items) use ($match) {
            return $items->total() === 2 && $items->first()->id === $match->id
                && str_contains($items->url(1), 'search=_apple');
        });
        $response->assertSee('b_apple')->assertDontSee('cXapple');
    }

    public function test_search_combines_with_game_filters(): void
    {
        $pack = LanguagePack::factory()->create();
        $match = Game::factory()->create(['languagepackid' => $pack->id, 'friendly_name' => 'Find Apples', 'include' => true]);
        Game::factory()->create(['languagepackid' => $pack->id, 'friendly_name' => 'Find Apples', 'include' => false]);
        Game::factory()->create(['languagepackid' => $pack->id, 'friendly_name' => 'Find Pears', 'include' => true]);

        $this->actingAs($pack->owner)->get("/languagepack/games/{$pack->id}?search=Apples&required_assets_filter=my_games")
            ->assertOk()->assertViewHas('items', fn ($items) => $items->total() === 1 && $items->first()->id === $match->id);
    }

    public function test_saving_games_keeps_the_search_in_the_redirect(): void
    {
        $pack = LanguagePack::factory()->create();
        $match = Game::factory()->create(['languagepackid' => $pack->id, 'friendly_name' => 'needle']);

        $this->actingAs($pack->owner)->patch("/languagepack/games/{$pack->id}?search=needle", [
            'items' => [['id' => $match->id, 'languagepackid' => $pack->id, 'include' => '1']],
        ])->assertRedirect("/languagepack/games/{$pack->id}?search=needle");
    }
}
