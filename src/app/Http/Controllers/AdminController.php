<?php

namespace App\Http\Controllers;

use App\Models\LanguagePack;
use App\Enums\LangInfoEnum;

class AdminController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware(['auth', 'admin']);
    }

    /**
     * List every language pack in the system.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function languagePacks()
    {
        return view('admin.languagepacks', [
            'languagepacks' => LanguagePack::with([
                'owner',
                'langInfo' => fn ($query) => $query->where('name', LangInfoEnum::ETHNOLOGUE_CODE->value),
                'collaborators' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
                'collaborators.user',
            ])
                ->orderByDesc('created_at')
                ->get()
        ]);
    }
}
