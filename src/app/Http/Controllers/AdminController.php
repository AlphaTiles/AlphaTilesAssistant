<?php

namespace App\Http\Controllers;

use App\Models\LanguagePack;
use App\Models\User;
use App\Enums\LangInfoEnum;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function transferOwnership(LanguagePack $languagepack, User $user)
    {
        DB::transaction(function () use ($languagepack, $user) {
            $pack = LanguagePack::whereKey($languagepack->id)->lockForUpdate()->firstOrFail();
            $collaborator = $pack->collaborators()->where('user_id', $user->id)->first();

            abort_unless($collaborator && $pack->user_id !== $user->id, 404);

            $previousOwnerId = $pack->user_id;
            $pack->update(['user_id' => $user->id]);
            $collaborator->delete();
            $pack->collaborators()->firstOrCreate(['user_id' => $previousOwnerId]);
        });

        return back()->with('success', __('Ownership transferred successfully.'));
    }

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
