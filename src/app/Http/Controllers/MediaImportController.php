<?php

namespace App\Http\Controllers;

use App\Jobs\ImportMediaJob;
use App\Models\LanguagePack;
use App\Services\MediaImporter;
use Illuminate\Validation\Rule;
use Carbon\Carbon;
use Google\Service\Drive;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class MediaImportController extends Controller
{
    public function create(Request $request, LanguagePack $languagePack)
    {
        $section = in_array($request->query('section'), ['tiles', 'syllables', 'wordlist'], true) ? $request->query('section') : 'wordlist';
        if (!Session::get('socialite_token') || !Session::get('socialite_refresh_token') ||
            !Session::get('drive_permissions_time') || Session::get('drive_permissions_time') < Carbon::now()->subHour()) {
            $url = route('languagepack.media-import.create', ['languagePack' => $languagePack, 'section' => $section]);
            Session::put('drive_export_auth_pending', true);
            Session::put('drive_export_return_url', $url);
            return Socialite::driver('google')->scopes([Drive::DRIVE, Drive::DRIVE_FILE])
                ->with(['access_type' => 'offline', 'prompt' => 'consent select_account'])->redirect();
        }
        return view('languagepack.import-media', compact('languagePack', 'section'));
    }

    public function store(Request $request, LanguagePack $languagePack)
    {
        $data = $request->validate([
            'folderId' => ['required', 'string', 'max:255'],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['required', Rule::in(array_merge(MediaImporter::TYPES, ['audio', 'image'])), 'distinct'],
        ]);
        $types = array_values(array_unique(array_map(fn ($type) => ['audio' => 'word_audio', 'image' => 'word_image'][$type] ?? $type, $data['types'])));
        $token = Session::get('socialite_token');
        $refreshToken = Session::get('socialite_refresh_token');
        if (!$token || !$refreshToken) {
            return response()->json(['message' => __('Reconnect Google Drive to continue.')], 401);
        }
        $lock = 'word-media-import-lock:' . $languagePack->id;
        if (!Cache::add($lock, true, now()->addHours(2))) {
            return response()->json(['message' => __('A media import is already in progress for this language pack.')], 409);
        }
        $id = (string) Str::uuid();
        $key = 'word-media-import:' . $languagePack->id . ':' . $id;
        Cache::put($key, ['status' => 'running'], now()->addDay());
        try {
            ImportMediaJob::dispatch($languagePack->id, $data['folderId'], $types, $token, $refreshToken, $id, app()->getLocale());
        } catch (Throwable $e) {
            Cache::forget($lock);
            Cache::forget($key);
            throw $e;
        }
        return response()->json(['jobId' => $id]);
    }

    public function status(LanguagePack $languagePack, string $jobId)
    {
        abort_unless(Str::isUuid($jobId), 404);
        $status = Cache::get('word-media-import:' . $languagePack->id . ':' . $jobId);
        abort_unless($status, 404);
        return response()->json($status);
    }
}
