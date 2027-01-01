<?php

namespace Tests\Feature;

use App\Models\LanguagePack;
use App\Models\Syllable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyllableDistractorAutocompleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_autocomplete_sorts_and_wraps_all_syllables_and_saves_current_edits(): void
    {
        $pack = LanguagePack::factory()->create();
        $items = [];
        foreach (['bo', 'ba', 'bu', 'bi', 'be'] as $value) {
            $items[$value] = Syllable::factory()->create(['languagepackid' => $pack->id, 'value' => $value]);
        }
        $other = Syllable::factory()->create(['value' => 'other', 'or_1' => 'keep']);

        $this->actingAs($pack->owner)->patch("/languagepack/syllables/{$pack->id}?page=1", [
            'autocomplete_distractors' => '1',
            'items' => [['id' => $items['ba']->id, 'languagepackid' => $pack->id, 'color' => 3]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['be', 'bi', 'bo'], array_values($items['ba']->fresh()->only(['or_1', 'or_2', 'or_3'])));
        $this->assertSame(['ba', 'be', 'bi'], array_values($items['bu']->fresh()->only(['or_1', 'or_2', 'or_3'])));
        $this->assertEquals(3, $items['ba']->fresh()->color);
        $this->assertSame('keep', $other->fresh()->or_1);
    }

    public function test_existing_distractors_require_confirmation_before_any_edits_are_saved(): void
    {
        $pack = LanguagePack::factory()->create();
        $first = Syllable::factory()->create(['languagepackid' => $pack->id, 'value' => 'ba']);
        $second = Syllable::factory()->create(['languagepackid' => $pack->id, 'value' => 'be', 'or_1' => 'old']);
        foreach (['bi', 'bo'] as $value) {
            Syllable::factory()->create(['languagepackid' => $pack->id, 'value' => $value]);
        }
        $data = [
            'autocomplete_distractors' => '1',
            'items' => [['id' => $first->id, 'languagepackid' => $pack->id, 'color' => 3]],
        ];

        $this->actingAs($pack->owner)->patch("/languagepack/syllables/{$pack->id}", $data)
            ->assertSessionHasErrors('distractors');
        $this->assertNull($first->fresh()->color);
        $this->assertSame('old', $second->fresh()->or_1);

        $data['confirm_overwrite'] = '1';
        $this->actingAs($pack->owner)->patch("/languagepack/syllables/{$pack->id}", $data);
        $this->assertSame(['be', 'bi', 'bo'], array_values($first->fresh()->only(['or_1', 'or_2', 'or_3'])));
    }

    public function test_duplicate_syllable_rows_do_not_produce_duplicate_distractors(): void
    {
        $pack = LanguagePack::factory()->create();
        $items = collect(['ba', 'ba', 'be', 'bi', 'bo'])->map(fn ($value) =>
            Syllable::factory()->create(['languagepackid' => $pack->id, 'value' => $value]));

        $this->actingAs($pack->owner)->patch("/languagepack/syllables/{$pack->id}", [
            'autocomplete_distractors' => '1',
            'items' => [['id' => $items[0]->id, 'languagepackid' => $pack->id, 'color' => 3]],
        ])->assertSessionHasNoErrors();

        foreach ($items as $item) {
            $distractors = array_values($item->fresh()->only(['or_1', 'or_2', 'or_3']));
            $this->assertCount(3, array_unique($distractors));
            $this->assertNotContains($item->value, $distractors);
        }
    }

    public function test_autocomplete_requires_four_distinct_syllables_before_saving(): void
    {
        $pack = LanguagePack::factory()->create();
        $items = collect(['ba', 'ba', 'be', 'bi'])->map(fn ($value) =>
            Syllable::factory()->create(['languagepackid' => $pack->id, 'value' => $value]));

        $this->actingAs($pack->owner)->patch("/languagepack/syllables/{$pack->id}", [
            'autocomplete_distractors' => '1',
            'confirm_overwrite' => '1',
            'items' => [['id' => $items[0]->id, 'languagepackid' => $pack->id, 'color' => 3]],
        ])->assertSessionHasErrors('distractors');

        $this->assertNull($items[0]->fresh()->color);
        $this->assertNull($items[0]->fresh()->or_1);
    }
}
