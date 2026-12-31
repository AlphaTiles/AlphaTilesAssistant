<?php

namespace App\Jobs;

use App\Models\LanguagePack;
use App\Services\GoogleService;
use App\Services\MediaImporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ImportMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 3600;
    public $tries = 1;
    public ?string $locale = null;

    public function __construct(public int $packId, public string $folderId, public array $types, public string $token, public string $refreshToken, public string $jobId, ?string $locale = null)
    {
        $this->locale = $locale;
    }

    public function handle(MediaImporter $importer): void
    {
        $previousLocale = app()->getLocale();
        if ($this->locale !== null) {
            app()->setLocale($this->locale);
        }
        try {
            $pack = LanguagePack::findOrFail($this->packId);
            $result = $importer->import($pack, new GoogleService($pack, $this->token, 'import', $this->refreshToken), $this->folderId, $this->types);
            Cache::put($this->statusKey(), ['status' => 'complete'] + $result, now()->addDay());
        } catch (Throwable $e) {
            report($e);
            Cache::put($this->statusKey(), ['status' => 'failed'], now()->addDay());
        } finally {
            app()->setLocale($previousLocale);
            Cache::forget('word-media-import-lock:' . $this->packId);
        }
    }

    public function failed(Throwable $exception): void
    {
        Cache::put($this->statusKey(), ['status' => 'failed'], now()->addDay());
        Cache::forget('word-media-import-lock:' . $this->packId);
    }

    private function statusKey(): string
    {
        return 'word-media-import:' . $this->packId . ':' . $this->jobId;
    }
}
