<?php

namespace Tests\Feature;

use App\Models\File;
use App\Models\LanguagePack;
use App\Models\Tile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TileTypeRemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_removing_an_additional_type_clears_its_stage_and_audio_only(): void
    {
        foreach ([2, 3] as $removed) {
            $pack = LanguagePack::factory()->create();
            $file2 = File::factory()->audio()->create();
            $file3 = File::factory()->audio()->create();
            $tile = Tile::factory()->create([
                'languagepackid' => $pack->id,
                'type2' => 'C', 'stage2' => 2, 'file2_id' => $file2->id,
                'type3' => 'V', 'stage3' => 3, 'file3_id' => $file3->id,
            ]);

            $this->actingAs($pack->owner)->patch("/languagepack/tiles/{$pack->id}", [
                'orderBy' => 'id',
                'items' => [[
                    'id' => $tile->id, 'languagepackid' => $pack->id,
                    'type' => $tile->type,
                    'type2' => 'C', 'stage2' => 2, 'file2_id' => $file2->id,
                    'type3' => 'V', 'stage3' => 3, 'file3_id' => $file3->id,
                    "remove_type{$removed}" => '1',
                ]],
            ])->assertSessionHasNoErrors();

            $tile->refresh();
            $this->assertNull($tile->{"type{$removed}"});
            $this->assertNull($tile->{"stage{$removed}"});
            $this->assertNull($tile->{"file{$removed}_id"});
            $other = $removed === 2 ? 3 : 2;
            $this->assertSame($other === 2 ? 'C' : 'V', $tile->{"type{$other}"});
            $this->assertEquals($other, $tile->{"stage{$other}"});
            $this->assertEquals($other === 2 ? $file2->id : $file3->id, $tile->{"file{$other}_id"});
            $this->assertDatabaseHas('files', ['id' => $removed === 2 ? $file2->id : $file3->id]);
        }
    }
}
