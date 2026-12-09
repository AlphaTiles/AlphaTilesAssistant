<?php

namespace App\Http\Controllers;

use App\Models\File;
use App\Models\GameSetting;
use App\Models\LanguagePack;
use App\Models\User;
use App\Enums\GameSettingEnum;
use App\Enums\LangInfoEnum;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Repositories\GameSettingsRepository;
use App\Http\Requests\StoreGameSettingsRequest;
use App\Models\LanguageSetting;

class GameSettingsController extends Controller
{
    protected $gameSettingsRepository;
    
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(GameSettingsRepository $gameSettingsRepository)
    {
        $this->middleware('auth');

        $this->gameSettingsRepository = $gameSettingsRepository;
    }

    /**
     * Edit the game settings
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function edit(LanguagePack $languagePack)
    {       
        $create = !GameSetting::where('languagepackid', $languagePack->id)->exists();

        return view('languagepack.game_settings', [
            'languagePack' => $languagePack,
            'completedSteps' => ['lang_info', 'tiles', 'wordlist', 'keyboard', 'syllables', 'resources', 'game_settings'],
            'settings' => $this->gameSettingsRepository->getSettings($create, $languagePack),
            'hasAppId' => GameSetting::where('languagepackid', $languagePack->id)
                ->where('name', GameSettingEnum::APP_ID->value)
                ->whereNotNull('value')
                ->where('value', '<>', '')
                ->exists(),
            'tiles' => ''
        ]);
    }

    public function update(LanguagePack $languagePack, StoreGameSettingsRequest $request)
    {
        $this->saveSettings($languagePack, $request);

        session()->flash('success', 'Records updated successfully');    

        return redirect("languagepack/game_settings/{$languagePack->id}");    
    }    
    
    private function saveSettings(LanguagePack $languagePack, StoreGameSettingsRequest $request): void
    {
        if (empty($request->settings)) {
            return;
        }

        foreach ($request->settings as $key => $value) {
            if ($this->isNonAdminAppIdOverride($key)) {
                continue;
            }

            if ($this->isGoogleServicesFileRemoval($key)) {
                $this->removeGoogleServicesFile($languagePack);
                continue;
            }

            if ($this->isGoogleServicesFileUpload($key)) {
                $value = $this->handleGoogleServicesFileUpload($languagePack, $value);
            }

            if (isset($value)) {
                GameSetting::updateOrCreate(
                    [
                        'languagepackid' => $languagePack->id,
                        'name' => $key,
                    ],
                    [
                        'value' => $value,
                    ]
                );
            }
        }
    }

    /**
     * Prevent non-admin users from manually overriding APP_ID.
     */
    private function isNonAdminAppIdOverride(string $key): bool
    {
        $user = Auth::user();
        $isAdmin = $user instanceof User && $user->isAdmin();

        return $key === GameSettingEnum::APP_ID->value && !$isAdmin;
    }

    /**
     * Determine if this key indicates Google Services JSON removal.
     */
    private function isGoogleServicesFileRemoval(string $key): bool
    {
        return $key === 'google_services_json_remove';
    }

    /**
     * Determine if this key indicates a Google Services JSON upload.
     */
    private function isGoogleServicesFileUpload(string $key): bool
    {
        return $key === GameSettingEnum::GOOGLE_SERVICES_JSON->value;
    }

    /**
     * Handle deletion of the Google Services file and its database record.
     */
    private function removeGoogleServicesFile(LanguagePack $languagePack): void
    {
        $googleServicesSetting = GameSetting::where('languagepackid', $languagePack->id)
            ->where('name', GameSettingEnum::GOOGLE_SERVICES_JSON->value)
            ->first();

        if (!$googleServicesSetting) {
            return;
        }

        $file = File::find((int) $googleServicesSetting->value);
        if ($file) {
            $relativePath = ltrim(str_replace('/storage/', '', $file->file_path), '/');
            Storage::disk('public')->delete($relativePath);
            $file->delete();
        }

        $googleServicesSetting->delete();
    }

    /**
     * Handle upload and storage of a Google Services file.
     */
    private function handleGoogleServicesFileUpload(LanguagePack $languagePack, mixed $value): ?int
    {
        $uploadData = is_array($value)
            ? $value
            : [
                'languagepackid' => $languagePack->id,
                'file' => $value,
            ];

        $fileModel = $this->upload($uploadData, 'google_services.json');
        // process google-services.json to extract and store APP_ID if present
        if ($fileModel) {
            $this->extractAppIdFromGoogleServicesJson($fileModel, $languagePack);
        }

        return $fileModel?->id;
    }    

    public function upload(array $item, $fileName): ?File
    {
        $fileField = 'file';

        if(!isset($item[$fileField])) {
            Log::error("File field '{$fileField}' is missing in the upload data.");
            return null;
        }

        $fileModel = new File;

        try {
            $languagePackPath = "languagepacks/{$item['languagepackid']}/res/raw";
            $filePath = $item[$fileField]->storeAs($languagePackPath, $fileName, 'public');
            $fileModel->name = $item[$fileField]->getClientOriginalName();
            $fileModel->file_path = '/storage/' . $filePath;
            $fileModel->save();
        } catch (\Throwable $e) {
            Log::error('Failed to upload file: ' . $e->getMessage());
            return null;
        }

        return $fileModel;
    }

    /**
     * Parse google-services.json file and persist APP_ID game setting when found.
     */
    private function extractAppIdFromGoogleServicesJson(File $fileModel, LanguagePack $languagePack): void
    {
        $ethnologueCode = LanguageSetting::where('languagepackid', $languagePack->id)
            ->where('name', LangInfoEnum::ETHNOLOGUE_CODE->value)
            ->first()?->value;

        try {
            $relative = ltrim(str_replace('/storage/', '', $fileModel->file_path), '/');
            $fileContent = Storage::disk('public')->get($relative);
        } catch (\Throwable $e) {
            Log::error('Failed to read google-services.json: ' . $e->getMessage());
            return;
        }

        $jsonData = json_decode($fileContent, true);
        if (!is_array($jsonData) || !isset($jsonData['client']) || !is_array($jsonData['client'])) {
            Log::error('Invalid google-services.json structure: missing "client" array');
            return;
        }

        foreach ($jsonData['client'] as $client) {
            $packageName = $client['client_info']['android_client_info']['package_name'] ?? null;
            Log::error('Processing client with package name: ' . ($packageName ?? 'N/A'));
            if (empty($packageName)) {
                continue;
            }

            $parts = explode('.', $packageName);
            $appId = end($parts);
            Log::error('Extracted app ID: ' . $appId);
            if (empty($appId)) {
                continue;
            }

            // get first 3 letters of appId and apply any project-specific check
            $packageEthnologueCode = substr($appId, 0, 3);
            Log::error("Comparing ethnologue code from settings: {$ethnologueCode} with package-derived code: {$packageEthnologueCode}");
            if (strtolower($ethnologueCode) === strtolower($packageEthnologueCode)) {
                $appId = $this->resolveUniqueAppId($appId, $languagePack->id);
                Log::info("Extracted App ID: {$appId} from package name: {$packageName}");
                GameSetting::updateOrCreate(
                    [
                        'languagepackid' => $languagePack->id,
                        'name' => GameSettingEnum::APP_ID->value,
                    ],
                    [
                        'value' => $appId,
                    ]
                );
            }
        }
    }

    /**
     * Return a unique app_id by appending a numeric suffix (2, 3, …) whenever
     * the candidate already exists in existing_apps or in another language
     * pack's game_settings app_id entry.
     *
     * @param  string  $appId          The raw app_id extracted from the JSON.
     * @param  int     $languagePackId  The current language pack (excluded from game_settings check).
     */
    private function resolveUniqueAppId(string $appId, int $languagePackId): string
    {
        $candidate = $appId;
        $suffix    = 2;

        while ($this->appIdIsTaken($candidate, $languagePackId)) {
            $candidate = $appId . $suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Check whether an app_id is already in use.
     *
     * Checks:
     *  1. existing_apps table
     *  2. game_settings for any other language pack
     */
    private function appIdIsTaken(string $appId, int $languagePackId): bool
    {
        if (DB::table('existing_apps')->where('app_id', $appId)->exists()) {
            return true;
        }

        if (DB::table('game_settings')
            ->where('name', GameSettingEnum::APP_ID->value)
            ->where('value', $appId)
            ->where('languagepackid', '!=', $languagePackId)
            ->exists()
        ) {
            return true;
        }

        return false;
    }
}
