"""python -m unittest test_training (from /ml). The model's features must be the API's features.

Each expectation below is the figure app/Services/AnalyticsEngine.php gives for the same
sessions; if one of the two definitions changes, the model is trained on one quantity and
asked about another.
"""
import unittest
from datetime import date, timedelta

from training import features_now, student_weeks, training_rows

MONDAY = date(2026, 1, 5)


def session(day, pages=1.0, load=0.0, att="P", sid=1):
    return {"student_id": sid, "session_date": day, "pages_memorized": pages, "attendance_status": att, "load_w": load}


def steady_week(monday, sid=1):
    """Five sessions, one page each, Monday to Friday."""
    return [session(monday + timedelta(days=i), sid=sid) for i in range(5)]


class Features(unittest.TestCase):
    def test_a_week_without_sessions_counts_as_zero_pages(self):
        weeks = student_weeks([session(MONDAY, 4), session(MONDAY + timedelta(days=14), 4)], alpha=0.4)
        self.assertEqual(len(weeks), 3)
        self.assertEqual(weeks[1]["pages"], 0.0)
        # 4, then 0.4×0 + 0.6×4 = 2.4, then 0.4×4 + 0.6×2.4 = 3.04 — not 4, as when gaps were skipped.
        self.assertAlmostEqual(weeks[-1]["features"][0], 3.04)

    def test_error_density_is_the_mean_of_each_sessions_density(self):
        weeks = student_weeks([session(MONDAY, pages=1, load=1.0), session(MONDAY + timedelta(days=1), pages=3, load=0.0)])
        # (1/1 + 0/3) / 2 = 0.5, as meanErrorDensity(); total load ÷ total pages would be 0.25.
        self.assertAlmostEqual(weeks[-1]["features"][1], 0.5)

    def test_a_session_with_no_pages_has_no_density_but_counts_for_attendance(self):
        weeks = student_weeks([session(MONDAY, pages=2, load=1.0), session(MONDAY + timedelta(days=1), pages=0, att="A")])
        self.assertAlmostEqual(weeks[-1]["features"][1], 0.5)
        self.assertAlmostEqual(weeks[-1]["features"][2], 0.5)

    def test_alpha_is_the_one_passed_in(self):
        rows = [session(MONDAY, 5), session(MONDAY + timedelta(days=7), 1)]
        self.assertAlmostEqual(student_weeks(rows, alpha=0.4)[-1]["features"][0], 3.4)
        self.assertAlmostEqual(student_weeks(rows, alpha=0.8)[-1]["features"][0], 1.8)


class RunningWeek(unittest.TestCase):
    def test_momentum_today_leaves_the_running_week_out(self):
        sess = steady_week(MONDAY) + steady_week(MONDAY + timedelta(days=7)) + [session(MONDAY + timedelta(days=14))]
        # Two full weeks of 5 pages; one page so far this week does not pull momentum to 3.4.
        self.assertAlmostEqual(features_now(sess, MONDAY + timedelta(days=14))[0], 5.0)

    def test_a_first_week_still_running_is_used_as_it_stands(self):
        self.assertAlmostEqual(features_now([session(MONDAY, 2)], MONDAY + timedelta(days=2))[0], 2.0)

    def test_the_running_week_is_never_a_target(self):
        sess = steady_week(MONDAY) + steady_week(MONDAY + timedelta(days=7)) + [session(MONDAY + timedelta(days=14))]
        X, y, *_ = training_rows(sess, today=MONDAY + timedelta(days=15))
        # Weeks 1 → 2 only. Week 3 has one page so far and must not teach the model a slowdown.
        self.assertEqual(y.tolist(), [5.0])
        X, y, *_ = training_rows(sess, today=MONDAY + timedelta(days=21))
        self.assertEqual(y.tolist(), [5.0, 1.0])


if __name__ == "__main__":
    unittest.main()
