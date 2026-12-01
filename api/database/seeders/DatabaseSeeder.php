<?php

namespace Database\Seeders;

use App\Models\Badge;
use App\Models\Challenge;
use App\Models\Circle;
use App\Models\ErrorType;
use App\Models\RecitationSession;
use App\Models\Role;
use App\Models\SessionError;
use App\Models\StaffUser;
use App\Models\Student;
use App\Models\SystemSetting;
use App\Models\XpLedger;
use App\Services\AnalyticsEngine;
use App\Services\GamificationEngine;
use App\Support\Surah;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Reference data (I1 seeders) — idempotent
        foreach ([['SYS_ADMIN', 'System Administrator'], ['CIRCLE_ADMIN', 'Circle Administrator'], ['TEACHER', 'Teacher']] as [$c, $l]) {
            Role::firstOrCreate(['code' => $c], ['label' => $l]);
        }
        foreach ([['MEM_GAP', 'نقص حفظ', 'Memory gap', 0.85], ['LNK_ERR', 'خطأ ربط', 'Linkage error', 0.50], ['TAJ_ERR', 'خطأ تجويد', 'Tajweed error', 0.25], ['SLF_CRT', 'تصحيح ذاتي', 'Self-correction', 0.05]] as [$c, $ar, $en, $w]) {
            ErrorType::firstOrCreate(['code' => $c], ['label_ar' => $ar, 'label_en' => $en, 'weight' => $w]);
        }
        foreach ([['d_max', '3.0', 'Mastery normalising constant (provisional)'], ['alpha', '0.4', 'Momentum EWMA smoothing factor (provisional)'],
            ['xp_per_page', '10', 'XP per page memorized'], ['xp_per_session', '5', 'XP per session attended'],
            // FR10 assumptions — baseline paces a teacher can assume when a student's history is
            // too short to have a pace of its own, and the history the forecast should rest on.
            ['pace_new', '1', 'Baseline pace, new memorisation: pages per week (provisional)'],
            ['pace_review', '5', 'Baseline pace, consolidation and review: pages per week (provisional)'],
            ['pace_fast', '10', 'Baseline pace, fast student: pages per week (provisional)'],
            ['forecast_min_sessions', '6', 'Sessions recommended before the forecast is relied on (provisional)']] as [$k, $v, $d]) {
            SystemSetting::firstOrCreate(['setting_key' => $k], ['setting_value' => $v, 'description' => $d]);
        }
        if (Badge::count() === 0) {
            Badge::insert([
                ['name_ar' => 'الصفحة الأولى', 'name_en' => 'First Page', 'condition_type' => 'PAGES_TOTAL', 'condition_value' => 1],
                ['name_ar' => 'حافظ الجزء', 'name_en' => 'Twenty Pages', 'condition_type' => 'PAGES_TOTAL', 'condition_value' => 20],
                ['name_ar' => 'المواظب', 'name_en' => 'Ten Sessions', 'condition_type' => 'SESSIONS_ATTENDED', 'condition_value' => 10],
                ['name_ar' => 'المتقن', 'name_en' => 'Mastery 90+', 'condition_type' => 'MASTERY_MIN', 'condition_value' => 90],
                ['name_ar' => 'سلسلة الحضور', 'name_en' => 'Five in a Row', 'condition_type' => 'STREAK_SESSIONS', 'condition_value' => 5],
                ['name_ar' => 'ألف نقطة', 'name_en' => '1000 XP', 'condition_type' => 'XP_TOTAL', 'condition_value' => 1000],
            ]);
        }
        if (Challenge::count() === 0) {
            Challenge::insert([
                ['title_ar' => 'عشر صفحات في أسبوعين', 'title_en' => 'Ten pages in two weeks', 'target_value' => 10, 'duration_days' => 14, 'xp_reward' => 150],
                ['title_ar' => 'خمس صفحات في أسبوع', 'title_en' => 'Five pages in a week', 'target_value' => 5, 'duration_days' => 7, 'xp_reward' => 60],
                ['title_ar' => 'مراجعة ثلاثين صفحة', 'title_en' => 'Review thirty pages this month', 'target_value' => 30, 'duration_days' => 30, 'xp_reward' => 300],
            ]);
        }

        $sysAdmin = $this->systemAdministrator();

        // A deployment real people use starts empty: the System Administrator creates the
        // circles (FR19). The demo accounts below have a published password.
        if (! config('halaqtna.seed_demo_data')) {
            return;
        }
        if (Circle::count() > 0) {
            return;
        } // demo data only once

        $c1 = Circle::create(['name' => 'حلقة الإمام نافع', 'location' => 'جامع الملك فهد – جدة', 'schedule_time' => '16:30']);
        $c2 = Circle::create(['name' => 'حلقة ابن كثير', 'location' => 'مسجد الرحمة – جدة', 'schedule_time' => '17:00']);

        $mk = fn ($name, $email, $role, $circle, $phone) => StaffUser::create(['name' => $name, 'email' => $email, 'password_hash' => Hash::make('Pass#2026'),
            'role_id' => Role::where('code', $role)->value('role_id'), 'circle_id' => $circle, 'locale' => 'ar',
            'phone' => $phone, 'address' => 'جدة — المملكة العربية السعودية']);
        $admin1 = $mk('منذر الفارسي', 'admin.nafi@halaqtna.sa', 'CIRCLE_ADMIN', $c1->circle_id, '+966550000001');
        $admin2 = $mk('خالد العمري', 'admin.kathir@halaqtna.sa', 'CIRCLE_ADMIN', $c2->circle_id, '+966550000002');
        $t1 = $mk('الشيخ أحمد الطيب', 'teacher.ahmad@halaqtna.sa', 'TEACHER', $c1->circle_id, '+966550000011');
        $t2 = $mk('الشيخ يوسف الحربي', 'teacher.yousef@halaqtna.sa', 'TEACHER', $c1->circle_id, '+966550000012');
        $t3 = $mk('الشيخ سعد القحطاني', 'teacher.saad@halaqtna.sa', 'TEACHER', $c2->circle_id, '+966550000013');

        $names = ['عبدالله محمد', 'عمر خالد', 'يوسف أحمد', 'إبراهيم سعيد', 'حمزة فهد', 'سلمان ناصر', 'زياد عبدالعزيز', 'أنس طارق'];
        // Short, memorable demo codes in the LLLDDD shape the system now issues (FR3).
        $codes = ['NUR482', 'HDY365', 'FLH927', 'RSD634', 'TQW258', 'BRK743', 'SKN519', 'YSR386'];
        $profiles = [ // [pages/week, error rate, absence probability, review share]
            [3.5, 0.15, 0.05, 0.3], [2.0, 0.6, 0.10, 0.2], [4.5, 0.3, 0.0, 0.5], [1.5, 0.9, 0.30, 0.1],
            [2.5, 0.4, 0.05, 0.6], [3.0, 0.2, 0.15, 0.2], [1.0, 0.5, 0.0, 0.8], [3.8, 0.7, 0.20, 0.3],
        ];
        $errorTypes = ErrorType::all()->keyBy('code');
        $analytics = app(AnalyticsEngine::class);
        $g = app(GamificationEngine::class);
        mt_srand(499);

        foreach ($names as $i => $name) {
            $teacher = $i < 4 ? $t1 : $t2;
            $st = Student::create(['name' => $name, 'access_code' => $codes[$i], 'access_code_issued_at' => now()->subDays($i * 2),
                'circle_id' => $c1->circle_id, 'current_juz' => 1 + ($i % 3), 'locale' => 'ar',
                'guardian_phone' => '+96655100'.str_pad((string) ($i + 10), 4, '0', STR_PAD_LEFT),
                'age' => 9 + ($i % 6), 'address' => 'جدة — حي الصفا']);
            $st->teachers()->attach($teacher->user_id);
            [$ppw, $errRate, $absP, $reviewShare] = $profiles[$i];

            // ~6 weeks × 3 sessions (Sun/Tue/Thu)
            for ($w = 6; $w >= 0; $w--) {
                foreach ([0, 2, 4] as $dow) {
                    $date = Carbon::now()->startOfWeek(Carbon::SUNDAY)->subWeeks($w)->addDays($dow);
                    if ($date->isFuture()) {
                        continue;
                    }
                    $absent = mt_rand() / mt_getrandmax() < $absP;
                    // Present, absent or excused — the register offers no fourth option.
                    $status = $absent ? (mt_rand(0, 3) === 0 ? 'E' : 'A') : 'P';
                    $isReview = mt_rand() / mt_getrandmax() < $reviewShare;
                    $pages = $absent ? 0 : round(max(0.25, $ppw / 3 + (mt_rand(-50, 50) / 100)), 2);
                    // An absent student recited nothing, so their row carries no passage —
                    // the range columns are nullable precisely so this stays honest.
                    // A passage inside the Surah: the API refuses an ayah past the Surah's end,
                    // and the seed must not contain rows the API itself would reject.
                    $surah = 78 + $i;
                    $ayah = min(1 + $w * 3, Surah::ayahCount($surah) - 8);
                    $s = RecitationSession::create(['student_id' => $st->student_id, 'user_id' => $teacher->user_id, 'session_date' => $date->toDateString(),
                        'surah_from' => $absent ? null : $surah, 'ayah_from' => $absent ? null : $ayah,
                        'surah_to' => $absent ? null : $surah, 'ayah_to' => $absent ? null : $ayah + 8,
                        'pages_memorized' => $pages, 'attendance_status' => $status, 'session_type' => $isReview ? 'REVIEW' : 'NEW']);
                    if (! $absent) {
                        $n = (int) round($pages * $errRate * mt_rand(1, 3));
                        for ($k = 0; $k < $n; $k++) {
                            $pool = ['MEM_GAP', 'LNK_ERR', 'TAJ_ERR', 'TAJ_ERR', 'SLF_CRT', 'SLF_CRT'];
                            SessionError::create(['session_id' => $s->session_id, 'error_type_id' => $errorTypes[$pool[array_rand($pool)]]->error_type_id, 'ayah_ref' => "{$surah}:".($ayah + mt_rand(0, 8))]);
                        }
                        XpLedger::create(['student_id' => $st->student_id, 'session_id' => $s->session_id, 'points' => (int) round($pages * 10), 'reason' => 'PAGE_MEMORIZED', 'created_at' => $date]);
                        XpLedger::create(['student_id' => $st->student_id, 'session_id' => $s->session_id, 'points' => 5, 'reason' => 'SESSION_ATTENDED', 'created_at' => $date]);
                    }
                }
            }
            $g->evaluateBadges($st, $analytics->metrics($st));
            if ($i % 2 === 0) {
                $st->challenges()->attach(1 + ($i % 3), ['status' => 'ACTIVE', 'progress' => mt_rand(0, 4), 'started_at' => now()->subDays(3)]);
            }
        }

        $this->call(JuzMapDemoSeeder::class);

        // Second circle: two students so the RBAC exit test has data to be refused
        foreach ([['فيصل عادل', 'MJD472'], ['ماجد وليد', 'WLD638']] as [$n, $code]) {
            $st = Student::create(['name' => $n, 'access_code' => $code, 'access_code_issued_at' => now(),
                'circle_id' => $c2->circle_id, 'current_juz' => 1, 'locale' => 'ar',
                'guardian_phone' => '+966551005555', 'age' => 11, 'address' => 'جدة — حي الروضة']);
            $st->teachers()->attach($t3->user_id);
        }

        DB::table('audit_log')->insert(['actor_user_id' => $sysAdmin->user_id, 'action' => 'CREATE', 'entity' => 'seed', 'entity_id' => null,
            'payload_json' => json_encode(['event' => 'demo data seeded']), 'created_at' => now()]);
    }

    /**
     * The System Administrator (FR19), from SYS_ADMIN_EMAIL / SYS_ADMIN_PASSWORD.
     *
     * Refuses to run without both, rather than seeding an account with an empty password or
     * no email. The password is set when the account is created and never overwritten by a
     * later seed: once the administrator has changed it on the My Account page, re-running
     * the seeder must not quietly put the value from .env back.
     */
    private function systemAdministrator(): StaffUser
    {
        $email = strtolower(trim((string) config('halaqtna.sys_admin.email')));
        $password = (string) config('halaqtna.sys_admin.password');
        if ($email === '' || strlen($password) < 8) {
            throw new \RuntimeException('Set SYS_ADMIN_EMAIL and SYS_ADMIN_PASSWORD (at least 8 characters) in api/.env before seeding.');
        }

        $admin = StaffUser::firstOrNew(['email' => $email]);
        if (! $admin->exists) {
            $admin->password_hash = Hash::make($password);
        }
        $admin->fill(['name' => $admin->name ?? 'Abdoul Malick Cisse', 'role_id' => Role::where('code', 'SYS_ADMIN')->value('role_id'),
            'circle_id' => null, 'locale' => $admin->locale ?? 'en'])->save();

        return $admin;
    }
}
