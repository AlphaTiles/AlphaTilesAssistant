<?php

namespace App\Http\Controllers;

use App\Models\LanguagePack;
use App\Enums\LangInfoEnum;
use App\Models\Test;
use Illuminate\Support\Facades\Auth;
use Carbon\CarbonImmutable;

class DashboardController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index()
    {        
        $userid = Auth::user()->id;
        $today = CarbonImmutable::today();
        $news = collect(config('dashboard_news', []))
            ->map(fn ($entry) => ['date' => CarbonImmutable::parse($entry['date'])->startOfDay(), 'changes' => $entry['changes']])
            ->filter(fn ($entry) => $entry['date']->lessThanOrEqualTo($today))
            ->sortByDesc(fn ($entry) => $entry['date']->timestamp)
            ->values();

        return view('dashboard', [
            'latestNewsDate' => $news->first()['date'] ?? null,
            'recentNews' => $news->filter(fn ($entry) => $entry['date']->greaterThanOrEqualTo($today->subDays(29)))->values(),
            'languagepacks' => LanguagePack::with(['langInfo' => fn ($query) => $query->where('name', LangInfoEnum::ETHNOLOGUE_CODE->value)])
                ->where('user_id', $userid)
                ->orWhereHas('collaborators', function ($query) use ($userid) {
                    $query->where('user_id', $userid);
                })
                ->orderByDesc('created_at')->get()
        ]);
    }
}
