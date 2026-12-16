<?php

namespace App\Http\Controllers;

use App\Jobs\BuildAndroidApk;
use App\Models\LanguagePack;
use App\Services\AndroidApplicationId;
use InvalidArgumentException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AndroidBuildController extends Controller
{
    public function store(LanguagePack $languagePack)
    {
        try {
            app(AndroidApplicationId::class)->forLanguagePack($languagePack);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['android_build' => __($exception->getMessage())]);
        }
        $id = (string) Str::uuid();
        Storage::disk('local')->put("android-builds/{$languagePack->id}/{$id}.json", json_encode(['status' => 'queued']));
        BuildAndroidApk::dispatch($languagePack->id, $id)->onConnection('android_build')->onQueue('android-builds');
        session()->put('android_build_'.$languagePack->id, $id);
        return redirect('/languagepack/export/'.$languagePack->id);
    }

    public function status(LanguagePack $languagePack, string $buildId)
    {
        abort_unless(Str::isUuid($buildId), 404);
        $path = "android-builds/{$languagePack->id}/{$buildId}.json";
        abort_unless(Storage::disk('local')->exists($path), 404);
        return response()->json(json_decode(Storage::disk('local')->get($path), true));
    }

    public function download(LanguagePack $languagePack, string $buildId)
    {
        abort_unless(Str::isUuid($buildId), 404);
        $disk = Storage::disk('local');
        $status = "android-builds/{$languagePack->id}/{$buildId}.json";
        $apk = "android-builds/{$languagePack->id}/{$buildId}.apk";
        abort_unless($disk->exists($status) && (json_decode($disk->get($status), true)['status'] ?? null) === 'complete' && $disk->exists($apk), 404);
        return $disk->download($apk, 'alphatiles-'.$languagePack->id.'.apk');
    }
}
