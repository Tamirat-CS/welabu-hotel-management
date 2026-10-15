# Hotel Management — Project Status

## Repo
C:\xampp\htdocs\hotel_management

## Stack
- PHP 8+, MySQL, XAMPP
- Custom router (includes/router.php, match_route())
- No Composer — plain PHP with custom autoload
- Bootstrap 5 via CDN
- Translations: en / am / om (flat dot-keys)

## Completed Phases (git log)
- Phase 13 — check-in workflow                    320d6aa
- Phase 14 — check-out + invoices + translations  291cfe1
- Phase 14 — QA regression test                   a6db408
- Phase 14 — .gitignore for temp scripts          0ef3eb8

## Current Phase: 15 — Invoices List + Print/PDF
Status: files written, awaiting `php -l` + QA run + commit

### Files created/modified in Phase 15
- src/Repositories/InvoiceRepository.php    (extended: listInvoices, statusCounts)
- src/Services/InvoiceService.php           (new)
- views/invoices/index.php                  (new)
- views/invoices/print.php                  (new)
- public/index.php                          (2 new route blocks in section 10k)
- translations/en.php, am.php, om.php       (invoices.* keys to add)
- tests/phase15_qa.php                      (new)

## Next steps
1. php -l on each new file
2. php tests/phase15_qa.php → expect 0 failed
3. Commit in 4 chunks (see chat)

## Conventions
- Views in views/<module>/<name>.php
- Layouts: views/layouts/app.php (main), minimal.php (pre-login/errors)
- Services take actor ID as last param, return ['ok'=>bool, ...]
- Tests: tests/phaseNN_qa.php, plain PHP, uses check() helper
- Temp test scripts: tmp-*.php (gitignored)

## How to resume in a new chat
Paste the contents of this file + say "continue from here".
