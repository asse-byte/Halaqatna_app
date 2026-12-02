"""Builds (momentum, error_density, attendance_rate) → next-week pages from the DB over a READ-ONLY connection.

One row per student-week: the features as they stood at the end of that week, and the
pages the student actually memorised in the following week. `with_meta=True` also returns
the student each row belongs to — the P10 evaluation must split by STUDENT, not by row.
"""
import os
from collections import defaultdict
from datetime import date, timedelta

import numpy as np
from sqlalchemy import create_engine, text

ALPHA = 0.4  # provisional, mirrors §3.4; the value in system_setting wins (fetch_alpha)


def engine():
    url = os.environ.get("ML_DATABASE_URL")
    if not url:
        raise RuntimeError("ML_DATABASE_URL not set")
    return create_engine(url, pool_pre_ping=True)


def fetch_sessions():
    sql = text(
        """
        SELECT s.student_id, s.session_date, s.pages_memorized, s.attendance_status,
               COALESCE(SUM(et.weight), 0) AS load_w
        FROM session s
        LEFT JOIN session_error se ON se.session_id = s.session_id
        LEFT JOIN error_type et ON et.error_type_id = se.error_type_id
        GROUP BY s.session_id
        ORDER BY s.student_id, s.session_date
        """
    )
    with engine().connect() as conn:
        return conn.execute(sql).mappings().all()


def fetch_alpha() -> float:
    """α as the System settings page holds it, so the model learns from the momentum the API serves."""
    with engine().connect() as conn:
        value = conn.execute(text("SELECT setting_value FROM system_setting WHERE setting_key = 'alpha'")).scalar()
    try:
        alpha = float(value)
    except (TypeError, ValueError):
        return ALPHA
    return alpha if 0 < alpha <= 1 else ALPHA


def _as_date(value) -> date:
    """MySQL returns a date, SQLite (the demo path) returns its text."""
    return value if isinstance(value, date) else date.fromisoformat(str(value)[:10])


def week_start(d: date) -> date:
    """The Monday of d's week — Carbon's startOfWeek() in the API."""
    return d - timedelta(days=d.weekday())


def student_weeks(sess, alpha: float = ALPHA, last_week: date | None = None) -> list[dict]:
    """One student's sessions as weeks, each with the three features as they stood at its end.

    The features are computed exactly as app/Services/AnalyticsEngine.php serves them, so the
    model is trained on the same quantities it is later asked about:

      * momentum — EWMA of pages per calendar week, a week with no session counting as zero
        pages (weeklyPages() fills the gaps the same way);
      * error density — the mean of each session's own load ÷ pages, over sessions with pages
        (meanErrorDensity()), not total load ÷ total pages;
      * attendance — attended (P or L) ÷ recorded sessions (attendanceRate()).

    Weeks run from the first session's week to `last_week` (default: the last session's).
    """
    by_week = defaultdict(lambda: {"pages": 0.0, "n": 0, "att": 0, "dens": []})
    for r in sess:
        d = _as_date(r["session_date"])
        w = by_week[week_start(d)]
        pages = float(r["pages_memorized"])
        w["pages"] += pages
        w["n"] += 1
        w["att"] += 1 if r["attendance_status"] in ("P", "L") else 0
        if pages > 0:
            w["dens"].append(float(r["load_w"]) / pages)
    if not by_week:
        return []

    first = min(by_week)
    last = last_week or max(by_week)
    out = []
    ewma, n_tot, att_tot, pages_tot, dens_all = None, 0, 0, 0.0, []
    k, i = first, 0
    while k <= last:
        w = by_week.get(k, {"pages": 0.0, "n": 0, "att": 0, "dens": []})
        ewma = w["pages"] if ewma is None else alpha * w["pages"] + (1 - alpha) * ewma
        n_tot += w["n"]; att_tot += w["att"]; pages_tot += w["pages"]; dens_all += w["dens"]
        density = sum(dens_all) / len(dens_all) if dens_all else 0.0
        out.append({
            "week": k,
            "features": [ewma, density, att_tot / n_tot if n_tot else 0.0],
            "pages": w["pages"],
            # The P10 naïve baseline: average pages per week to date, no model at all.
            "avg_ppw": pages_tot / (i + 1),
            "sessions_to_date": n_tot,
        })
        k += timedelta(days=7)
        i += 1
    return out


def features_now(sess, today: date, alpha: float = ALPHA) -> list[float]:
    """The features the API would send on `today`, from the sessions recorded up to then.

    Momentum counts complete weeks only (AnalyticsEngine::momentum): the week `today` falls in
    is still running and is left out, unless it is the student's only week. Density and
    attendance already include every session recorded so far.
    """
    weeks = student_weeks(sess, alpha, last_week=week_start(today))
    if not weeks:
        return [0.0, 0.0, 0.0]
    momentum = weeks[-1]["features"][0] if len(weeks) == 1 else weeks[-2]["features"][0]
    return [momentum, *weeks[-1]["features"][1:]]


def training_rows(rows, alpha: float = ALPHA, today: date | None = None):
    """(X, y, student_ids, avg_pages_per_week_to_date, sessions_to_date) from session rows.

    A row pairs a COMPLETE week's closing features with the pages of the complete week after
    it. The week still running is never a target: its pages so far would teach the model that
    students slow down at the end of every series.
    """
    running = week_start(today or date.today())
    by_student = defaultdict(list)
    for r in rows:
        by_student[r["student_id"]].append(r)

    X, y, students, avg_ppw, sessions_to_date = [], [], [], [], []
    for sid, sess in by_student.items():
        weeks = [w for w in student_weeks(sess, alpha) if w["week"] < running]
        for week, following in zip(weeks, weeks[1:]):
            X.append(week["features"])
            y.append(following["pages"])
            students.append(sid)
            avg_ppw.append(week["avg_ppw"])
            sessions_to_date.append(week["sessions_to_date"])

    return (np.array(X, dtype=float), np.array(y, dtype=float), np.array(students),
            np.array(avg_ppw, dtype=float), np.array(sessions_to_date, dtype=int))


def build_training_set(with_meta: bool = False):
    """Returns (X, y) or, with_meta, (X, y, student_ids, avg_pages_per_week_to_date, sessions_to_date)."""
    X, y, students, avg_ppw, sessions_to_date = training_rows(fetch_sessions(), fetch_alpha())
    if not with_meta:
        return X, y
    return X, y, students, avg_ppw, sessions_to_date
