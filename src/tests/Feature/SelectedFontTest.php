<?php

namespace Tests\Feature;

use App\Models\GameSetting;
use App\Models\LanguagePack;
use App\Services\SelectedFont;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class SelectedFontTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_and_selected_fonts_produce_flat_android_resources(): void
    {
        $original = app()->resourcePath();
        $root = sys_get_temp_dir() . '/font-test-' . uniqid();
        app()->useResourcePath($root);
        try {
            foreach (['andikanewbasic', 'notonastaliqurdu'] as $family) {
                File::ensureDirectoryExists("{$root}/font/{$family}");
                file_put_contents("{$root}/font/{$family}/{$family}.xml", "<font android:font=\"@font/{$family}_r\" />");
                file_put_contents("{$root}/font/{$family}/{$family}_r.ttf", 'font data');
            }

            $pack = LanguagePack::factory()->create();
            $default = app(SelectedFont::class)->files($pack);
            $this->assertSame(['andikanewbasic.xml', 'charissil.xml', 'andikanewbasic_r.ttf'], array_keys($default));
            $this->assertSame($default['andikanewbasic.xml'], $default['charissil.xml']);

            GameSetting::create(['languagepackid' => $pack->id, 'name' => 'font', 'value' => 'notonastaliqurdu_bold']);
            $selected = app(SelectedFont::class)->files($pack);
            $this->assertSame(['notonastaliqurdu.xml', 'charissil.xml', 'notonastaliqurdu_r.ttf'], array_keys($selected));
        } finally {
            app()->useResourcePath($original);
            File::deleteDirectory($root);
        }
    }    
}
