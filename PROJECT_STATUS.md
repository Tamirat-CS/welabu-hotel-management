# Hotel Management — Project Status

## Repo
C:\xampp\htdocs\hotel_management

## Stack
- PHP 8+, MySQL, XAMPP
- Custom router (includes/router.php, match_route())
- No Composer — plain PHP with custom autoload
- Bootstrap 5 via CDN
- Translations: en / am / om (flat dot-keys, ~654 keys each)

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
- Phase 26 — update PROJECT_STATUS (phase complete)              e0efd4d
- Phase 27 — RefundCancelException                              7a566be
- Phase 27 — ReservationService::cancelWithRefunds + close cancel audit gap  768baac
- Phase 27 — cancel modal: refund payments checkbox             0ba76eb
- Phase 27 — route: cancel-with-refunds branch                   ca6e324
- Phase 27 — translations (en/am/om) for cancel-with-refunds    81daff3
- Phase 27 — QA regression test (cancel with refunds)            a3f4502
- Phase 27 — update PROJECT_STATUS (phase complete)              a6cfd9f
- Phase 28 — nav: fix dead links (arrivals/departures/services/payments)  5a73687
- Phase 28 — translations: nav.arrivals, nav.departures, nav hint tooltips  4f6595e
- Phase 28 — fix My Tasks active nav; drop misleading Services/Payments sidebar entries  5132aaf
- Phase 28 — dynamic page title for Arrivals / Departures filtered views  527a374
- Phase 28 — app.css: warm Ethiopian hotel theme (deep green + gold, cream content)  a6ce0d5
- Phase 28 — update PROJECT_STATUS (phase complete)              456ab0b
- Phase 29 — MaintenanceService: audit logging wiring and QA test suite  e98f612
- Phase 29 — update PROJECT_STATUS (phase complete)              64ad65e
- Phase 30 — Role dashboards polish, interactive KPI links, myTasks integration, and QA  65ae70a
- Phase 30 — update PROJECT_STATUS (phase complete)              eb0f725
- Phase 31 — Dedicated Arrivals & Departures view states with workflow actions & CSS enhancements  5faea1e

## Current Phase: 31 — Arrivals & Departures View Workflow & Visual Polish
Status: completed

## Next steps
1. Run all 16 QA scripts to confirm green baseline
2. Plan Phase 32 (e.g. In-app notifications or printable receipt templates)
3. Continue following the conventions and lessons learned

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
- Guard order: guardNotLastActiveAdmin() runs BEFORE guardSelfChange()
- Repository base method is insert(), not create()
- RoleService::matrix() groups permissions into Operations / Hotel / Finance / Administration
- Views: views/users/{index,form}.php, views/roles/{index,matrix}.php
- Routes in public/index.php section 10m (users), and /roles block just after it

## Phase 22 additions (housekeeping workflow)
- Permission housekeeping.inspect added via database/phase22_permissions.sql (idempotent)
- Explicit task lifecycle: requestCleaning → startTask → completeCleaning → inspect / rejectInspection
- completeCleaning auto-creates inspection task; rejectInspection reopens cleaning task
- CheckOutService and RoomTransferService auto-call requestCleaning() (best-effort)
- requestCleaning() is idempotent
- Routes in public/index.php section 10n
- Views: views/housekeeping/my_tasks.php, room_detail.php

## Phase 23 additions (settings)
- SettingsRepository: allTyped / allGrouped / findByKey / setMany (atomic)
- SettingsService: per-key validation + atomic save
- Routes 10o: GET /settings, POST /settings
- View: views/settings/index.php — 5 sections
- Validation: percent 0-100, currency.code 3 uppercase, time HH:MM, prefix uppercase-first-10
- Cache note: setting() caches per-request; never call after write in same request

## Phase 24 additions (change password)
- AuthService::changePassword(userId, currentPassword, newPassword)
- Reasons: ok / empty / too_short / not_found / wrong_password / same_password
- Verifies current BEFORE checking new===current (oracle defense)
- Route: POST /profile/password (section 10b)
- View: views/auth/profile.php — password card

## Phase 25 additions (housekeeping report)
- Dual-gate on reports.view + housekeeping.view
- HousekeepingReportRepository: 5 aggregate queries
- HousekeepingReportService::generate() delegates range validation to ReportService
- Sections: KPI cards / per-housekeeper / cleaning time by room / aging rooms / rejection reasons
- Route 10p: GET /reports/housekeeping
- View: views/reports/housekeeping.php — single scroll, no tabs
- Reports index has an "Housekeeping" link button in the filter bar

## Phase 26 additions (audit log)
- No DDL — audit_logs table + audit.view permission pre-existed
- AuditService::log(userId, module, action, recordId, description) — best-effort, never throws
- AuditRepository: insertLog (auto-truncate + IP/UA), listFiltered, countFiltered, distinctModules
- Wired into 10 services across 18 mutation points
- Audit writes go OUTSIDE money/state transactions (see lessons learned)
- Failed ops do NOT write audit rows (audit fires only on success)
- Route 10q: GET /audit (audit.view)
- View: views/audit/index.php — filter bar + paginated table
- Nav entry 'audit' between 'roles' and 'settings'
- 40 audit.* translation keys per language + nav.audit

## Phase 27 additions (cancel with refunds)
- RefundCancelException: not_found / invalid_status / refund_failed
- ReservationService::cancelWithRefunds(id, actorId): cancels + refunds all paid/partially_paid
  payments in ONE transaction (via RefundService::refund nested savepoints)
- Empty-payments case does NOT throw — refunded_count=0, reservation still cancels
- Any refund failure rolls back the whole thing (reservation stays uncancelled)
- Already-refunded payments skipped silently (idempotent)
- Route: POST /reservations/{id}/cancel gains optional refund_payments=1 flag
- View: views/reservations/_cancel_modal.php has a "Refund payments" checkbox
- Bonus fix: cancelReservation() now writes reservation.cancel audit row (Phase 26 gap)
- 5 translation keys per language under reservations.cancel.* + reservations.cancelled_with_refunds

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
- QA test template MUST include `require includes/helpers.php` between autoload
  and config. Without it, any QA test that calls createReservation() or
  recordForInvoice() throws `Call to undefined function App\Services\setting()`.
  (Phase 22 QA gets away with not including helpers because it doesn't call
  setting(); Phase 27 QA hit this immediately.)
- Other suites that run BEFORE may leave COMMITTED state (phase19 commits a transfer).
  When asserting "created=true" on an idempotent service, pre-clean the residue
  inside your own transaction, or assert on the id rather than the created-flag.
- Checkout/transfer money transactions must NEVER fail because of a side-channel write
  (like creating an HK task); wrap side effects in try/catch, log to php-errors.log
- `setting()` caches per-request in a static. NEVER call `setting()` in the same request
  after writing to the settings table — the cache is stale until the next request.
- Settings table has fixed keys — validate against DB, not against a hard-coded list.
- ALWAYS `git checkout -b phaseNN-name` before the FIRST commit of a new phase.
- SQL `TRIM()` placement matters: wrap the OUTER expression for post-split trimming.
- When SQL aliases a column as `cnt`, PHP must read `$r['cnt']`, not `$r['count']`.
- When replacing an existing service file, ALWAYS get `Get-Content` first. Services
  accumulate methods across phases — replacement from memory silently drops them.
  This caused the PaymentService regression in Phase 26 (listForReservation lost).
- Audit is a best-effort side channel: AuditService::log() never throws, and the
  business transaction must NEVER fail because of an audit insert failure.
- Audit writes go OUTSIDE the money/state transaction. Successful op with failed
  audit = audit gap, but no user-facing error. Failed op = no audit row.
- AuthService::login()/logout() call session_regenerate_id() — cannot be tested in CLI.
- Nested transactions via Database::transaction() use MySQL savepoints. Calling
  RefundService::refund() inside another transaction works (savepoint).
- When a test file's `require` block is copied from a template, verify it includes
  helpers.php. `setting()` is only defined there.
- When merge produces a "was missing" Phase 25 QA commit sitting between two Phase 26
  commits, that's a cherry-pick artifact — file is on disk, QA is green, ignore.
