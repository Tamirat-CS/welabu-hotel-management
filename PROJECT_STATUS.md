# Hotel Management — Project Status

## Repo
C:\xampp\htdocs\hotel_management

## Stack
- PHP 8+, MySQL, XAMPP
- Custom router (includes/router.php, match_route())
- No Composer — plain PHP with custom autoload
- Bootstrap 5 via CDN
- Translations: en / am / om (flat dot-keys, 527+ keys each)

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

## Current Phase: 18 — TBD
Status: not started

## Next steps
1. Decide Phase 18 feature
2. Update this file
3. Run tests/phase16_qa.php and tests/phase17_qa.php to confirm baseline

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
- Tests: tests/phaseNN_qa.php, plain PHP, uses check() helper
- Temp scripts: tmp-*.php, inspect*.php, describe.php, perm_check.php (gitignored)

## How to resume in a new chat
Paste the contents of this file + say "continue from here".