<?php

namespace App\Jobs;

use App\Enums\LangInfoEnum;
use App\Models\LanguagePack;
use App\Services\GenerateZipExportService;
use App\Services\AndroidApplicationId;
use App\Services\AndroidGamesFormat;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use ZipArchive;
use Throwable;

class BuildAndroidApk implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;
    public $timeout = 1860;

    public function __construct(public int $languagePackId, public string $buildId) {}

    private function status(string $status): void
    {
        Storage::disk('local')->put("android-builds/{$this->languagePackId}/{$this->buildId}.json", json_encode(['status' => $status]));
    }

    public function handle(): void
    {
        $work = storage_path("app/android-build-work/{$this->buildId}");
        $this->status('building');
        try {
            $pack = LanguagePack::findOrFail($this->languagePackId);
            $appId = $pack->app_id;
            $applicationId = app(AndroidApplicationId::class)->forLanguagePack($pack);
            $source = config('android_build.source');
            if (!is_file($source.'/app/build.gradle')) {
                throw new \RuntimeException('Android build source is unavailable.');
            }
            File::ensureDirectoryExists($work);
            if (!File::copyDirectory($source, $work.'/project')) {
                throw new \RuntimeException('Could not copy Android build source.');
            }
            @unlink($work.'/project/local.properties');
            $zipDir = $work.'/export';
            File::ensureDirectoryExists($zipDir);
            $zipPath = (new GenerateZipExportService($pack, $zipDir))->handle();
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true || !$zip->extractTo($work.'/assets')) {
                throw new \RuntimeException('Could not extract language pack.');
            }
            $zip->close();
            if (!rename($work.'/assets/'.$appId, $work.'/project/app/src/pack')) {
                throw new \RuntimeException('Could not prepare language pack.');
            }
            $gamesPath = $work.'/project/app/src/pack/res/raw/aa_games.txt';
            $games = file_get_contents($gamesPath);
            if ($games === false || file_put_contents($gamesPath, app(AndroidGamesFormat::class)->convert($games)) === false) {
                throw new \RuntimeException('Could not prepare game data for Android.');
            }
            $name = $pack->langInfo()->where('name', LangInfoEnum::GAME_NAME->value)->value('value') ?: $pack->name;
            $process = new Process(
                ['bash', './gradlew', '--no-daemon', '--max-workers=4', ':app:assemblePackDebug'],
                $work.'/project',
                ['ALPHATILES_APP_ID' => $applicationId, 'ALPHATILES_APP_NAME' => $name],
                null,
                config('android_build.timeout')
            );
            $process->mustRun();
            $files = glob($work.'/project/app/build/outputs/apk/pack/debug/*.apk');
            if (count($files) !== 1) {
                throw new \RuntimeException('Android build did not produce an APK.');
            }
            $target = storage_path("app/android-builds/{$this->languagePackId}/{$this->buildId}.apk");
            File::ensureDirectoryExists(dirname($target));
            if (!copy($files[0], $target)) {
                throw new \RuntimeException('Could not save APK.');
            }
            $this->status('complete');
        } finally {
            File::deleteDirectory($work);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Android APK build failed', ['build_id' => $this->buildId, 'exception' => $exception]);
        $this->status('failed');
    }
}
