<?php

namespace Tests\Feature;

use App\Models\Prediction;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FR10 — a forecast that holds still while nothing changes.
 *
 * Found by reviewing the forecast end to end: a steady student's date slid about a week each
 * Monday and crept back as the week filled, and "about N days remaining" never went down
 * between sessions. ml/test_training.py pins the same definitions on the model's side.
 */
class ForecastConsistencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedWorld();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_momentum_counts_complete_weeks_only(): void
    {
        // Wednesday 14 January 2026: two full weeks of five one-page sessions, then Monday.
        Carbon::setTestNow('2026-01-14 10:00:00');
        $t = $this->token('t1@x.sa');
        foreach (['2025-12-29', '2026-01-05'] as $monday) {
            for ($i = 0; $i < 5; $i++) {
                $this->logSession($t, $this->s1->student_id, Carbon::parse($monday)->addDays($i)->toDateString(), 1)->assertStatus(201);
            }
        }
        $this->logSession($t, $this->s1->student_id, '2026-01-12', 1)->assertStatus(201);

        // Counting this week's single page as a whole week would give 0.4 × 1 + 0.6 × 5 = 3.4.
        $this->as($t)->getJson("/api/students/{$this->s1->student_id}/metrics")
            ->assertOk()->assertJsonPath('momentum', 5);
    }

    public function test_a_first_week_still_running_is_used_as_it_stands(): void
    {
        Carbon::setTestNow('2026-01-14 10:00:00');
        $t = $this->token('t1@x.sa');
        $this->logSession($t, $this->s1->student_id, '2026-01-12', 2)->assertStatus(201);

        $this->as($t)->getJson("/api/students/{$this->s1->student_id}/metrics")
            ->assertOk()->assertJsonPath('momentum', 2);
    }

    private function storedForecast(string $date, int $etaDays): void
    {
        Prediction::create([
            'student_id' => $this->s1->student_id, 'predicted_completion_date' => $date,
            'eta_days' => $etaDays, 'model_version' => 'baseline-0.1', 'generated_at' => now()->subDays(10),
        ]);
    }

    public function test_days_left_are_counted_from_today_not_from_the_day_of_the_forecast(): void
    {
        Carbon::setTestNow('2026-01-14 10:00:00');
        $this->storedForecast('2026-01-19', 15);   // made ten days ago, 15 days out

        $this->as($this->token('t1@x.sa'))->getJson("/api/students/{$this->s1->student_id}/prediction")
            ->assertOk()
            ->assertJsonPath('assumptions.days_left', 5)
            ->assertJsonPath('assumptions.date_passed', false);
    }

    public function test_a_date_that_went_by_is_flagged_and_not_shown_on_the_guardian_card(): void
    {
        Carbon::setTestNow('2026-01-14 10:00:00');
        $this->storedForecast('2026-01-10', 15);
        $t = $this->token('t1@x.sa');

        $this->as($t)->getJson("/api/students/{$this->s1->student_id}/prediction")
            ->assertOk()
            ->assertJsonPath('assumptions.days_left', 0)
            ->assertJsonPath('assumptions.date_passed', true);

        $link = $this->as($t)->postJson("/api/students/{$this->s1->student_id}/share-link")->assertStatus(201)->json();
        $body = $this->get(parse_url($link['url'], PHP_URL_PATH))->assertOk()->getContent();
        $this->assertStringNotContainsString('2026-01-10', $body);
        $this->assertStringContainsString('غير متاح بعد', $body);
    }

    public function test_a_capped_forecast_is_not_shown_as_a_date_ten_years_away_on_the_guardian_card(): void
    {
        Carbon::setTestNow('2026-01-14 10:00:00');
        $this->storedForecast('2036-01-12', 3650);
        $t = $this->token('t1@x.sa');

        $link = $this->as($t)->postJson("/api/students/{$this->s1->student_id}/share-link")->assertStatus(201)->json();
        $body = $this->get(parse_url($link['url'], PHP_URL_PATH))->assertOk()->getContent();
        $this->assertStringNotContainsString('2036-01-12', $body);
    }
}
