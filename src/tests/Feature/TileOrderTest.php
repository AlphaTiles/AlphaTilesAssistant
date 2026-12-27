<?php

namespace Tests\Feature;

use App\Models\LanguagePack;
use App\Models\LanguagepackConfig;
use App\Models\Tile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TileOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_reorder_page_saves_app_order_independently_of_the_display_sort(): void
    {
        config(['pagination.default' => 2]);
        $pack = LanguagePack::factory()->create();
        $tiles = collect(['z', 'a', 'm'])->map(fn ($value) => Tile::factory()->create([
            'languagepackid' => $pack->id,
            'value' => $value,
        ]));

        $this->assertSame($tiles->pluck('id')->all(), Tile::where('languagepackid', $pack->id)->appOrder()->pluck('id')->all());

        $expected = [$tiles[0]->id, $tiles[2]->id, $tiles[1]->id];
        $this->actingAs($pack->owner)->get("/languagepack/tiles/{$pack->id}/reorder")
            ->assertOk()->assertViewHas('tiles', fn ($items) => $items->count() === 3);
        $this->actingAs($pack->owner)->post("/languagepack/tiles/{$pack->id}/reorder", [
            'original_order' => json_encode($tiles->pluck('id')->map(fn ($id) => (string) $id)->all()),
            'order' => json_encode(array_map('strval', $expected)),
        ])->assertRedirect("/languagepack/tiles/{$pack->id}/reorder");

        $this->assertSame($expected, Tile::where('languagepackid', $pack->id)->appOrder()->pluck('id')->all());

        LanguagepackConfig::updateOrCreate(
            ['languagepackid' => $pack->id, 'name' => 'tile_orderby'],
            ['value' => 'value']
        );
        $this->assertSame(['a', 'm', 'z'], Tile::where('languagepackid', $pack->id)->tileViewOrder($pack)->pluck('value')->all());
        $this->assertSame($expected, Tile::where('languagepackid', $pack->id)->appOrder()->pluck('id')->all());

        $added = Tile::factory()->create(['languagepackid' => $pack->id, 'value' => 'b']);
        $this->assertSame([...$expected, $added->id], Tile::where('languagepackid', $pack->id)->appOrder()->pluck('id')->all());
    }

    public function test_reorder_rejects_stale_or_invalid_tile_lists(): void
    {
        $pack = LanguagePack::factory()->create();
        $tiles = Tile::factory()->count(2)->create(['languagepackid' => $pack->id]);
        $original = $tiles->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->actingAs($pack->owner);

        $this->post("/languagepack/tiles/{$pack->id}/reorder", [
            'original_order' => json_encode($original),
            'order' => json_encode([$original[0], $original[0]]),
        ])->assertSessionHasErrors('order');

        Tile::factory()->create(['languagepackid' => $pack->id]);
        $this->post("/languagepack/tiles/{$pack->id}/reorder", [
            'original_order' => json_encode($original),
            'order' => json_encode(array_reverse($original)),
        ])->assertSessionHasErrors('order');

        $this->assertSame($original, Tile::where('languagepackid', $pack->id)->appOrder()->limit(2)->pluck('id')->map(fn ($id) => (string) $id)->all());
    }
}
