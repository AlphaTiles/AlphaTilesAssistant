<?php

namespace App\Services;

use App\Enums\GameSettingEnum;
use App\Models\LanguagePack;
use RuntimeException;

class SelectedFont
{
    public function __construct(private ?string $fontDirectory = null)
    {
    }

    /** @return array<string, string> Export filename => local path */
    public function files(LanguagePack $pack): array
    {
        $font = $pack->gameSettings()->where('name', GameSettingEnum::FONT->value)->value('value')
            ?: GameSettingEnum::FONT->defaultValue();

        if (!array_key_exists($font, GameSettingEnum::FONT->options())) {
            throw new RuntimeException("Unknown font: {$font}");
        }

        $family = $font === 'notonastaliqurdu_bold' ? 'notonastaliqurdu' : $font;
        $directory = ($this->fontDirectory ?? resource_path('font')) . "/{$family}";
        $xml = "{$directory}/{$family}.xml";
        if (!is_file($xml)) {
            throw new RuntimeException("Font files for {$font} are unavailable in {$directory}.");
        }

        $contents = file_get_contents($xml);
        preg_match_all('/@font\/([a-z0-9_]+)/', $contents, $references);
        if (empty($references[1])) {
            throw new RuntimeException("Font definition for {$font} has no font files.");
        }

        $files = ["{$family}.xml" => $xml, 'charissil.xml' => $xml];
        foreach (array_unique($references[1]) as $reference) {
            $path = "{$directory}/{$reference}.ttf";
            if (!is_file($path)) {
                throw new RuntimeException("Font file {$path} is unavailable.");
            }
            $files["{$reference}.ttf"] = $path;
        }

        return $files;
    }
}
