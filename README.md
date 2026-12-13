# Welabu Motel (`WM`) — Hotel, Service & Delivery Management System

Modern multilingual **PHP 8 + React 18 + Progressive Web App (PWA)** platform built for **Welabu Motel (Tulu Bolo, Ethiopia)** along the **Asgori ↔ Tulu Bolo ↔ Waliso** corridor.

## Core Capabilities

- **Unified Private Sign-In & Role-Based Portals (`/login`)**
  - Single `"Welcome to Welabu Motel"` sign-in screen without exposing role lists or usernames.
  - Routes authenticated users automatically to their dedicated portal: **Admin**, **Manager**, **Accountant**, **Receptionist**, **Housekeeping**, or **Customer**.
- **System Admin Governance (`/users`, `/roles`, `/audit`, `/settings`)**
  - Manage staff accounts and registered customer accounts from one directory.
  - **Staff Leave / Handover Workflow (`/users/{id}/handover`)**: Reassign a role seat cleanly when a worker leaves (updating Full Name, Username, Email, Phone, and Password while invalidating stale OTPs and recording a full audit entry).
  - **Role Taker Overview Inspector (`/users/{id}/overview`)**: Inspect permissions, operational counts, handover/name-change logs, user activity, and login attempts.
- **Self-Service Profile & Password Reset (`/profile`, `/customer/profile`, `/forgot-password`)**
  - Every role taker can edit their own username, full name, email, phone, language (`English`, `አማርኛ`, `Afaan Oromo`), and password.
  - 6-digit **Email OTP** password recovery across all staff roles and customers (Brevo API, Google Apps Script Webhook, SMTP, or local dev log).
- **Public Services & Online Delivery Portal (`/services/browse`, `/order`, `/order/track`)**
  - Customers can browse available motel services, photos, room types, and track orders without registration.
  - Registered customers can place orders with corridor geolocation, upload both **National ID** and **CBE / Telebirr payment receipts** (with database binary persistence for ephemeral cloud containers), and send **Thank-You** confirmations to Admin & Manager once delivered.
- **Responsive App Shell & Animated Dashboards**
  - Custom **`WM`** crown emblem, desktop PWA window titlebar, mobile bottom navigation dock, React 18 live command bar (`welabu-react.js`), animated KPI count-ups (`app.js`), and role-themed CSS gradients with `prefers-reduced-motion` support.

## Project Structure

- `public/index.php` — Front controller, REST `/api/*` endpoints, and permission-guarded router
- `src/Core/` — `Database` (MySQL / TiDB TLS), `SchemaBootstrap`, `Auth`, `Rbac`, `Mailer`, `Translator`
- `src/Services/` & `src/Repositories/` — Domain services (`UserService`, `AuthService`, `CustomerAuthService`, `RemoteOrderService`, `ReservationService`, `CheckOutService`, `InvoiceService`, `PaymentService`, `ReportService`, `RoomService`, `LocationService`, `AuditService`, `RoleService`)
- `views/` — Role dashboards, public service browse & online order portal, user handover/overview views, and responsive layouts
- `translations/` — Complete parity across `en.php`, `am.php`, and `om.php` (`1026` keys each)
- `tests/` — Automated PHP QA suites (`phase14_qa.php` – `phase32_qa.php`)

## Local Development (XAMPP / PHP 8+)

1. Copy `.env.example` to `.env` and configure your MySQL database credentials (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`) and mail OTP settings.
2. Start Apache and MySQL and visit `/login` (database schema and baseline tables initialize cleanly via `SchemaBootstrap`).
3. Run translation & QA verification:
   ```bash
   php tools/check_view_keys.php
   php tests/phase32_qa.php
   ```

## Cloud Deployment (Render + TiDB Cloud)

- Configured via `Dockerfile` and `render.yaml`.
- Supports `DATABASE_URL` and `DB_SSL_CA` for managed TLS MySQL / TiDB Cloud connections plus `/health/db` health checks.
