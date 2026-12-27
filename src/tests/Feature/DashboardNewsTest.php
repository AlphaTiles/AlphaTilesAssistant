<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardNewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_the_latest_news_date_and_only_the_last_30_days(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 27)->startOfDay());
        config(['dashboard_news' => [
            ['date' => '2026-11-27', 'changes' => ['Outside the window']],
            ['date' => '2026-11-28', 'changes' => ['First day in the window']],
            ['date' => '2026-12-26', 'changes' => ['Latest released change']],
            ['date' => '2026-12-28', 'changes' => ['Future change']],
        ]]);

        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertOk()->assertSee('Last updated: 26 Dec 2026')
            ->assertSeeInOrder(['Latest released change', 'First day in the window'])
            ->assertDontSee('Outside the window')->assertDontSee('Future change');
    }

    public function test_dashboard_reports_when_there_is_no_recent_news(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 27)->startOfDay());
        config(['dashboard_news' => [['date' => '2026-11-01', 'changes' => ['Old change']]]]);

        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertOk()->assertSee('Last updated: 1 Nov 2026')
            ->assertSee('No news in the last 30 days.')->assertDontSee('Old change');
    }
}
