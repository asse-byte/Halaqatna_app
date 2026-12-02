<?php

namespace App\Services;

use App\Models\Prediction;
use App\Models\Student;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Thin client for the Python ML Prediction Service (FR10) — internal HTTP only. */
class MlClient
{
    /** The ML service caps an ETA here when the predicted pace is effectively zero (ml/main.py). */
    private const ETA_CAP_DAYS = 3650;

    private function url(string $path): string
    {
        return config('halaqtna.ml.url').$path;
    }

    /**
     * Returns the freshly stored prediction, or null when the service is unavailable (UC13
     * fallback). Either way it records the outcome, so a later read can say whether the
     * stored forecast is current — see isStale().
     */
    public function forecast(Student $student, array $metrics): ?Prediction
    {
        $prediction = $this->requestForecast($student, $metrics);
        $prediction ? Cache::forget($this->staleKey($student)) : Cache::forever($this->staleKey($student), true);

        return $prediction;
    }

    /**
     * UC13 — whether the last attempt to bring this student's forecast up to date failed, so
     * the stored one may not reflect the latest sessions. A forecast is not stale merely
     * because nobody asked for a new one: the screens read the stored forecast on every
     * visit, and treating that as a failure put a "could not update" warning on every page
     * while the service was running normally.
     */
    public function isStale(Student $student): bool
    {
        return Cache::has($this->staleKey($student));
    }

    private function staleKey(Student $student): string
    {
        return 'forecast:stale:'.$student->student_id;
    }

    private function post(Student $student, array $metrics, float $remainingPages): Response
    {
        return Http::timeout((int) config('halaqtna.ml.timeout', 3))
            ->post($this->url('/forecast'), [
                'student_id' => $student->student_id,
                'momentum' => $metrics['momentum'] ?? 0,
                'error_density' => $metrics['error_density'] ?? 0,
                'attendance_rate' => $metrics['attendance_rate'] ?? 0,
                'remaining_pages' => max(0, $remainingPages),
            ]);
    }

    /**
     * FR10 assumptions — a what-if put to the same model: the same /forecast call, with the
     * scope's remaining pages and, when one is assumed, a baseline pace in place of the
     * recorded momentum. Nothing is stored and the UC13 staleness flag is left alone: a
     * scenario is a question asked of the model, not an update of the student's forecast,
     * and the `prediction` history must hold only forecasts made from what was recorded.
     * Null when the service cannot be reached, so the caller can fall back.
     */
    public function scenario(Student $student, array $metrics, float $remainingPages): ?array
    {
        try {
            $resp = $this->post($student, $metrics, $remainingPages);
            if (! $resp->successful()) {
                return null;
            }
            $d = $resp->json();

            return ['eta_days' => max(0, (int) $d['eta_days']), 'predicted_completion_date' => $d['predicted_completion_date']];
        } catch (\Throwable $e) {
            Log::warning('ML service unavailable: '.$e->getMessage());

            return null;
        }
    }

    private function requestForecast(Student $student, array $metrics): ?Prediction
    {
        try {
            $resp = $this->post($student, $metrics, AnalyticsEngine::PAGES_PER_JUZ - ($metrics['pages_in_current_juz'] ?? 0));
            if (! $resp->successful()) {
                return null;
            }
            $d = $resp->json();

            // New row every time — old predictions are never overwritten.
            return Prediction::create([
                'student_id' => $student->student_id,
                'predicted_completion_date' => $d['predicted_completion_date'],
                'eta_days' => max(0, (int) $d['eta_days']),
                'model_version' => $d['model_version'],
                'generated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('ML service unavailable: '.$e->getMessage());

            return null;
        }
    }

    public function latest(Student $student): ?Prediction
    {
        return Prediction::where('student_id', $student->student_id)->orderByDesc('prediction_id')->first();
    }

    /**
     * What the stored forecast rests on, in the student's own figures: which Juz it covers, how
     * much data stands behind it, and the commitment and pace it assumes will continue. Read
     * from the same metrics the forecast is made from, so the assumptions beside a date never
     * describe a generic student.
     *
     * The pace is recovered from the stored ETA (remaining ÷ ETA) rather than stored twice. It
     * is left out when the forecast is stale or capped: a date that no longer reflects the
     * remaining pages, or that means "no progress", does not imply a pace.
     */
    public function basis(Student $student, array $metrics, ?Prediction $prediction): array
    {
        $remaining = max(0, AnalyticsEngine::PAGES_PER_JUZ - (float) ($metrics['pages_in_current_juz'] ?? 0));
        $rate = (float) ($metrics['attendance_rate'] ?? 0);
        $attended = (int) round($rate * (int) ($metrics['sessions_count'] ?? 0));
        $weeks = count($metrics['trend'] ?? []);
        $minSessions = (int) SystemSetting::num('forecast_min_sessions', 6);
        $eta = $prediction ? (int) $prediction->eta_days : null;
        $noEstimate = $eta !== null && $eta >= self::ETA_CAP_DAYS;
        // Days left are counted from TODAY to the stored date. The stored eta_days counts from
        // the day the forecast was made, so shown as it is it read "about 15 days remaining"
        // for as long as no new session came to replace it, however many days had passed.
        $due = $prediction?->predicted_completion_date && ! $noEstimate
            ? Carbon::parse($prediction->predicted_completion_date)->startOfDay() : null;
        $daysLeft = $due ? (int) Carbon::today()->diffInDays($due, false) : null;

        return [
            'juz' => (int) $student->current_juz,
            'pages_per_juz' => AnalyticsEngine::PAGES_PER_JUZ,
            'remaining_pages' => round($remaining, 1),
            'attended_sessions' => $attended,
            'min_sessions' => $minSessions,
            'cold_start' => $attended < $minSessions,
            'attendance_pct' => (int) round($rate * 100),
            'sessions_per_week' => $weeks > 0 ? round($attended / $weeks, 1) : null,
            'pace_pages_per_week' => $eta > 0 && ! $noEstimate && ! $this->isStale($student) ? round($remaining / $eta * 7, 1) : null,
            'no_estimate' => $noEstimate,
            'days_left' => $daysLeft !== null ? max(0, $daysLeft) : null,
            // The date went by with no session to bring the forecast up to date: it is no
            // longer an expectation, so the screens say so instead of showing a past date.
            'date_passed' => $daysLeft !== null && $daysLeft < 0,
        ];
    }

    /**
     * NFR10 — the held-out evaluation. Returns [status, body] ready to pass back to the client.
     *
     * FastAPI reports a refusal as {"detail": "..."}; it is re-keyed as `message`, which is
     * where every client of this API looks for an error. Without that, "the dataset is too
     * small for a meaningful evaluation" — the honest answer §9 asks for — reached the
     * screen as a bare "Something went wrong".
     */
    public function evaluate(float $testShare): array
    {
        try {
            $resp = Http::timeout((int) config('halaqtna.ml.evaluation_timeout', 60))
                ->post($this->url('/evaluate'), ['test_share' => $testShare]);
        } catch (\Throwable $e) {
            Log::warning('ML service unavailable: '.$e->getMessage());

            return [503, ['message' => __('The forecasting service is not reachable right now.')]];
        }
        $body = $resp->json();
        if ($resp->successful() && is_array($body)) {
            return [200, $body];
        }
        $detail = is_array($body) ? ($body['detail'] ?? $body['message'] ?? null) : null;

        return [$resp->status() >= 500 ? 502 : $resp->status(), ['message' => is_string($detail) ? self::translateDetail($detail) : __('The forecasting service could not run the evaluation.')]];
    }

    /**
     * The ML service writes its refusals in English. The one an administrator is likely to
     * see — too little data for an honest evaluation — carries counts, so it is matched and
     * rebuilt from a template that lang/ar.json translates; any other text is looked up as is.
     */
    private static function translateDetail(string $detail): string
    {
        if (preg_match('/^Dataset too small .*?: (\d+) student-week rows across (\d+) students \(need at least (\d+) rows and (\d+) students\)/', $detail, $m)) {
            return __(
                'Dataset too small for a meaningful held-out evaluation: :rows student-week rows across :students students (need at least :min_rows rows and :min_students students). Report this as a limitation rather than an unreliable percentage.',
                ['rows' => $m[1], 'students' => $m[2], 'min_rows' => $m[3], 'min_students' => $m[4]],
            );
        }

        return __($detail);
    }
}
