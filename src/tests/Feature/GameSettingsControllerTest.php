<?php

namespace Tests\Feature;

use App\Enums\GameSettingEnum;
use App\Models\GameSetting;
use App\Models\LanguagePack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    private LanguagePack $languagePack;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->languagePack = LanguagePack::factory()->create();
        $this->user = $this->languagePack->owner;

        $userRoleModel = config('roles.models.role');
        $userRole = $userRoleModel::firstOrCreate(
            ['slug' => 'user'],
            ['name' => 'User', 'description' => 'User Role', 'level' => 1]
        );
        $this->user->attachRole($userRole);
    }

    /** @test */
    public function non_admin_cannot_override_app_id(): void
    {
        GameSetting::create([
            'languagepackid' => $this->languagePack->id,
            'name' => GameSettingEnum::APP_ID->value,
            'value' => 'abcoriginal',
        ]);

        $response = $this->actingAs($this->user)
            ->post("/languagepack/game_settings/{$this->languagePack->id}", $this->buildPayload('zzzmanualoverride'));

        $response->assertStatus(302);
        $response->assertSessionHasErrors('settings.app_id');

        $this->assertDatabaseHas('game_settings', [
            'languagepackid' => $this->languagePack->id,
            'name' => GameSettingEnum::APP_ID->value,
            'value' => 'abcoriginal',
        ]);
    }

    /** @test */
    public function admin_can_override_app_id(): void
    {
        GameSetting::create([
            'languagepackid' => $this->languagePack->id,
            'name' => GameSettingEnum::APP_ID->value,
            'value' => 'abcoriginal',
        ]);

        $roleModel = config('roles.models.role');
        $adminRole = $roleModel::firstOrCreate(
            ['slug' => 'admin'],
            ['name' => 'Admin', 'description' => 'Admin Role', 'level' => 5]
        );
        $this->user->attachRole($adminRole);

        $response = $this->actingAs($this->user)
            ->post("/languagepack/game_settings/{$this->languagePack->id}", $this->buildPayload('manual-admin-id-override'));

        $response->assertStatus(302);
        $response->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('game_settings', [
            'languagepackid' => $this->languagePack->id,
            'name' => GameSettingEnum::APP_ID->value,
            'value' => 'manual-admin-id-override',
        ]);
    }

    public function test_new_settings_save_defaults_including_space_and_zero(): void
    {
        $payload = $this->buildPayload('');
        unset($payload['settings']['app_id']);

        $this->actingAs($this->user)
            ->post("/languagepack/game_settings/{$this->languagePack->id}", $payload)
            ->assertSessionDoesntHaveErrors();

        foreach ([
            GameSettingEnum::ADDITIONAL_ATTEMPTS->value => '0',
            GameSettingEnum::ITALY_DECK_SIZE->value => '54',
            GameSettingEnum::WORD_SEARCH_SELECTION_METHOD->value => '2',
            GameSettingEnum::COMBINING_TILE_BASE->value => ' ',
            GameSettingEnum::MINIMUM_SPLASH_MILLISECONDS->value => '0',
            GameSettingEnum::MEXICO_MEMORY_MILLISECONDS->value => '800',
            GameSettingEnum::FONT->value => 'andikanewbasic',
        ] as $name => $value) {
            $this->assertDatabaseHas('game_settings', [
                'languagepackid' => $this->languagePack->id,
                'name' => $name,
                'value' => $value,
            ]);
        }
    }

    public function test_new_settings_reject_invalid_values(): void
    {
        $payload = $this->buildPayload('');
        unset($payload['settings']['app_id']);
        $payload['settings']['italy_deck_size'] = '15';
        $payload['settings']['word_search_selection_method'] = '3';

        $this->actingAs($this->user)
            ->post("/languagepack/game_settings/{$this->languagePack->id}", $payload)
            ->assertSessionHasErrors(['settings.italy_deck_size', 'settings.word_search_selection_method']);
    }

    public function test_font_can_be_selected_and_invalid_fonts_are_rejected(): void
    {
        $payload = $this->buildPayload('');
        unset($payload['settings']['app_id']);
        $payload['settings']['font'] = 'scheherazade_new';

        $this->actingAs($this->user)->post("/languagepack/game_settings/{$this->languagePack->id}", $payload)
            ->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('game_settings', [
            'languagepackid' => $this->languagePack->id,
            'name' => 'font',
            'value' => 'scheherazade_new',
        ]);

        $payload['settings']['font'] = '../invalid';
        $this->actingAs($this->user)->post("/languagepack/game_settings/{$this->languagePack->id}", $payload)
            ->assertSessionHasErrors('settings.font');
    }

    private function buildPayload(string $appId): array
    {
        $settings = [];

        foreach (GameSettingEnum::cases() as $setting) {
            if ($setting === GameSettingEnum::GOOGLE_SERVICES_JSON) {
                continue;
            }

            if ($setting === GameSettingEnum::APP_ID) {
                $settings[$setting->value] = $appId;
                continue;
            }

            $defaultValue = $setting->defaultValue();
            if (is_bool($defaultValue)) {
                $defaultValue = $defaultValue ? '1' : '0';
            }

            $settings[$setting->value] = (string) $defaultValue;
        }

        return [
            'id' => (string) $this->languagePack->id,
            'settings' => $settings,
        ];
    }
}
