# CPIT-499 — changes that must be carried into the report

Halaqtna · Abdoul Malick Cisse (2250954), Munthir Al-Farsi (2340042) · Supervisor: Dr. Ahmad Tayeb

This file is the working record for §11 ("Things that would change the report") and §12
("Scope change notice: FR21") of the build specification. Every entry below is a change the
CPIT-499 report must document, with the reason it was made.

---

## 1. Schema changes against the approved CPIT-498 design

| # | Change | Why | Report impact |
|---|---|---|---|
| 1 | `session.session_type ENUM('NEW','REVIEW','MIXED')` added | §3.7 defines review depth as reviewed pages ÷ newly memorised pages, and the approved schema had no way to tell the two apart. Decided in I2, as §3.7 instructs. | **Figure 4.7 must be updated.** Review depth is computed over the last 4 weeks; a `MIXED` session is split 50/50 between new and review. |
| 2 | `student.is_active` added | FR20 requires a Circle Administrator to *suspend* students, which the approved schema could not express. | Add the column to Figure 4.7 and note it against FR20. |
| 3 | `audit_log.actor_user_id` made nullable | Two audited actions have no staff actor: a login lockout (§5.1) and a progress-card view by a link holder (§2.13, UC26). §2.14 specifies a FK to `staff_user` but does not require NOT NULL, so this stays inside the spec. The payload carries `actor_student_id` for student self-service actions (UC23). | Note against FR18 that the trail records unauthenticated events with a null actor. |
| 4 | `audit_log.action` gains `VIEW` | §2.13 mandates "action `VIEW`, entity `progress_share_link`" for every card view, but the §2.14 enum lists only CREATE/UPDATE/DELETE/ADJUST. `VIEW` was added to satisfy §2.13. | Update the enum in Figure 4.7 and in the FR18 description. |
| 5 | `system_setting` table added | UC3 ("configure system settings") had no storage. It holds the provisional constants — `d_max`, `α`, the XP rates — so that P10 calibration does not require a code change. | Add the table to Figure 4.7 and cite it under UC3 and under "all constants are provisional". |
| 6 | `progress_share_link` table added | FR21 — see §3 below. | New table in Figure 4.7. |
| 7 | `cache` and `cache_locks` tables added | NFR3a. Laravel's rate limiter is cache-backed and the deployed store is `CACHE_STORE=database`, so without these tables the first call to either login endpoint fails with *"no such table: cache"* — **FR1 and FR2 are both dead on a fresh deployment.** The `database` driver is deliberate over `file`: §5.1 lockouts must be shared across API workers, and a file cache is per-container. | Infrastructure tables, not domain entities. Mention under NFR3a rather than adding them to Figure 4.7, which models the domain. |

**Not changed, deliberately.** `Student` still does **not** inherit from `User` (rule 2 / §11 item 4),
derived values are still never stored (rule 3), and `session_error` still has no `weight` column —
the weight lives once in `error_type` (rule 7, 3NF).

---

## 2. Provisional constants

All of the following are **provisional** and are calibrated in P10. None of them may be
presented as a measured result.

| Constant | Value | Where |
|---|---|---|
| `MEM_GAP` / `LNK_ERR` / `TAJ_ERR` / `SLF_CRT` weights | 0.85 / 0.50 / 0.25 / 0.05 | `error_type` seed |
| `d_max` (mastery normalising constant) | 3.0 | `system_setting` |
| `α` (momentum EWMA smoothing) | 0.4 | `system_setting` |
| XP per page / per session | 10 / 5 | `system_setting` |
| Pages per Juz | 20 | `AnalyticsEngine`, `ml/main.py` |
| Baseline paces for the FR10 assumptions — new memorisation / consolidation and review / fast student (pages a week) | 1 / 5 / 10 | `system_setting` (`pace_new`, `pace_review`, `pace_fast`) — §11.3 |
| Sessions recommended before the forecast is relied on | 6 | `system_setting` (`forecast_min_sessions`) — §11.3, §13.3 |

Changing any of these is expected (§11 item 3) and must be reported as calibration, with the
evidence that motivated the change.

---

## 3. FR21 — parent progress link (the scope change)

### 3.1 What the CPIT-498 report says today

- Figure 1.1 places **Parent outside the system boundary**, drawn as a dashed box.
- Section 1.4 lists **"direct parent accounts"** as out of scope for both semesters.
- Table 1.1: a parent *"receives exported PDF reports through the teacher or administrator.
  No account in the CPIT-498 scope."*
- Section 5.2.2 lists **"a parent portal with progress visibility"** as work *beyond* the project.

### 3.2 What must be written in the CPIT-499 report

1. **State that FR21 was added during CPIT-499, and why.** Teachers asked for a way to keep
   parents informed between term reports: the FR15 PDF is produced on demand and is stale the
   moment it is sent, so teachers were re-exporting the same student weekly by hand. FR21
   replaces that manual loop with one link the teacher issues once and can revoke.
2. **Update Figure 1.1, or add a note to it.** The parent still sits **outside** the boundary.
   A share link is not an account: there is no registration, no credential the parent chooses,
   no login, and no parent record in the database. It is the FR15 pattern — the teacher produces
   an artifact and hands it over — with a live web page in place of a file. The four-actor model
   is intact: **the viewer is a link holder, not a system actor**, which is why UC26 is marked
   "not a system actor" in §7.
3. **Add FR21 to the requirements table and to both traceability matrices** (Table 3.6 and
   Table 4.2), with **UC25** (teacher shares / revokes) and **UC26** (link holder views the card).
4. **Say plainly that this is a *narrow* step toward the parent portal of Section 5.2.2, not the
   portal itself.** The card is read-only, carries a fixed minimum of data, expires, and can be
   revoked. It does not give a parent an identity in the system.

### 3.3 The I5 decision §12 asks to be recorded

§12 offers an alternative: require the parent to enter the student's date of birth (or another
shared secret the teacher already knows) before the card renders, so the link is not open to
"anyone with the URL".

**Decision: the link is open — no second factor — with every hardening measure of §2.13 in force.**

Reasons:

- The database holds no date of birth, so the alternative would require collecting a new personal
  attribute for every student purely to gate a page. Collecting more data about a minor in order
  to protect data about that minor is the wrong trade.
- A shared secret a teacher already knows is a secret many people know; it would add friction for
  the parent without adding real strength.
- The exposure is bounded by design rather than by a gate: 32 random bytes (2²⁵⁶ token space),
  30-day expiry, revocation at any time, and a card that carries a **band** rather than a score
  and no ranking, no comparison and no error detail.

**This decision is revisited if the pilot shows links being forwarded beyond the family.** The
first step then is the date-of-birth gate, not weakening anything in §2.13.

### 3.4 What was built, against §2.13

| §2.13 rule | Implementation |
|---|---|
| Token is the only credential, ≥ 32 random bytes, never sequential, never derived from `student_id` | `AuthRbacService::shareToken()` — `random_bytes(32)`, base64url, 43 characters |
| Default expiry 30 days | `ShareController::issue()` |
| Expired or revoked → **404, not 403** | `AuthRbacService::resolveShareToken()` — unknown, expired and revoked are indistinguishable |
| The creating teacher can revoke at any time | `DELETE /api/share-links/{link_id}` |
| Minimum data only: first name, pages this week, attendance this week, current Juz, **Mastery band (not the raw score)**, ETA date | `ShareController::card()` builds exactly these seven values; `masteryBand()` maps the score to one of five bands |
| No leaderboard position, no comparison, no error detail, no access code | Nothing else is passed to the view; asserted in `ShareLinkTest::test_card_exposes_only_the_permitted_fields` |
| `noindex` header **and** `<meta name="robots" content="noindex">` | `X-Robots-Tag` response header, nginx `add_header`, and the meta tag in `resources/views/share/card.blade.php` |
| Every view writes an `audit_log` row (action `VIEW`, entity `progress_share_link`) | `ShareController::card()` via `AuditLogger::anonymous()`; `view_count` and `last_viewed_at` are also updated |

The card is rendered server-side by Laravel at `GET /p/{token}` rather than by the React SPA, so
that the page carries its own `noindex` meta tag and so that a dead token produces a real 404
instead of an empty SPA shell.

---

## 4. NFR3a — login rate limiting (§5.1)

Not in the approved report; it strengthens NFR3, which is already there.

- Staff login is keyed on **email + IP**. Keying on the email alone would let an attacker lock a
  real teacher out of their own account from anywhere.
- Student login is keyed on **IP only, never on the access code**. A code is eight characters and
  is the student's sole credential; keying the lockout on it would let anyone who knows a code —
  or who guesses codes in bulk — permanently deny that student access. Lock the source, not the victim.
- Five failures, then a 15-minute lockout, on both endpoints. A secondary limit of 100 failed
  attempts per hour per IP, also on both endpoints, blunts bulk guessing spread across many
  students and password spraying across many staff accounts (the staff half was added in §10).
- Both endpoints return an **identical message and status** whether or not the identifier exists.
  This is why a *suspended* account also returns the generic 401: a distinct 403 would confirm both
  that the email is real and that the password was correct.
- Every lockout writes an `audit_log` row (`CREATE` / `auth_lockout`), so repeated attempts are
  visible to a System Administrator (FR18, UC8).

> The access-code design stands on this. If the pilot shows abuse, the next step is a longer code
> or teacher approval of a first-time device — **not** removing the limit.

---

## 5. NFR10 — the forecast evaluation (P10)

Section 5.2.1 of the CPIT-498 report commits to comparing linear regression against at least one
alternative. `ml/evaluation.py` is that deliverable and follows §9 literally:

- **Split by student, never by row.** Every row of a student is entirely in train or entirely in
  test. A random split by row leaks a student's own history into their own test prediction and
  inflates the result. Default 70/30 by student.
- **A naïve baseline is always included**: remaining pages ÷ average pages per week to date, no
  model at all. If neither model beats it, that is reported as the finding.
- **One alternative**, chosen by sample size and recorded with its reason: Ridge when the training
  split is small, RandomForestRegressor when there is enough data.
- **Four metrics per model**: % within ±2 weeks, MAE in days, RMSE in days, and bias (mean signed
  error), together with the split description and the number of students, rows and sessions in each split.
- If the dataset is too small for a meaningful held-out split, the run **refuses** and says so,
  rather than reporting an unreliable percentage.
- `model_version` is recorded on every `prediction` row so a result can be traced to the model
  that produced it.

**NFR10 has not been measured on real data.** The demo data is synthetic. No figure from a
synthetic run may be presented as a result, and the target must not be adjusted after seeing one.

No trained model ships in the repository. `ml/main.py` serves the documented `baseline-0.1`
heuristic until `/train` is run, so a forecast can never be stamped with a model version that
traces back to synthetic seed data.

---

## 6. Where the §2 constraints are enforced

Two constraints in §2 cannot be expressed as MySQL `CHECK` constraints, because a `CHECK` may
not read another table. Both are enforced in the application instead, and the report should say
so rather than implying a database-level guarantee.

| Constraint | Enforced in | How |
|---|---|---|
| §2.3 — `staff_user.circle_id` MUST be NULL when the role is `SYS_ADMIN` | `app/Models/StaffUser.php` (`saving` hook) | §6 makes the Eloquent DAL the single path to the database, so controllers, seeders and tinker all pass through the hook. A System Administrator is deliberately circle-less: `requireCircleAccess` lets that role reach any circle, so a stored `circle_id` would misrepresent the scope the token carries. Covered by `DataIntegrityTest`. |
| §2.5 — the `staff_user` referenced by `student_teacher` MUST hold role `TEACHER` | `app/Http/Controllers/StudentController::assignTeachers` | The only write path to the junction. It also refuses a teacher from another circle, which the schema cannot express either. Covered by `DataIntegrityTest`. |

Everything else in §2 is enforced by the schema itself: `UNIQUE (student_id, session_date)`,
the composite primary keys on `student_badge` and `student_challenge`, the `CASCADE` / `RESTRICT`
/ `SET NULL` foreign-key actions, and the `CHECK` constraints on `current_juz`, `weight`,
`pages_memorized`, `eta_days`, `condition_value`, `xp_reward` and `progress`.

**Append-only enforcement (rule 4)** is a database grant, not application code:
`scripts/db_grants.sql` gives `halaqtna_api` `SELECT, INSERT` and never `UPDATE` or `DELETE` on
`audit_log` or `xp_ledger`. The grant host is substituted per environment (`127.0.0.1` locally,
`%` under Docker Compose) and `scripts/db_setup.sh` verifies the result and fails the setup if
either privilege is present. The API therefore serves traffic as `halaqtna_api`, never as
`halaqtna_admin` — pointing it at the admin account would silently void the guarantee.

---

## 7. NFR9 — measured line coverage

**NFR9 is met.** Measured with pcov 1.0.12 on PHP 8.3.33, 2026-09-19:

```
php -d pcov.enabled=1 -d pcov.directory=app vendor/bin/phpunit --coverage-text
```

| | Result |
|---|---|
| Tests | 96 passing, 512 assertions |
| **Lines** | **92.78% (578 / 623)** |
| Methods | 90.08% (109 / 121) |

Per backend module, which is what NFR9 actually asks for — **every module is at or above the
70% threshold**:

| Module | Lines | | Module | Lines |
|---|---|---|---|---|
| `SessionController` | 100% | | `AuthRbacService` | 96.55% |
| `ReportService` | 100% | | `CircleController` | 92.31% |
| `AuditLogger` | 100% | | `MlClient` | 85.71% |
| `StaffController` | 100% | | `ShareController` | 82.26% |
| `AuditController` | 100% | | `AuthController` | 75.00% |
| `JwtAuthenticate` | 100% | | `GamificationEngine` | 71.93% |
| `StudentController` | 98.68% | | | |
| `AnalyticsEngine` | 97.18% | | | |

The figure is a **measurement, not a target restated**. Reproduce it with the command above;
`--min=70` makes the threshold fail the build rather than being checked by eye.

**How it was reached.** The I1 RBAC suite alone gave 74.44% overall but left four modules short,
exactly as §9 warns: `ReportService` at 2.44% (FR14/FR15 had no test at all), `MlClient` at
47.62%, `CircleController` at 47.69% and `StudentController` at 63.16%. Three suites were added
to close them — `ReportingTest` (FR14/FR15, including that the Report Service is the only writer
to file storage), `PredictionTest` (FR10 both sides of the internal HTTP boundary, and the UC13
fallback) and `AdministrationTest` (FR19/FR20, FR3, and the UC19–UC23 student reads).

One dead file was removed rather than tested: `app/Http/Middleware/RequireRole.php` was
registered as a `role:` alias that no route ever used. Every authorization decision already goes
through `AuthRbacService` from the controller that needs it, because most checks depend on the
resource (*this* circle, *this* student) and a route alias cannot express that. Rule 5 is
unaffected — the decisions were never in the middleware.

Three decisions had stayed in controllers all the same: which staff account each administrator
may manage (`StaffController`), and the System Administrator's reach to a circle as a record
(`CircleController::show`, and placing staff in a circle). They now live in the service as
`requireStaffManagement` and `requireCircleRecordAccess`, with the same messages and status
codes. `RbacTest::test_every_403_is_decided_by_the_auth_rbac_service` fails if a 403 is raised
anywhere else in `app/`.

---

## 8. Two defects the test suite could not have found

Both were found by **running the assembled system**, not by testing it, and both are worth a
sentence in the evaluation chapter as evidence for why a deployment rehearsal is part of P9.

### 8.1 The login endpoints were dead on a fresh deployment

`CACHE_STORE=database` backs the §5.1 rate limiter, but no migration created the `cache` table.
The first request to `POST /api/auth/login` or `/api/auth/student-login` returned **500**, so
FR1 and FR2 were both unreachable on any newly provisioned database.

The suite could not see it: `phpunit.xml` sets `CACHE_STORE=array`, which needs no table. Every
one of the rate-limiting tests passed against a store that does not exist in production. Fixed by
the migration in §1 item 7, plus a test that asserts the tables exist **and** that the `database`
store round-trips a value — written deliberately against the driver the suite does *not* use.

**The lesson for the report:** a test environment that differs from the deployment environment
can only prove things about the test environment. Where they differ, assert the difference.

### 8.2 A `#` in an environment value silently truncated the administrator password

`SYS_ADMIN_PASSWORD=Admin#2026` in `api/.env`. Unquoted, dotenv reads `#` as the start of a
comment, so the seeded value was **`Admin`** — a five-character password on the System
Administrator account, the one role that can reach every circle and the audit trail.

Nothing failed loudly. The seeder ran, the account existed, and `bcrypt` hashed the truncated
string perfectly happily; the only symptom was that the documented password did not work. Fixed by
quoting the value and warning about it in all three env templates.

**The lesson for the report:** silent truncation of a secret is worse than a crash. A credential
that is weaker than it looks gives false assurance, and NFR3 ("bcrypt hashes; signed JWTs") is
satisfied on paper while the actual protection is five characters.

---

## 9. Second review round — role boundary, plain language, Arabic PDF

A walkthrough of the working system produced a second set of changes. The full Arabic
analysis, mapping each one to the requirement it touches, is in
`docs/مطابقة-التعديلات-للتقرير.md`; this section is the English summary for the report.

### 9.1 Three places where the code was wider than the report

| # | What the code did | What the report says | Fix |
|---|---|---|---|
| 1 | A System Administrator could read every circle's roster, every student's metrics and every circle report (`scopeCircleId` returned `null` for the role). | Table 1.1 gives that role circles, circle administrators, system settings and the audit trail. FR19 says the same. Rosters, students and performance data are FR20 and FR14 — the Circle Administrator's. | `requireCircleAccess` now refuses `SYS_ADMIN` outright, and `requireDeploymentAdmin` carries FR19. The two remits are disjoint rather than nested. Pinned by `RbacTest::test_sys_admin_manages_circles_and_supervisors_but_never_circle_data`. |
| 2 | `StudentController::store` accepted `TEACHER`. | FR20 gives student creation to the Circle Administrator. Table 1.1's teacher row does not mention it. | Restricted to `CIRCLE_ADMIN`. A teacher who also supervises the circle signs in with that role; the grant follows the role, not the person. |
| 3 | The Arabic PDF was produced by DomPDF, which performs no Arabic shaping and no bidi reordering — every Arabic report came out as isolated letters running left to right. | NFR6: every string exists in both languages and no untranslated string reaches production. FR14, FR15. | Replaced with mPDF, which joins the letters, applies the bidi algorithm and embeds XB Riyaz. `ArabicPdfTest` asserts the embedded composite font rather than a `%PDF-` header — the old header check passed on the broken output, which is how the defect survived. |

### 9.2 Additive schema changes (Figure 4.7)

| Column | Why | Report impact |
|---|---|---|
| `staff_user.phone`, `staff_user.address` | FR20: the Circle Administrator records a teacher's full contact details at registration. | Add to Figure 4.7; note under FR20. Both describe the staff user only — 3NF unaffected. |
| `student.guardian_phone`, `student.address`, `student.age` | `guardian_phone` is what makes FR15 deliverable: the teacher hands the exported report to the parent over WhatsApp. The parent still has no account and stays outside the boundary of Figure 1.1. | Add to Figure 4.7; note `guardian_phone` under FR15. |
| `student.access_code_issued_at` | Supports "one memorable code per month" (FR3). The code stays single-purpose and revocable (NFR3); this only records when it was last rotated so the UI can show a validity date instead of inviting a fresh code at every visit. | Note under FR3. |

### 9.3 Vocabulary changes — presentation only

FR7–FR9 still compute Mastery, momentum, precision, consistency and review depth with the
formulas of Table 3.4, and those names are unchanged in the API, the schema and this report.
What changed is the label a user reads and the one-line explanation under it (`ReportWords`
for the PDFs, the locale files for the clients). FR11's four independent rankings are intact.

Removed from user-facing screens, not from the system: the weighted error load `E(s)`,
`d_max`, `α`, the per-error-type weights, the prediction `model_version`, and raw enum codes
such as `PAGES_TOTAL`. Each session row now shows the count of notes and an accuracy
percentage, both derived from the same formulas.

**English was not removed.** FR17, O6 and NFR6 require both languages. What was fixed is
English leaking into the Arabic interface.

### 9.4 Attendance, session type and the recitation range

| Change | Report position | Status |
|---|---|---|
| Attendance taken on its own screen for the whole circle (`GET`/`POST /api/attendance`) | FR4 requires an attendance status per student per session; it does not say where. Separating it serves NFR5 — recording an absence no longer means opening a full recitation form. | Compliant |
| "Late" removed from the register | Table 4.1 lists `attendance_status in (P, A, L, E)`. **The column is unchanged and still accepts all four**, so legacy rows display correctly; only the UI stopped offering it. Every teacher interviewed treated a late arrival as present, and no formula in the report distinguished them (`consistency` counts P and L alike). | Implementation decision; note against Table 4.1 |
| `MIXED` removed from `session_type` | `session_type` is not in the CPIT-498 report at all — it is the I2 decision recorded in §1 item 1 above. | Moves the code back toward the report |
| Surah chosen by name | §4.7 requires the range in four numeric columns for 1NF. **Storage is unchanged**; only the input control did. The server now also bounds the ayah by the Surah actually chosen, which tightens validation rather than relaxing it. | Compliant |

### 9.5 Additions that need a line in the report

1. **Teacher self-service** (`/api/me/profile`, `/api/me/password`) — no FR covers it.
   Proposed as **FR22** under M1. The edit lands on the same `staff_user` row the Circle
   Administrator reads, so there is no second copy of a teacher's profile, and every change
   writes an audit row (FR18). Role, circle and `is_active` stay with FR19/FR20.
2. **The guardian's PDF behind the share token** (`GET /p/{token}/report.pdf`) — §2.13 limits
   the public card to minimum data. The full report is what FR15 already authorises the
   teacher to hand a parent; the link is the delivery. All §2.13 controls are kept: expiry,
   revocation, flat 404 for unknown or retired tokens, and an audit row per download.
   **WhatsApp is the only way a report reaches a guardian.** The separate "share with the
   guardian" panel — which showed the same link for copying, opening and revoking — was
   removed: two buttons doing one job confused teachers, and the link is a delivery mechanism
   under the message, not something to manage by hand. Revocation stays reachable without a
   revoke button because every send issues a fresh link, and issuing one retires the previous
   one (one live link per student): a report sent to a wrong number dies the moment the
   teacher corrects the number and sends again. The guardian number is checked *before* a
   link is issued, so a send that could never go out does not retire a link still in use.
3. **Access code length: 8 → 6** (three letters, three digits). NFR3's requirements —
   single-purpose, revocable — both hold, and the report states no length. The trade must be
   stated explicitly: 21³ × 8³ ≈ 4.7 million combinations (the alphabet leaves out the
   lookalikes I, O, Q, S, Z, 0 and 1), held by the NFR3a throttles (five failures
   then a fifteen-minute lockout; 100 attempts per hour per IP), granting nothing but one
   student's own read-only dashboard (FR16). The eight-character codes were being regenerated
   at almost every sign-in because nobody could retain them, which defeated FR2 in practice.
4. **The progress trend chart.** No new coefficient was introduced, deliberately: the bars are
   weekly pages (FR8's raw input) and the line is the §3.3 Mastery formula evaluated at the
   end of each week. A new weighting would have needed its own row in Table 3.4 and its own
   justification. The verbal direction compares the last four weeks with the previous four and
   reports "steady" unless the change exceeds three points of level or a quarter page a week.
5. **XP correction entries.** Editing or deleting a session posts a compensating `ADJUST` row
   rather than rewriting `xp_ledger`, which Table 4.1 makes insert-only. Deletion previously
   left the points behind, because `xp_ledger.session_id` is `SET NULL` on delete.

---

## 10. Third review round — a full audit of the code

A file-by-file review of the API, both clients, the ML service and the deployment files.
Every backend defect below is pinned by a test in `api/tests/Feature/HardeningTest.php` (or
`DataIntegrityTest`), and each of those tests was run against the code **before** the fix to
confirm that it fails there. None of these changes alters a formula, a requirement or the
schema; most of them are the code being brought back in line with what the report already says.

### 10.1 Security (NFR3, NFR3a, FR21)

| # | Defect | Fix |
|---|---|---|
| 1 | **Revoking a credential did not revoke its tokens.** Rotating a leaked access code, or changing a password, left every token already issued valid for its full 12 hours. NFR3 calls the code "revocable"; in practice it was not. | Each token carries a keyed fingerprint of the credential it was issued against (the password hash or the access code). A password change, a supervisor's reset or a code rotation signs out every device at once. The device that changed its own password receives a fresh token. |
| 2 | **Behind nginx every request came from one address.** Laravel trusted no proxy, so it saw the nginx container as the client: five wrong codes from anyone locked **every** student out for fifteen minutes, and share links were built as `http://` — the parent's first request carried the token in clear text. | `TRUSTED_PROXIES` (set to `*` under Compose, where the API is unreachable except through nginx), and nginx now **overwrites** `X-Forwarded-For` rather than appending to it, so a client cannot choose its own IP. |
| 3 | **No limit on password spraying.** Staff sign-in was throttled per email + IP only, so one address could try five passwords against every account in turn. | The same 100-per-hour-per-IP ceiling students already had now applies to staff sign-in too. §4 above should read "a secondary limit of 100 failed attempts per hour per IP on **both** endpoints". |
| 4 | Sign-in response time revealed whether an email belonged to a staff member (no bcrypt round for an unknown email or a suspended account). | The hash is always checked, against a dummy hash when the email is unknown. |
| 5 | A share link could be issued for any number of days (`days=36500`). | `days` is 1–30; §2.13's thirty days is now a ceiling, not only a default. |
| 6 | The student's own report (and the guardian's PDF) serialised the full teacher records — email, phone, home address. | Teachers are listed by name only. |
| 7 | `JWT_SECRET`, the ML address and the seeded admin were read with `env()` at run time, which returns `null` once `config:cache` is used. An empty or short secret surfaced as an opaque 500. | All read through `config/halaqtna.php`; a secret under 32 characters fails with a message saying so. |
| 8 | Passwords set by an administrator could be 6 characters; self-service required 8. | One rule everywhere: 8–72 characters (bcrypt ignores anything past 72 bytes). |

### 10.2 Deployment (rule 4, rule 6)

| # | Defect | Fix |
|---|---|---|
| 1 | **Sign-in was dead on MySQL.** `scripts/db_grants.sql` granted `halaqtna_api` nothing on the `cache` and `cache_locks` tables that the rate limiter uses, so every login failed with *SELECT command denied* — the §8.1 defect again, on the least-privilege deployment this time. SQLite has no grants, which is why the suite never saw it. | Grants added, and a test now checks that **every** migrated table has a grant line. |
| 2 | The `api` container ran `migrate` at start-up as `halaqtna_api`, which cannot create tables — so on a fresh stack the container exited, and the documented `DB_HOST=db bash scripts/db_setup.sh` could not reach the unpublished `db` service from the host at all. | The container only serves. `scripts/docker_setup.sh` migrates as `halaqtna_admin` in a one-off container, applies the grants through the `db` container's client, seeds and verifies the append-only guarantee. |
| 3 | `scripts/db_setup.sh` ran `migrate:fresh` — run against a live database it would erase every student's history. | Plain `migrate` by default; `FRESH=1` to reset. |
| 4 | No `.dockerignore`: a developer's `api/.env`, local SQLite file and `vendor/` were copied into the image. | `.dockerignore` for `api/` and `ml/`. |
| 5 | nginx sent no security headers. | HSTS, `nosniff`, `X-Frame-Options: DENY`, a referrer policy and a permissions policy on every response. |
| 6 | Every PDF export — including every tap on a guardian's public link — wrote a new file that was never deleted. | One stored copy per report and language, overwritten; the response is served from memory. |

### 10.3 Correctness (FR4, FR5, FR7–FR9, FR12, FR13)

| # | Defect | Fix |
|---|---|---|
| 1 | **XP depended on the order of register and recitation.** The register awarded nothing for attending, a later correction of the same row did; and re-marking a student absent after a recitation left the page XP in place. | One routine brings a session's ledger in line with the session as it stands, from every path (register, recitation, correction). The first award keeps its own reason; later differences are one `ADJUST` entry — the append-only rule is unchanged. |
| 2 | An absence could keep a passage, pages and notes (and the SPA's editor wrote "Al-Fatihah 1" onto rows that had none). | An absence carries none of them, whichever screen records it. |
| 3 | Sessions could be dated in the future, creating weeks that have not happened in every weekly figure. | `session_date` must be today or earlier. |
| 4 | "The last eight sessions" (Mastery, §3.3; consistency, §3.6) were chosen by insertion order, so a register typed in late for last month counted as the most recent. | Chosen by date. The §3.3 worked examples still return 87.8 / 75.0 / 93.0. |
| 5 | A `d_max` of 0 saved in UC3 divided by zero in every Mastery figure; alpha and the XP rates were unbounded. | Each setting has a range; unknown keys are refused. |
| 6 | The register awarded no attendance badges (FR12). | Badges are evaluated after the register is saved. |
| 7 | Unique and foreign-key violations were recognised by MySQL's wording only, so on SQLite (the demo path) they were 500s; a 404 named the internal model class. | Driver-independent handling; a plain "Not found". |
| 8 | A refusal from the forecast evaluation ("dataset too small", §9's honest answer) reached the screen as "Something went wrong". | The ML service's reason is passed through. |
| 9 | The demo seed contained ayah ranges past the end of the Surah, which the API itself refuses. | Bounded by the Surah's length. |
| 10 | Every plain read of a forecast was answered `stale: true`, so the UC13 "could not update the forecast" warning appeared on every student page while the service was running normally. Found by running the assembled system, like §8. | `stale` now means what UC13 says: the last attempt to update this student's forecast failed. The flag is set when the service cannot be reached and cleared by the next forecast that succeeds. |

### 10.4 Clients

- **Offline queue (UC10 5a), web and mobile.** A session was dropped on *any* server answer — so a teacher whose token had expired while offline lost every queued session to a 401 — and a session queued while a sync was running could be overwritten. Sessions now stay queued on 401/408/429/5xx, only one sync runs at a time, and the queue is re-read before it is written. On the phone, the queue also no longer syncs before the saved sign-in has been read back.
- **Dates.** "Today" was the UTC date, which in Jeddah is still yesterday until 03:00. Both clients now use the local date.
- **Renewing an access code asks first**, because it signs the student out everywhere.
- **The System Administrator can reach My Account** (FR22) to change the seeded password.
- **Clean-up.** 46 unused UI scaffolding components (with their hook, helper and generator config) and 52 unused packages were removed from the web client; two dependencies with published high-severity advisories were upgraded (`npm audit`: 0); ESLint is configured and clean; the locale check now also fails when a client uses a key that exists in neither language.

---

## 11. Fourth review round — the academic supervisor's feedback (Dr. Ahmad Tayeb)

Three requests from the supervisor's review of the running system. None changes a formula, a
requirement's scope or the schema: no table or column was added, and every new figure is
computed on read (rule 3). Authorization is unchanged — every endpoint touched still decides
access through `AuthRbacService` (rule 5). Each new string exists in Arabic and English (NFR6).

### 11.1 The Circle Supervisor's and the teacher's views (FR14, FR20)

| Change | Requirement touched | Position |
|---|---|---|
| **No zeros for a student nobody has recorded yet.** Where `sessions_count = 0`, the dashboard table, the circle report table and the roster show a "جديد / New" badge and a dash per figure instead of `0`, `0%` and `0.00`; the staff performance page shows a one-line notice and dashes. A student with sessions keeps every real zero. The Mastery gauge no longer draws a red dot for "no score yet". | FR14, FR20 | Presentation only. The roster gains `sessions_count` (`withCount`, computed on read) so it can tell the two apart. |
| **Averages leave out students with nothing recorded.** Found while checking the change in the running app: enrolling one student dropped the circle's average attendance from 88.1% to 78.3%, because a student with no register counted as 0% attendance — while the average level already skipped them (Mastery is null). The dashboard's average attendance and the circle report's averages are now taken over students with at least one recorded session, and an average over nothing is `null` (a dash), not `0`. | FR14 | Correction. Pinned by `DashboardSummaryTest`. The per-student formulas are untouched. |
| **Weekly attendance chart** on both dashboards: for each of the last eight weeks, the share of register rows marked present (late counts as present, as in `attendanceRate`), with a week that has no register left empty rather than shown as 0%. Served as `weekly_attendance` by `GET /api/circles/{id}/dashboard`, scoped exactly like the rest of that payload — a teacher's bars count only their own students, and suspended students count for nobody. | FR14, FR16 | Addition (a view of FR4 data). |
| **Students by level** on both dashboards: how many active students sit in each Mastery band. The buckets are the existing bands (`MasteryBand` on the server, `lib/mastery.js` in the clients, the `band_*` words) — no new grouping or threshold was introduced, so the chart and the band chip beside each student cannot disagree. | FR14 | Addition (a view of FR7). |

The charts use no library — plain Tailwind markup in `frontend/src/components/SummaryCharts.jsx`.
Each value is also reachable without colour: every band row carries its word and count, the
attendance chart has a hover/focus readout and a screen-reader table.

**One constant to note against rule 8.** The chart's eight-week window is
`ReportService::SUMMARY_WEEKS`, chosen to match the eight weeks `trendDirection()` already
compares (four against four). It is a display window, not a calibrated coefficient, and is kept
in code beside the window it mirrors. If the report reads rule 8 as covering display windows
too, it moves to `system_setting` like the paces in §11.3.

### 11.2 The student's Juz map (FR16) — a demo prototype

- **The 30 Juz are tiles the student taps.** A completed Juz is gold with a crown, the current
  one carries the circle's green, a "you are here" pin and its progress bar, and the rest are
  locked. The page opens with the number of Juz completed, the current Juz's progress and the
  next goal. Tile status is unchanged: the API still derives it from `current_juz`.
- **Tapping a Juz lists its Surahs** with the ayahs of each that fall inside that Juz. The
  division (`JUZ_STARTS`, the standard thirty parts of the Madani mushaf) sits beside the
  existing Surah list in `frontend/src/lib/surahs.js` and reuses its names and ayah counts; it
  places all 6,236 ayahs in exactly one Juz. Each Surah is **mastered** (gold), **in progress**
  or **locked**: a Juz before the current one is mastered throughout and one after it is locked;
  inside the current Juz a Surah is mastered when the passages the teacher recorded cover all
  of its ayahs there, in progress when they cover some, and if none has been started the first
  Surah not yet mastered is marked as the current step. Computed in the browser from the
  student's own sessions, never stored.
- **"استمع للنموذج" (listen to the model recitation) is a demo.** It opens a player that streams
  the whole Surah from the public quranicaudio.com archive (Mishary Rashid Alafasy), and the
  screen says so. An HTML5 audio player was chosen over a YouTube embed: one file per Surah, no
  iframe, no third-party scripts or cookies. It still means the student's browser loads
  third-party content. `docker/nginx` sets no Content-Security-Policy today — only
  `X-Frame-Options: DENY` (which governs who may frame *our* pages) and a `Permissions-Policy`
  that disables camera, microphone and geolocation — so nothing blocks it; if a CSP is added it
  needs `media-src https://download.quranicaudio.com`. The URL lives in one file,
  `frontend/src/lib/recitation.js`. **Not part of the approved requirements:** present it as a
  prototype, and replace it with self-hosted recordings or remove it before a real deployment.

### 11.3 Forecast clarity and assumptions (FR10, UC13)

- **The caveat** under the expected date, in the supervisor's words: *"ملاحظة: هذا التوقع مبدئي
  ويعتمد على البيانات المسجلة، وتزداد دقته كلما زادت جلسات التسميع (يوصى بـ 4 جلسات على
  الأقل)."* The 4 is not typed into the sentence: it is `forecast_min_sessions` in
  `system_setting` (rule 8), and a student below it is flagged on the card.
- **The assumptions — decision: request parameters the API and the ML service honour, not a
  client-side what-if.** A calculation in the browser would have been a second forecasting
  formula outside FR10's ML path. Instead `GET /api/students/{id}/prediction` accepts
  `scope_from` / `scope_to` (Juz 1–30) and `pace` (`recorded`, `new`, `review`, `fast`):
  - the scope becomes `remaining_pages`, read the way the journey map reads progress (Juz before
    the current one complete, the current one `pages_in_current_juz` along). The current-Juz
    scope reproduces exactly the remaining pages the stored forecast is made from;
  - a baseline pace replaces the recorded momentum in the same `/forecast` call;
  - **nothing is stored:** no `prediction` row (that history holds only forecasts made from what
    was recorded, §2.9) and no change to the UC13 staleness flag — a what-if that fails is not a
    failed update;
  - **when the ML service is unreachable** the answer falls back to the naïve baseline of the
    NFR10 protocol (§5: remaining pages ÷ pages per week) and is labelled `source: "estimate"`
    on screen, so an estimate is never shown as the model's forecast. With no recorded pace and
    no model there is no date at all, rather than an invented one.
- **The baseline paces are provisional constants in `system_setting`** (§2): `pace_new` = 1,
  `pace_review` = 5 (the two values the supervisor named) and `pace_fast` = 10 — the third is
  *our* provisional choice (two pages a day, five days a week), not a figure from the review.
  Each has a validated range (UC3) and is editable on the System settings page.
- **Who sees what.** Students see the caveat and the scope (current Juz, whole Quran, or a range
  such as Juz 8 to 10). The pace selector is shown to teachers and the Circle Supervisor, as the
  review asked. The API accepts `pace` from anyone who may already read that forecast, because
  it changes nothing stored; the access check is the existing `requireStudentAccess`.
- **No accuracy claim.** NFR10 is untouched and still unmeasured on real data (§5). No scenario
  figure may be presented as a measured result.

### 11.4 Tests

`ForecastAssumptionsTest` (8 tests) pins that a scenario goes to the ML service with the scope's
pages and the stored pace, writes no prediction row and leaves the staleness flag alone, falls
back to a labelled estimate, gives no date without a pace, refuses invalid scopes, keeps the
FR16 boundary, and that the paces are range-checked settings. `DashboardSummaryTest` (5 tests)
pins the weekly attendance series (window, null weeks, present/absent/excused, teacher scope,
suspended students), the averages that leave out new students, the `null` averages, and the
roster's `sessions_count`.

Run on this branch, PHP 8.3.33, 2026-10-18: `php artisan test` — **158 passed (1069 assertions)**,
against 145 passed (966) on `main` before the change. `node scripts/check_locales.js`: parity
OK, 367 keys in each language. `npm run lint` clean; `npm run build` clean. Checked by hand in the
running demo (`scripts/dev_up.sh`) as supervisor, teacher and student: Arabic (RTL) at desktop
width and at 375 px, English at 375 px, and dark mode at 375 px. The live ML forecast was not exercised — the demo
path does not start the ML container — so the `source: "model"` branch of a scenario is covered
by the tests only.

## 12. Visual redesign of the web client

The project owner judged the web client's look generic — glass panels, gradients, staggered
fade-ins, a stock photograph — and asked for a complete redesign. This is presentation only:
no endpoint, query, formula, requirement or table changed, every screen keeps its `data-testid`
hooks, and the mobile client is untouched apart from the two new shared strings.

| Change | Where | Position |
|---|---|---|
| **Theme.** Paper and ink surfaces separated by hairline rules instead of blurred glass and drop shadows; lapis as the one action colour; illumination gold kept for what a student has completed (a Juz, a Surah, a badge, XP). Success, warning and danger are theme tokens, and dark mode has its own steps rather than an inverted copy. | `frontend/src/index.css`, `frontend/tailwind.config.js` | Presentation. |
| **Type.** IBM Plex Sans Arabic for the interface (its Arabic and Latin share one design), Noto Naskh Arabic / IBM Plex Serif for headings, Amiri for Quranic text, IBM Plex Mono for access codes. Replaces Cairo, Plus Jakarta Sans and JetBrains Mono; the fonts still come from Google Fonts, so no new external origin. | `frontend/index.html` | Presentation. |
| **Mark.** The rub el hizb star — the sign the Mushaf prints at each quarter of a hizb — as the logo and favicon, and as a lattice behind the sign-in panel. Replaces the letter tile and the Unsplash photograph, so the sign-in page no longer loads a third-party image. | `frontend/src/components/Brand.jsx`, `frontend/public/favicon.svg` | Presentation. |
| **Figures.** The rows of separate metric cards become one ruled frame. Mastery is drawn on a 0–100 scale cut at the band floors, which `lib/mastery.js` now exports (`BAND_FLOORS`) so the scale and the band word use the same thresholds as `MasteryBand` on the server (90 / 75 / 50). | `ui-kit.jsx`, `lib/mastery.js` | Presentation of FR7. |
| **Progress chart.** The level line and the weekly page bars shared one frame although they are two scales (a 0–100 score and a page count). They are now two strips on one time axis, with a hover/focus readout and a screen-reader table. | `ui-kit.jsx` (`TrendChart`) | Presentation of FR8. |
| **Band colours.** The fills for the Mastery bands were checked with the dataviz palette validator against the card surface in each mode (lightness band, chroma floor, colour-blind and normal-vision separation): light `#16754A #62AE72 #D98E1E #BF3B2B`, dark `#22A58C #357A2E #C2852A #B8433A`. Every bar is also labelled with its word and count. | `index.css` (`--band-*`) | Presentation of FR14. |
| **Dates.** The forecast and badge dates are written out ("12 March 2027", Western digits as elsewhere), with the ISO date kept as a tooltip. | `lib/dates.js` (`longDate`) | Presentation of FR10. |
| **Motion.** Staggered rise animations, pulsing rings and hover lifts removed; a small script in `index.html` applies the saved theme and direction before the first paint, so a dark or English page no longer flashes light or right-to-left on reload. | `index.html` | Presentation. |

New strings: `close` (the dialog's close button) and `verse_ref` (the reference under the verse
on the sign-in panel), in Arabic and English.

Checked on `feat/redesign`, 2026-10-31: `npm run lint` clean, `npm run build` clean,
`node scripts/check_locales.js` parity OK with 369 keys in each language, the offline-queue
check 9/9. `php artisan test` was not re-run: nothing under `api/` changed. Checked by hand in the
running demo (`scripts/dev_up.sh`): Arabic at 1280 px as supervisor, teacher, student and system
administrator; Arabic at 375 px (sign-in, overview, student page, Juz map) with no horizontal
overflow; dark mode at 375 px and 1280 px; English at 1280 px.

## 13. Fifth review round — the supervisor's further notes

Seven notes from Dr. Ahmad Tayeb's later review. Notes 5 (Discord follow-up) and 6 (pilot study)
are work for the team, not the code. No table, column or formula changed; every new figure is
computed on read (rule 3), and every new string exists in both languages (NFR6).

### 13.1 Note 1 — no zeros (already done in §11.1, one gap closed)

The session history still printed `0` pages and `0` mistakes on absences and clean sessions.
They are now dashes, as everywhere else.

### 13.2 Note 2 — quick charts (FR14)

| Chart | Where | Reads |
|---|---|---|
| **Attendance, one bar a day** for the last 7 days, beside the eight-week view of §11.1 behind a switch | Both dashboards | `daily_attendance`, same rule as `weekly_attendance`; a day with nothing marked is `null`, not 0% |
| **Donut of mistakes by kind** | Both dashboards (`error_types`) and a student's page | Count of `session_error` rows; scoped to the teacher's own students (FR16) |
| **Level over the last 8 sessions** | A line in each dashboard row, a larger one on a student's page | `session_levels`: the §3.3 Mastery evaluated after each recited session; no new formula |

The colour of each kind of mistake is fixed, and the order keeps red and amber apart. Palette
validator, both modes: pass, with one protan pair at ΔE 7.9, which the rule allows because every
slice is also named with its count in the legend.

### 13.3 Note 4 — what a forecast covers and assumes (FR10)

- **Scope note**, under the date: the forecast covers completing the student's current Juz only,
  not the whole Quran, with the Juz named. It replaces the general caveat of §11.3.
- **Early-estimate warning** below `forecast_min_sessions` *attended* sessions. The default moves
  from 4 to **6**, the figure in this review; §11.3 recorded 4 from the earlier one. It remains a
  provisional setting, editable on the System settings page, and an existing database keeps its
  stored value until it is changed there.
- **"Model assumptions" box**, always visible, in the student's own figures: scope and pages left;
  commitment (attendance share and sessions a week so far); pace; and what the model cannot know.
  Served as part of `assumptions` on `GET /students/{id}/prediction`, and printed in the student
  PDF. The what-if panel of §11.3 stays underneath it, and answers "what if the student had
  already memorised five Juz?" through its range of Juz.
- **A capped forecast is no longer printed as a date.** An ETA at the service's 3650-day cap means
  no measurable pace, and is now shown as "more sessions are needed".

**A limitation to state at the defence.** The model's pace counts all recorded pages, review
included (`pages_memorized`), while the remaining pages of a Juz count new pages only. So the
forecast assumes the student's share of review stays as it has been, and it is optimistic for a
student who reviews a lot. The box says so. Changing it would change the §3.9 calculation, so it
is reported here, not altered.

### 13.4 Note 3 — the Juz map as a trail (FR16, demo)

The 30 tiles of §11.2 become a winding trail of stages ending in a trophy, opening on the current
stage; progress so far is drawn in gold. Tapping a stage opens its Surahs as before. A Surah now
earns its star in **any** Juz whose ayahs the recorded passages cover, not only the current one,
so a student who began with An-Naba sees stars in Juz 30 while their current Juz is an earlier
one. The stage shows the count (`3/37`). Beside the audio there is a link to the Surah on
Quran.com, to follow the text during the recitation, labelled and limited as in §11.2.
`php artisan db:seed --class=JuzMapDemoSeeder` gives the first demo student three complete Surahs;
it refuses to run in production, and those rows back no reported figure.

### 13.5 Note 7 — the learning curve for the ML chapter

`ml/learning_curve.py` measures forecast error against the number of sessions recorded. For each
cutoff N, a forecast made from a student's first N sessions is compared with the pace the student
then actually kept. The student being forecast is never in the training data (leave one student
out), and a point resting on fewer than 3 students is dropped and listed.

    ML_DATABASE_URL=... python learning_curve.py --data-source pilot

It writes a JSON report and an SVG figure to `ml/reports/`. Unless `--data-source pilot` is
passed, the figure is stamped **DEMO DATA — NOT A RESULT**.

**No curve for the report exists yet.** The ±30 → ±7 days in the supervisor's note illustrates the
expected shape; it is neither a target nor a finding. The only run so far is on the synthetic demo
data, which backs no claim and did not fall steadily, so it is not reproduced here. At three
sessions a week, a point at 20 sessions needs about nine weeks of history for at least three
students, so a one-week pilot cannot produce this figure on its own.

### 13.6 Tests

`PredictionTest` (scope and assumptions, the threshold, the capped forecast) and
`DashboardSummaryTest` (daily attendance, mistake counts, teacher scope, session levels, the PDF
in both languages) were extended; `ml/test_learning_curve.py` (6 tests) and
`scripts/check_juz_map.mjs` (5 tests, `npm run check:juz`) are new.

Run on this branch, PHP 8.3.33, 2026-11-04: `php artisan test` — **165 passed (1152 assertions)**.
`node scripts/check_locales.js`: parity OK, 389 keys in each language. `npm run lint` clean;
`npm run build` clean. Checked by hand in the running app with the ML service up: the supervisor
dashboard and a student's page in Arabic at 1280 px, the trail and the Surah list as a student at
1280 px, the trail at 375 px with no horizontal overflow, and the early-estimate warning on a
student with one session. **Not checked by eye:** the printed PDF (the tests confirm it renders in
both languages, not how it looks), the learning-curve figure, dark mode and English for the new
charts, the audio actually playing (the file answers 200 with `audio/mpeg`), and the change to the
phone app, which has no test run behind it.

## 14. Before the committee — forgotten passwords, card layout, design polish, code cleanup

Three requests from the team ahead of the defence, plus the supervisor's note on the card
layout. No endpoint, formula, requirement or table changed; `php artisan test` passes unchanged.

### 14.1 "Forgot your password?" (FR19, FR20)

| Change | Requirement touched | Position |
|---|---|---|
| A **"Forgot your password?"** link under the password field on the staff sign-in page. The dialog asks who is signing in. A **Circle Supervisor** gets one WhatsApp button per member of the Halaqtna team; the chat opens with the message already written, and with the e-mail typed in the form if there is one. A **teacher** is told to ask the supervisor of their circle. | FR19, FR20 | Addition. No self-service reset: the existing paths are used — a System Administrator sets a supervisor's password (Circle supervisors page) and a supervisor sets a teacher's (Teachers & students page). The page cannot know who is asking before sign-in, so it never looks up or reveals a supervisor's number. |

The team's numbers are in one file, `frontend/src/lib/support.js`. Students are not covered:
they sign in with an access code, which their teacher or supervisor reissues.

### 14.2 Cards that line up (the supervisor's note)

| Change | Where | Position |
|---|---|---|
| Cards side by side now share one height: the grids no longer pin cards to the top, and a card fills its row. A chart sits in the middle of its card's height; the progress chart's level strip grows with the card; the forecast card keeps its "what if" row at the foot. | `Panel` in `ui-kit.jsx`; the dashboards and the student page | Presentation. |
| The recognition board uses the full width, with a bar on each row showing that student's value against the leader's. The points history on the badges page is a full-width table. | `Leaderboard.jsx`, `Badges.jsx` | Presentation of FR11 and FR13. |

### 14.3 Design polish

Rounder corners (12 px cards) and a soft shadow on cards; a tinted icon at the head of each card
and figure; the gold star before each page title; a lapis tint on the current page in the
sidebar; a faint lapis light across the top of each page. Same colours, type and mark as §12.

### 14.4 Code cleanup

- **Frontend:** Prettier 3.10.1 added as a dev dependency with `npm run format` and
  `npm run format:check` (`frontend/.prettierrc.json`, 120 columns); every `src` file is
  formatted with it. Five names that were exported but only used inside their own file are now
  private. ESLint stays clean.
- **API:** Laravel Pint (already in `vendor/`) applied with its default Laravel preset to
  47 files: braces on every `if`, one statement per line, ordered imports. The densest one-line
  statements were broken into named steps (the session audit entries, the XP and challenge
  responses, the Juz tiles, the report summaries, the actor arrays), and the "needs follow-up"
  rule is now a named method, `ReportService::needsFollowUp()`. Its 60% threshold is unchanged and
  is still written in the code, not in `system_setting`; that was already so before this change.
- The mobile client was not touched.

### 14.5 Checks

Run on `feat/committee-polish`, 2026-12-01: `php artisan test` — **171 passed (1173 assertions)**;
`php vendor/bin/pint --test` passed; `npm run lint`, `npm run build` and `npm run format:check` clean;
`node scripts/check_locales.js` parity OK, 406 keys in each language; offline-queue check 9/9.
Checked by hand in the running demo: the forgot-password dialog (both WhatsApp links carry the
right number and message), the supervisor overview, a student's page as staff and as the student,
the recognition board and the badges page at desktop width in light and dark mode, and the overview
and recognition board at 375 px with no horizontal overflow.

## 15. Password recovery by e-mail (FR1a) — the supervisor's request

Dr. Ahmad Tayeb asked for a forgotten password to be recovered by e-mail inside the system,
in place of the WhatsApp contacts of §14.1, and for the method to be written into the report.
Two gaps had to be closed first: the system accepted any well-formed address without knowing
whether it reaches anyone, and the CPIT-498 report never mentioned recovery at all.

### 15.1 What was built

| Change | Where | Position |
|---|---|---|
| **E-mail confirmation.** `staff_user.email_verified_at` (nullable). On My account the holder asks for a code, which goes to the address saved on the account; typing it back sets the column. A banner on every staff page says the e-mail is not confirmed yet until it is. | `POST /api/me/email/send-code`, `POST /api/me/email/verify`; `EmailVerification.jsx` | New requirement **FR1a**, an extension of FR1 (staff sign-in), numbered like NFR3a so FR21 and FR22 keep their meaning. |
| **Any change of address undoes the confirmation** and voids a pending code, whoever makes it (the holder, the supervisor, a seeder). | `StaffUser::booted()` | Part of FR1a. |
| **Recovery.** "Forgot your password?" opens a dialog that says first, before anything is sent, that the code goes only to the e-mail registered on the account and only if it was confirmed. The holder types the account e-mail, receives a code, and sets a new password with it. | `POST /api/auth/password/forgot`, `POST /api/auth/password/reset`; `ForgotPassword.jsx` | FR1a. The WhatsApp numbers of §14.1 are removed (`lib/support.js` deleted). A teacher or supervisor who never confirmed their e-mail still gets a new password from their administrator (FR19, FR20). |
| **Table `staff_email_code`**: user, purpose (`VERIFY_EMAIL` or `RESET_PASSWORD`), the address the code was sent to, a bcrypt hash of the code, wrong attempts, expiry. One row per account and purpose. | migration `2026_12_01_000005`; `db_grants.sql` | Additive change to Figure 4.7 and Table 4.1. |

### 15.2 The method (what the report states)

1. **Generation:** six digits from `random_int()`, PHP's cryptographically secure generator.
2. **Storage:** only `Hash::make(code)` (bcrypt, as for passwords, NFR3), with the address and an
   expiry 15 minutes ahead. A new request replaces the previous code.
3. **Delivery:** to the stored, confirmed address of the account and to no other. The request
   names an account; it never chooses where the mail goes.
4. **Checking:** accepted once, before expiry, for the address it was sent to, within five wrong
   attempts; the fifth wrong attempt deletes it (a 1 in 200,000 chance per code).
5. **Limits (NFR3a):** one new code a minute and five an hour per account and purpose; ten reset
   requests or ten wrong codes per IP per 15 minutes, then 429.
6. **No disclosure (§5.1):** the reset request answers the same words for any address, and never
   faster than 1.5 s (`RECOVERY_RESPONSE_FLOOR_MS`), so neither the text nor the timing says
   whether an address has an account.
7. **After a reset:** the new password is stored as bcrypt; every existing token stops working
   (the token carries a fingerprint of the old hash); an audit row records the reset, never the password.

A production server whose mailer is still `log` refuses both actions with 503 rather than claim a
code was sent. Students are untouched: they have no e-mail or password (§2.4), and their teacher
reissues their code (FR3).

### 15.3 Checks

`php artisan test`: **186 passed (1326 assertions)**, 15 of them new in `AccountRecoveryTest`
(confirmation, cooldown, change of address, codes only to confirmed addresses, identical answers,
reset and sign-out, one code per account, five wrong attempts, expiry, suspended accounts, IP
throttle, the 503, the e-mail's language). `npm run lint`, `npm run build`, `npm run format:check`
clean; `node scripts/check_locales.js` parity OK, 426 keys. Walked through in the running demo:
the dialog with an unconfirmed address (no mail sent), the banner, confirming on My account,
recovery with the e-mailed code, and sign-in with the new password; the dialog at 375 px in English.

---

## 16. The forecast, reviewed end to end (FR10)

A review of the forecast from the session to the screen, before the pilot data arrives. Three
defects were fixed. No formula of §3 and no constant changed: each fix makes the code match what
the report already says. Two points are left as decisions for the report.

### 16.1 Fixed — the date slid within every week (Table 6.4)

§3.4 momentum is an EWMA of pages per week. The week still running was counted as a whole week,
so a steady student (five pages a week) fell to 0.4 × 1 + 0.6 × 5 = 3.4 pages a week after the
first session of each week. With ten pages left, the date read Monday + 19 days after that session
and Monday + 11 after the fifth: about eight days of drift each week, with nothing changed in the
student. `AnalyticsEngine::momentum` now counts **complete weeks only**; a first week still running
is used as it stands. The same date now holds at Monday + 11 to 13 days through the week.

### 16.2 Fixed — "about N days remaining" never went down

The line showed the stored `eta_days`, counted from the day the forecast was made, so it read the
same figure for as long as no new session came. It is now counted from today to the stored date
(`days_left`). A date that went by with no session to renew it is no longer shown as a date: the
screens, the PDF and the mobile app say the forecast is updated at the next session
(`date_passed`). The guardian card (FR21) showed a capped ETA as a date ten years away and a past
date as an expectation; it now shows "not available yet" for both, as the staff screens already did.

### 16.3 Fixed — the model was trained on other quantities than it is asked about

`ml/training.py` built the features differently from the API: weeks without sessions were skipped
(the API counts them as zero pages), error density was total load ÷ total pages (the API takes the
mean of each session's density), α was fixed at 0.4 (the API reads `system_setting`), and the week
still running was used as a target. All four now follow the API. This matters for P10: the NFR10
evaluation and the learning curve use the same file, so they would have measured a model fed
other numbers than the ones the screens send it. Any evaluation run before this change is not
comparable with one run after it.

### 16.4 For the report to decide

- **No trained model is in service.** Nothing calls `POST /train`, so the server serves
  `baseline-0.1` (§5). Checked on the pilot server on 2 December 2026: `/health` answered
  `{"model_version": "baseline-0.1", "trained": false}`. Its two coefficients, 0.5 (attendance) and 0.15 (error density), are not in
  the table of provisional constants. They should be listed there, or the formula described as
  the stand-in it is. Note too that it counts absence twice: missed sessions already lower the
  weekly pages, and the pace is then multiplied by (0.5 + 0.5 × attendance).
- **Review pages count towards the pace** (§13.3) — unchanged, stated as a limitation.

### 16.5 Checks

`php artisan test`: **191 passed**, 5 new in `ForecastConsistencyTest` (complete weeks, a first
week still running, days left from today, a passed date, the capped date on the guardian card).
`python -m unittest test_training test_learning_curve`: **13 passed**, 7 new in `test_training.py`
(gap weeks, density, attendance, α, the running week in features and in targets). Lint and build clean.
