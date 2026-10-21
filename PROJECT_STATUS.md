# Hotel Management — Project Status

## Repo
C:\xampp\htdocs\hotel_management

## Stack
- PHP 8+, MySQL, XAMPP
- Custom router (includes/router.php, match_route())
- No Composer — plain PHP with custom autoload
- Bootstrap 5 via CDN
- Translations: en / am / om (flat dot-keys, ~644 keys each)

## Completed Phases (git log)
- Phase 13 — check-in workflow                              320d6aa
- Phase 14 — check-out + invoices + translations            291cfe1
- Phase 14 — QA regression test                             a6db408
- Phase 14 — .gitignore for temp scripts                    0ef3eb8
- Phase 15 — InvoiceRepository list + InvoiceService        8232298
- Phase 15 — invoices list view + /invoices route           3eb865c
- Phase 15 — invoice list translations (en/am/om)           6ea8daa
- Phase 15 — QA regression test (104/104)                   64d137e
- Phase 16 — PaymentRepository + PaymentService + Exception b9ff3df
- Phase 16 — payment form + Record Payment button + routes  f27c649
- Phase 16 — payment translations (en/am/om)                f4ed47f
- Phase 16 — QA regression test (72/72)                     2a967d2
- Phase 17 — ServiceRepository + ReservationServiceRepository + ServiceChargeService + ServiceChargeException  4229b82
- Phase 17 — services panel view + 3 routes                 a8a3449
- Phase 17 — service charge translations (en/am/om)         dd4f989
- Phase 17 — QA regression test (84/84)                     4b251b1
- Phase 18 — RefundException + RefundService + refund logic dae0a87
- Phase 18 — payments history table + refund modal + route  d3e723d
- Phase 18 — refund translations (en/am/om)                 c3a9680
- Phase 18 — QA regression test (74/74)                     257c729
- Phase 19 — room_transfers audit table DDL                 0ee3ed5
- Phase 19 — RoomTransferException + RoomTransferRepository + RoomTransferService  b829dff
- Phase 19 — transfer form + Transfer Room button + 2 routes  128f9e0
- Phase 19 — room transfer translations (en/am/om)          32ec154
- Phase 19 — QA regression test (105/105)
- Phase 20 — ReportException + ReportRepository + ReportService  a926c4d
- Phase 20 — reports dashboard view + /reports route             b82b98f
- Phase 20 — report translations (en/am/om)                      e1cb84d
- Phase 20 — QA regression test (140/140)                        72dad85
- Phase 21 — DDL for roles.view + roles.manage permissions      550e3c0
- Phase 21 — UserException and RoleException                    a1f6c60
- Phase 21 — UserRepository: listFiltered, uniqueness, last-admin helpers  ec80a2c
- Phase 21 — RoleRepository: listWithPermissionCounts, findByIdWithPermissionCounts, syncPermissions  e1b0672
- Phase 21 — UserService with last-admin, self-demote, self-disable guards  258a3c5
- Phase 21 — RoleService                                        b7fc5ad
- Phase 21 — views/users/index.php                              89085e5
- Phase 21 — views/users/form.php                               2350697
- Phase 21 — views/roles/index.php                              f8db19c
- Phase 21 — views/roles/matrix.php                             c6c385e
- Phase 21 — public/index.php routes (users, roles)             d2f52e9
- Phase 21 — nav entry for Roles under admin group              7e48f99
- Phase 21 — translations (en/am/om) for users and roles        673ad2f
- Phase 21 — QA: last_admin precedence; document guard order     f50f9f8
- Phase 21 — update PROJECT_STATUS (phase complete)             21b4763
- Phase 22 — DDL for housekeeping.inspect permission            9db647b
- Phase 22 — HousekeepingException                              cb5a8e9
- Phase 22 — HousekeepingTaskRepository: workflow helpers       80b048a
- Phase 22 — HousekeepingService: full task lifecycle           8ec836c
- Phase 22 — checkout & transfer auto-create cleaning tasks     73b4be5
- Phase 22 — views: my_tasks, room_detail                       d75c27e
- Phase 22 — room_card workflow buttons + reject modal in board  24f8b54
- Phase 22 — nav entry for My Tasks                              5a23b68
- Phase 22 — public/index.php routes 10n (housekeeping workflow) 8ecaa5b
- Phase 22 — translations (en/am/om) for housekeeping workflow + nav.my_tasks  07d8651
- Phase 22 — QA regression test (housekeeping workflow)          8ed1a19
- Phase 22 — QA: pre-clean residual tasks on r1                   f1ad322
- Phase 22 — update PROJECT_STATUS (phase complete)              fd4a2a8
- Phase 23 — SettingsException                                  ffd184d
- Phase 23 — SettingsRepository                                 a00a5c4
- Phase 23 — SettingsService                                    f3eb494
- Phase 23 — views/settings/index.php                           5bb3b34
- Phase 23 — public/index.php routes 10o (settings)             b3f1b8f
- Phase 23 — translations (en/am/om) for settings               35cd9b8
- Phase 23 — QA regression test (settings)                      a919d75
- Phase 23 — update PROJECT_STATUS (phase complete)              b29b2c5
- Phase 24 — AuthService::changePassword                        6f02fd9
- Phase 24 — POST /profile/password route                       04eeb7a
- Phase 24 — profile: change-password form                      97d00b4
- Phase 24 — translations (en/am/om) for change-password        49b357e
- Phase 24 — QA regression test (change password)               6815368
- Phase 24 — update PROJECT_STATUS (phase complete)              1363d7d
- Phase 25 — HousekeepingReportRepository                        24e13d7
- Phase 25 — HousekeepingReportService                           9cd86a9
- Phase 25 — views/reports/housekeeping.php                      3cb45da
- Phase 25 — reports index: link to housekeeping report          2acbe44
- Phase 25 — public/index.php route 10p (housekeeping report)    596bde5
- Phase 25 — translations (en/am/om) for housekeeping report     486e828
- Phase 25 — QA regression test (housekeeping report)            a919d75 (cherry-picked as 5e8b0d8 on phase26)
- Phase 25 — HousekeepingReportRepository: fix trailing space    25537dd
- Phase 25 — HousekeepingReportRepository: fix cnt alias         9d9e039
- Phase 25 — update PROJECT_STATUS (phase complete)              42df400
- Phase 26 — AuditException                                      4297799
- Phase 26 — AuditRepository                                     2d55384
- Phase 26 — AuditService                                        54d8ef8
- Phase 26 — views/audit/index.php                               99296a0
- Phase 26 — public/index.php route 10q (audit log)              decb9ef
- Phase 26 — nav entry for Audit Log                             0c9e10c
- Phase 26 — UserService: audit log wiring                       ea66b13
- Phase 26 — RoleService: audit log wiring                       10c46ad
- Phase 26 — SettingsService: audit log wiring                   1cdca50
- Phase 26 — PaymentService: audit log wiring (preserves listForReservation)  23dd7a4
- Phase 26 — RefundService: audit log wiring (dedup dead state-check)  ce7cbc4
- Phase 26 — RoomTransferService: audit log wiring               fe6c4d3
- Phase 26 — CheckIn/CheckOut services: audit log wiring        d68614f
- Phase 26 — HousekeepingService: audit log wiring (start/complete/inspect/reject)  5fa491d
- Phase 26 — AuthService: audit log wiring (login/logout/password_change)  083d48a
- Phase 26 — translations (en/am/om) for audit log              c1210ca
- Phase 26 — QA regression test (audit log)                      a155c5f

## Current Phase: 27 — TBD
Status: not started

## Next steps
1. Decide Phase 27 feature
2. Update this file
3. Run all 11 QA scripts to confirm baseline (37 / 72 / 74 / 105 / 140 / 43 / 34 / 32 / 20 / 40 / 35)

## Conventions
- Views in views/<module>/<name>.php
- Layouts: views/layouts/app.php (main), minimal.php (pre-login/errors)
- Services take actor ID as last param, return ['ok'=>bool, ...]
- Custom exceptions carry public $reason string for reason mapping
- Money fields: decimal(12,2), compare with abs(x - y) < 0.01
- Payment statuses that count as money received: 'paid', 'partially_paid'
- Payment number format: PAY-YYYY-NNNN
- Invoice number format: INV-YYYY-NNNN
- Services attached to reservations use `reservation_services` with frozen `unit_price`
- Money recompute after any service change uses `ReservationService::computePricing()`
- Refunds are recorded as a NEW payments row (status='refunded', positive amount)
  with `reference` = original payment_no; original row stays 'paid'
- sumPaidByReservation() nets: paid + partially_paid − refunded
- Double-refund prevention checks for existing 'refunded' row by reference
- Room transfers audited in `room_transfers` table (from_rate/to_rate/price_delta frozen)
- Transfers only allowed when status='checked_in'; old room → available+dirty, new room → occupied
- Tests: tests/phaseNN_qa.php, plain PHP, uses check() helper
- Temp scripts: tmp-*.php, inspect*.php, describe.php, perm_check.php (gitignored)

## Phase 21 additions (users & roles)
- Permissions roles.view / roles.manage added via database/phase21_permissions.sql (idempotent)
- UserService::create/update/toggleActive/delete — all state changes go through it
- Guard order: guardNotLastActiveAdmin() runs BEFORE guardSelfChange() so 'last_admin'
  wins over 'self_demote' / 'self_disable' when actor == last admin
- Repository base method is insert(), not create()
- RoleService::matrix() groups permissions into Operations / Hotel / Finance / Administration
- Views: views/users/{index,form}.php, views/roles/{index,matrix}.php
- Routes in public/index.php section 10m (users), and /roles block just after it

## Phase 22 additions (housekeeping workflow)
- Permission housekeeping.inspect added via database/phase22_permissions.sql (idempotent)
  granted to admin + manager
- Explicit task lifecycle in HousekeepingService:
  requestCleaning → startTask → completeCleaning → inspect / rejectInspection
- completeCleaning auto-creates a pending `inspection` task
- rejectInspection requires reason ≥5 chars; reopens/creates `cleaning` task; room → dirty
- startTask / completeCleaning require actor assigned OR housekeeping.inspect
- inspect / rejectInspection require housekeeping.inspect permission
- CheckOutService::checkOut() and RoomTransferService::transfer() call requestCleaning()
  after setting rooms.hk='dirty'; wrapped in try/catch — HK failure never blocks money
- requestCleaning() is idempotent
- Routes in public/index.php section 10n
- Views: views/housekeeping/my_tasks.php, room_detail.php
- QA: tests/phase22_qa.php (34 assertions, transaction-wrapped, pre-cleans residual tasks)

## Phase 23 additions (settings)
- No DDL, no nav change — settings table + nav entry + permissions all pre-existed
- SettingsRepository: allTyped / allGrouped / findByKey / setMany (atomic, unknown keys rejected)
- SettingsService: save() validates per-key + writes atomically; returns SettingsException
  with per-field error keys when invalid
- 19 existing setting keys covered by UI; no new keys can be added via form
- Routes in public/index.php section 10o: GET /settings (settings.view), POST /settings (settings.update)
- View: views/settings/index.php — 5 sections (hotel / currency / tax / booking / prefixes)
  Read-only for settings.view-only holders (fields disabled, no Save button)
- Validation rules: percent 0-100, currency.code = 3 uppercase A-Z, time HH:MM,
  prefix = uppercase-first + A-Z0-9- up to 10 chars, hotel.name non-empty, hotel.email valid
- Cache note: setting() caches per-request; routes redirect after save so the next
  request reads fresh values. Never call setting() inside the POST handler after save.
- QA: tests/phase23_qa.php (32 assertions, transaction-wrapped, includes synthetic
  bool/json/int keys for type round-trip — rolled back)

## Phase 24 additions (change password)
- AuthService::changePassword(userId, currentPassword, newPassword): array{ok,reason}
- Reasons: 'ok' | 'empty' | 'too_short' | 'not_found' | 'wrong_password' | 'same_password'
- Order of checks: empty → too_short → user exists → verify current → new != current → hash+save
- Verifies current password BEFORE checking new===current to avoid a probe oracle
- Reuses UserRepository::hashPassword (bcrypt cost 12) and verifyPassword
- Calls Auth::refresh() after success
- Route in public/index.php section 10b, right after /profile/preferences:
  POST /profile/password (require_auth — no extra permission needed)
- Server-side confirm check (new === confirm) in the route handler
- View: views/auth/profile.php — password card replaces the old placeholder
- 13 translation keys per language under profile.password.*
- QA: tests/phase24_qa.php (20 assertions, transaction-wrapped)

## Phase 25 additions (housekeeping report)
- No DDL. Uses existing reports.view + housekeeping.view (dual-gate, both required).
- HousekeepingReportRepository: summary / byHousekeeper / cleaningTimeByRoom /
  agingDirtyRooms / topRejectionReasons. Extends nothing — pure aggregates.
- HousekeepingReportService::generate(from,to) delegates range validation to
  ReportService::resolveRange(), so invalid_date / invalid_range / range_too_large
  ReportExceptions carry through unchanged.
- Sections on page:
  1. KPI cards (total cleaning tasks, completed, avg time to clean, inspection pass rate)
  2. Per housekeeper: cleanings_done / inspections_done / rejections_given
  3. Cleaning time by room: task_count / avg_min / min / max (from created_at → completed_at)
  4. Aging dirty rooms: live list (not date-scoped), rooms in dirty/cleaning sorted by age
  5. Top rejection reasons: parses 'REJECTED: <reason> | ...' → strips prefix + trailing pipe
- Route in public/index.php section 10p: GET /reports/housekeeping
- View: views/reports/housekeeping.php — single scroll, no tabs
- Reports index gets a "Housekeeping" link button in the filter bar
- 33 translation keys per language + 1 nav key
- QA: tests/phase25_qa.php (40 assertions, transaction-wrapped)

## Phase 26 additions (audit log)
- No DDL. Uses existing audit_logs table + audit.view permission (both pre-existed).
- AuditService::log(userId, module, action, recordId, description):
  best-effort (wraps repo insert in try/catch, logs to php-errors.log on failure).
  Never throws. Business operation is never rolled back by audit failure.
- AuditRepository: insertLog() with auto-truncate (255) + auto IP/UA from $_SERVER;
  listFiltered() with filters (user_id, module, action, q, date_from, date_to) + pagination;
  countFiltered() for pagination; distinctModules() for filter dropdown.
- Wired into 10 service classes (18 wire-in points total):
  - UserService (create/update/toggleActive/delete → 4 rows)
  - RoleService (syncPermissions → 1 row)
  - SettingsService (save → 1 row)
  - PaymentService (recordForInvoice → 1 row, OUTSIDE the money transaction)
  - RefundService (refund → 1 row, OUTSIDE the money transaction)
  - RoomTransferService (transfer → 1 row, OUTSIDE the money transaction)
  - CheckInService (checkIn → 1 row, OUTSIDE the transaction)
  - CheckOutService (checkOut → 1 row, OUTSIDE the transaction)
  - HousekeepingService (startTask/completeCleaning/inspect/rejectInspection → 4 rows)
  - AuthService (login/logout/changePassword → 3 rows; NOT testable in CLI)
- Failed business operations do NOT write audit rows (audit fires only on success).
- Route in public/index.php section 10q: GET /audit (require audit.view)
- View: views/audit/index.php — filter bar + table + pagination (50 rows/page)
- Nav entry 'audit' between 'roles' and 'settings' under admin group
- 40 audit.* translation keys + nav.audit across en/am/om
- QA: tests/phase26_qa.php (35 assertions, transaction-wrapped)
  - NOT tested: AuthService::login/logout (session_regenerate_id() throws in CLI)
  - Manual verification required for those two

## How to resume in a new chat
Paste the contents of this file + say "continue from here".

- Reports use ReportService::generate(from, to, includeFinancial)
- Date defaults: current month; range max 366 days
- Permission split: reports.view (operational) + reports.financial (money data)
- Financial sections only render for admin/manager/accountant
- Receptionist and housekeeping have NO reports access (403 on direct URL)

## Lessons learned (for AI assistants working in this repo)

- PowerShell expands $variables inside `php -r "..."` — ALWAYS use a temp `.php` file instead of `php -r` when the snippet contains $variables
- PowerShell does NOT support `<` input redirection — use `Get-Content file.sql | mysql.exe ...` or `mysql.exe -e "source file.sql"`
- When asked for "complete file", give the whole file — not a diff or "find this block, replace with"
- When adding translation keys, give the actual Amharic and Oromo text in the same message as the English — don't say "translate these yourself"
- Inspect real schema/columns BEFORE writing code. Do not assume column names.
- Backup files before big edits: `Copy-Item file.php file.php.bak`
- Run `php -l` after every file write
- Reuse existing DashboardRepository where possible instead of duplicating queries
- For date-range queries: default to current month, cap at 366 days
- Money comparisons: use `abs(a - b) < 0.01`, never `==`
- Base Repository method for INSERT is `insert()`, not `create()`
- Repository::findById(int|string $id): ?array
- Database::transaction(callable): uses a callback, not begin/commit pairs
- Translator placeholder syntax is `:name` (e.g. `:n`, `:count`), not `{name}`
- QA scripts that write data MUST wrap everything in START TRANSACTION / ROLLBACK
- Other suites that run BEFORE may leave COMMITTED state (phase19 commits a transfer).
  When asserting "created=true" on an idempotent service, either pre-clean the residue
  inside your own transaction, or assert on the id rather than the created-flag.
- Checkout/transfer money transactions must NEVER fail because of a side-channel write
  (like creating an HK task); wrap side effects in try/catch, log to php-errors.log
- `setting()` caches per-request in a static. NEVER call `setting()` in the same request
  after writing to the settings table — the cache is stale until the next request.
  Route handlers after save must `redirect()` to force a fresh read.
- Settings table has fixed keys — validate against DB, not against a hard-coded list.
  Unknown keys in POST are silently ignored (never inserted).
- ALWAYS `git checkout -b phaseNN-name` before the FIRST commit of a new phase.
- SQL `TRIM()` placement matters: wrap the OUTER expression, not the inner one, when
  the goal is to strip whitespace after a `SUBSTRING_INDEX(...)` split (Phase 25 lesson).
- When SQL aliases a column as `cnt`, PHP must read `$r['cnt']`, not `$r['count']`.
  Mismatched alias → silent undefined-key warnings + `(int)null = 0` silent data loss.
- When asked to replace an existing service with a "full file", ALWAYS get `Get-Content`
  of the current file first. Services accumulate methods across phases (Phase 16
  added listForReservation to PaymentService, etc.) — replacement from memory will
  silently drop them. This caused a real regression in Phase 26.
- Audit is a best-effort side channel: AuditService::log() never throws, and the
  business transaction must NEVER fail because of an audit insert failure. Same
  pattern as AuthService::recordAttempt() (login_attempts).
- Audit writes go OUTSIDE the money/state transaction. This means a successful
  business op that later fails at the audit step still commits (audit gap, but
  no user-facing error). A failed business op leaves no audit row (audit fires
  only on success).
- AuthService::login() and ::logout() call session_regenerate_id() — they cannot
  be tested in CLI QA scripts. Verify those two manually.
