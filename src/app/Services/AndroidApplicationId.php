<?php

namespace App\Services;

use App\Models\LanguagePack;
use App\Services\Traits\ResolvesGoogleServicesFile;
use InvalidArgumentException;

class AndroidApplicationId
{
    use ResolvesGoogleServicesFile;

    protected LanguagePack $languagePack;

    public function forLanguagePack(LanguagePack $languagePack): string
    {
        $this->languagePack = $languagePack;
        $record = $this->getGoogleServicesFileRecord();
        $json = null;
        if ($record) {
            $path = $this->getGoogleServicesAbsolutePath();
            if (!$path || !is_file($path) || ($json = file_get_contents($path)) === false) {
                throw new InvalidArgumentException('The Google Services file could not be read. Please upload it again in Settings.');
            }
        }

        return $this->resolve($languagePack->app_id, $json);
    }

    public function resolve(?string $appId, ?string $googleServicesJson = null): string
    {
        if (!$appId || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*(?:\.[a-zA-Z][a-zA-Z0-9_]*)*$/D', $appId)) {
            throw new InvalidArgumentException('Enter a valid App ID in Settings before building an APK. Use letters, numbers, and underscores, starting with a letter.');
        }

        $isPackage = str_contains($appId, '.');
        if ($googleServicesJson === null) {
            return $isPackage ? $appId : 'org.alphatilesapps.alphatiles.blue.'.$appId;
        }

        $data = json_decode($googleServicesJson, true);
        if (!is_array($data) || !isset($data['client']) || !is_array($data['client'])) {
            throw new InvalidArgumentException('The Google Services file is invalid. Please upload it again in Settings.');
        }
        $matches = [];
        foreach ($data['client'] as $client) {
            $package = $client['client_info']['android_client_info']['package_name'] ?? null;
            if (is_string($package) && preg_match('/^[a-zA-Z][a-zA-Z0-9_]*(?:\.[a-zA-Z][a-zA-Z0-9_]*)+$/D', $package)
                && ($isPackage ? $package === $appId : str_ends_with($package, '.'.$appId))) {
                $matches[$package] = true;
            }
        }
        if (count($matches) !== 1) {
            throw new InvalidArgumentException('The App ID must match exactly one Android package in the Google Services file. Check the App ID or upload the matching file in Settings.');
        }

        return array_key_first($matches);
    }
}
