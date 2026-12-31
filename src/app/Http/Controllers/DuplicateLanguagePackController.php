<?php

namespace App\Http\Controllers;

use App\Models\LanguagePack;
use App\Services\LanguagePackDuplicator;
use Illuminate\Http\Request;
use Throwable;

class DuplicateLanguagePackController extends Controller
{
    public function create(LanguagePack $languagePack)
    {
        return view('languagepack.duplicate', [
            'languagePack' => $languagePack,
            'sections' => LanguagePackDuplicator::SECTIONS,
        ]);
    }

    public function store(Request $request, LanguagePack $languagePack, LanguagePackDuplicator $duplicator)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sections' => ['present', 'array'],
            'sections.*' => ['boolean'],
        ]);
        $sections = array_keys(array_filter($data['sections'], fn ($value, $key) =>
            array_key_exists($key, LanguagePackDuplicator::SECTIONS) && (bool) $value, ARRAY_FILTER_USE_BOTH));
        try {
            $duplicator->duplicate($languagePack, $request->user()->id, $data['name'], $sections);
        } catch (Throwable $e) {
            report($e);
            return back()->withInput()->withErrors(['duplicate' => __('Unable to duplicate this language pack. Please check its uploaded files and try again.')]);
        }

        return redirect('/dashboard')->with('success', __('Language pack duplicated successfully.'));
    }
}
