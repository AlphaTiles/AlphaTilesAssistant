<?php

namespace Tests\Feature;

use App\Enums\GameSettingEnum;
use App\Jobs\BuildAndroidApk;
use App\Models\GameSetting;
use App\Models\LanguagePack;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AndroidBuildControllerTest extends TestCase
{
    use DatabaseTransactions;

    /** @test */
    public function an_owner_can_queue_a_build_with_an_existing_short_app_id(): void
    {
        Queue::fake();
        Storage::fake('local');
        $pack = LanguagePack::factory()->create();
        GameSetting::create([
            'languagepackid' => $pack->id,
            'name' => GameSettingEnum::APP_ID->value,
            'value' => 'engEnglish',
        ]);

        $response = $this->actingAs($pack->owner)->post("/languagepack/export/{$pack->id}/apk");

        $response->assertRedirect("/languagepack/export/{$pack->id}");
        $response->assertSessionHas('android_build_'.$pack->id);
        $id = session('android_build_'.$pack->id);
        Storage::disk('local')->assertExists("android-builds/{$pack->id}/{$id}.json");
        Queue::assertPushedOn('android-builds', BuildAndroidApk::class, fn ($job) => $job->languagePackId === $pack->id && $job->buildId === $id);
    }

    /** @test */
    public function a_build_without_an_app_id_returns_a_visible_error(): void
    {
        Queue::fake();
        $pack = LanguagePack::factory()->create();

        $response = $this->actingAs($pack->owner)->from("/languagepack/export/{$pack->id}")
            ->post("/languagepack/export/{$pack->id}/apk");

        $response->assertRedirect("/languagepack/export/{$pack->id}");
        $response->assertSessionHasErrors('android_build');
        Queue::assertNothingPushed();
    }
}
