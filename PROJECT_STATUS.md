# Hotel Management — Project Status

## Repo
C:\xampp\htdocs\hotel_management

## Stack
- PHP 8+, MySQL, XAMPP
- Custom router (includes/router.php, match_route())
- No Composer — plain PHP with custom autoload
- Bootstrap 5 via CDN
- Translations: en / am / om (flat dot-keys, 700+ keys each)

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
## Current Phase: 22 — TBD
Status: not started

## Next steps
1. Decide Phase 22 feature
2. Update this file
3. Run tests/phase19_qa.php, tests/phase20_qa.php, tests/phase21_qa.php to confirm baseline (105/105, 140/140, 43/43)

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
  wins over 'self_demote' / 'self_disable' when actor == last admin (intentional — last-admin is strongest)
- Repository base method is insert(), not create() — do not "fix" UserService to call create()
- RoleService::matrix() groups permissions into Operations / Hotel / Finance / Administration
- Views: views/users/{index,form}.php, views/roles/{index,matrix}.php
- Routes in public/index.php section 10m (users), and /roles block just after it, before 10l Language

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
- Base Repository method for INSERT is `insert()`, not `create()`. Update is `update()`, delete is `delete()`.
- Repository::findById(int|string $id): ?array — used as `$this->roles->findById()`
- Database::transaction(callable): uses a callback, not begin/commit pairs
- Translator placeholder syntax is `:name` (e.g. `:n`, `:count`), not `{name}`
