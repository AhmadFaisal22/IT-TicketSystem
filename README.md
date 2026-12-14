# IT HelpDesk — Internal IT Ticketing System

Bilingual (English / 中文) internal IT ticketing system built for **SEG Solar Manufactor**.

![Laravel](https://img.shields.io/badge/Laravel-12-red?logo=laravel)
![Vue](https://img.shields.io/badge/Vue-3-brightgreen?logo=vue.js)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-14+-blue?logo=postgresql)
![TypeScript](https://img.shields.io/badge/TypeScript-5-blue?logo=typescript)
![License](https://img.shields.io/badge/license-MIT-green)

---

## Clone & Run in 5 Minutes (Windows)

> **Prerequisites:** [Git](https://git-scm.com/downloads) · [PHP 8.4.x (8.4.28 or later)](https://www.php.net/downloads.php?os=windows&version=8.4) · [Composer](https://getcomposer.org/download/) · [Node.js 26 LTS](https://nodejs.org/)

### Step 1 — Clone the repository

```bash
git clone https://github.com/AhmadFaisal22/IT-TicketSystem.git
cd IT-TicketSystem
```

### Step 2 — Set up the backend

```bash
cd it-helpdesk-backend

# Install PHP dependencies
composer install
composer check-platform-reqs

# Create environment file
copy .env.example .env

# Generate app key
php artisan key:generate

# (Optional) Use SQLite for zero-config local dev — edit .env:
#   DB_CONNECTION=sqlite
#   DB_DATABASE=database/database.sqlite
echo "" > database\database.sqlite

# Run database migrations
php artisan migrate

# (Optional) Seed demo users and departments
php artisan db:seed

cd ..
```

### Step 3 — Set up the frontend

```bash
cd it-helpdesk-frontend
npm install
cd ..
```

### Step 4 — Start everything with one double-click

Double-click **`start-helpdesk.bat`** in the root folder.

It will open two terminal windows and launch your browser automatically:

```
start-helpdesk.bat
  ├── Opens "Laravel Backend"  window → php artisan serve  (http://localhost:8000)
  └── Opens "Vite Frontend"    window → npm run dev        (http://localhost:5173)
  └── Opens browser at http://localhost:5173  after 4 seconds
```

Or run it from a terminal:

```cmd
start-helpdesk.bat
```

### Step 5 — Bootstrap your admin account

After your first login, promote your account to admin:

```bash
cd it-helpdesk-backend
php artisan tinker
>>> \App\Models\User::where('email','your@email.com')->update(['role'=>'admin']);
```

---

## Table of Contents

1. [Features](#features)
2. [Tech Stack](#tech-stack)
3. [Project Structure](#project-structure)
4. [Database Schema](#database-schema)
5. [Ticket Lifecycle](#ticket-lifecycle)
6. [API Reference](#api-reference)
7. [Quick Start (Local)](#quick-start-local)
8. [Environment Variables](#environment-variables)
9. [Email Setup (Office 365)](#email-setup-office-365)
10. [OAuth Setup](#oauth-setup)
11. [Role Permissions](#role-permissions)
12. [Production Deployment](#production-deployment)

---

## Features

| Feature | Description |
|---------|-------------|
| **Email + OAuth Login** | Email/password login + optional Microsoft 365 SSO |
| **Forgot Password** | Email-based reset link flow (like Google's), token expires in 60 min |
| **Self-Registration** | Choose a department and set a password through an emailed verification link |
| **Bilingual** | EN / 中文 toggle per user, persisted to DB |
| **Ticket Workflow** | Open → In Progress → Pending → Resolved → Closed |
| **SLA Tracking** | Per-department & per-priority response/resolution deadlines |
| **Department Chat** | Threaded comments with IT-internal notes (hidden from end users) |
| **Notifications** | In-app bell + email on ticket events (create, assign, comment, status change) |
| **Inventory / Asset Management** | Track IT assets (tag, category, status, assignment, warranty, cost); CSV import/export; per-asset history + attachments |
| **My Tasks Board** | Kanban of tickets assigned to you with drag-and-drop status changes (IT staff & admins) |
| **Attachments** | Image / PDF uploads on tickets and assets (private disk, authorized download) |
| **Dashboard** | Charts: trends, status distribution, priority, department, IT workload |
| **RBAC** | Admin / IT Staff / End User roles |

---

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Backend | Laravel 13 · PHP 8.4.x (minimum 8.4.28) · Sanctum · Socialite |
| Frontend | Vue 3 · Vite · TypeScript · Tailwind CSS · Pinia · vue-i18n |
| Database | PostgreSQL (tested on 14 and 18) · SQLite for local development |
| Auth | Email/Password · Microsoft Azure AD (optional) |
| Mail | SMTP (Office 365 / Gmail / any provider) |

---

## Project Structure

```
IT-TicketSystem/
├── it-helpdesk-backend/          # Laravel 13 REST API
│   ├── app/
│   │   ├── Http/Controllers/Api/
│   │   │   ├── AuthController.php          # Login, OAuth, logout, locale
│   │   │   ├── RegisterController.php      # Self-registration + email verification
│   │   │   ├── ForgotPasswordController.php # Forgot + reset password
│   │   │   ├── TicketController.php        # Ticket CRUD + status/assign
│   │   │   ├── CommentController.php        # Ticket comments
│   │   │   ├── AssetController.php          # Inventory CRUD + assign/status/import/export
│   │   │   ├── AssetOptionController.php    # Asset categories & locations
│   │   │   ├── AttachmentController.php     # Authorized attachment download
│   │   │   ├── DashboardController.php      # KPI stats + charts
│   │   │   ├── DepartmentController.php
│   │   │   ├── NotificationController.php
│   │   │   ├── SlaController.php
│   │   │   └── UserController.php
│   │   ├── Models/
│   │   │   ├── User.php
│   │   │   ├── Ticket.php
│   │   │   ├── TicketHistory.php
│   │   │   ├── Comment.php
│   │   │   ├── Attachment.php           # Polymorphic (tickets + assets)
│   │   │   ├── Asset.php
│   │   │   ├── AssetCategory.php
│   │   │   ├── AssetLocation.php
│   │   │   ├── AssetHistory.php
│   │   │   ├── Department.php
│   │   │   └── SlaPolicy.php
│   │   ├── Notifications/
│   │   │   ├── ResetPasswordNotification.php
│   │   │   ├── VerifyEmailNotification.php
│   │   │   ├── TicketCreated.php
│   │   │   ├── TicketAssigned.php
│   │   │   ├── TicketStatusChanged.php
│   │   │   └── NewComment.php
│   │   └── Policies/
│   │       └── TicketPolicy.php
│   ├── database/
│   │   ├── migrations/
│   │   └── seeders/
│   └── routes/api.php
│
└── it-helpdesk-frontend/         # Vue 3 SPA
    └── src/
        ├── api/index.ts            # Axios + all API calls
        ├── stores/
        │   ├── auth.ts             # Pinia session state
        │   ├── tickets.ts          # Pinia: tickets + types
        │   ├── assets.ts           # Pinia: inventory
        │   └── notifications.ts    # Pinia: notification bell
        ├── router/index.ts         # Routes + guards
        ├── locales/
        │   ├── en.ts               # English strings
        │   └── zh.ts               # Chinese strings
        └── views/
            ├── auth/
            │   ├── LoginView.vue
            │   ├── RegisterView.vue        # Self-registration
            │   ├── VerifyEmailView.vue     # Verify email and set password
            │   ├── CallbackView.vue        # OAuth callback handler
            │   ├── ForgotPasswordView.vue  # Email form → "Check email" state
            │   └── ResetPasswordView.vue   # Token + new password form
            ├── tickets/
            │   ├── TicketsView.vue
            │   ├── MyTasksView.vue         # Kanban of tickets assigned to me
            │   ├── CreateTicketView.vue
            │   ├── EditTicketView.vue
            │   └── TicketDetailView.vue
            ├── assets/
            │   ├── AssetsView.vue
            │   ├── CreateAssetView.vue
            │   ├── EditAssetView.vue
            │   └── AssetDetailView.vue
            ├── admin/
            │   ├── UsersView.vue
            │   ├── DepartmentsView.vue
            │   ├── SlaView.vue
            │   └── AssetOptionsView.vue    # Asset categories & locations
            └── dashboard/
                └── DashboardView.vue
```

---

## Database Schema

```
┌─────────────────────────────────────────────────────────────────┐
│                         users                                    │
├──────────────────┬──────────────────────────────────────────────┤
│ id               │ bigint PK                                     │
│ name             │ varchar                                       │
│ email            │ varchar UNIQUE                                │
│ password         │ varchar nullable (null for OAuth-only users)  │
│ google_id        │ varchar nullable (unused)                     │
│ microsoft_id     │ varchar nullable                              │
│ avatar           │ varchar nullable                              │
│ role             │ enum: admin | it_staff | user                 │
│ department_id    │ FK → departments.id nullable                  │
│ locale           │ enum: en | zh  default 'en'                   │
│ active           │ boolean default true                          │
│ created_at       │ timestamp                                     │
└──────────────────┴──────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                       departments                                │
├──────────────────┬──────────────────────────────────────────────┤
│ id               │ bigint PK                                     │
│ name             │ varchar  (English)                            │
│ name_zh          │ varchar  (Chinese)                            │
│ description      │ text nullable                                 │
└──────────────────┴──────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                         tickets                                  │
├──────────────────┬──────────────────────────────────────────────┤
│ id               │ bigint PK                                     │
│ ticket_number    │ varchar UNIQUE  (e.g. TKT-00001)              │
│ title            │ varchar                                       │
│ description      │ text                                          │
│ status           │ enum: open | in_progress | pending |          │
│                  │       resolved | closed                       │
│ priority         │ enum: low | medium | high | critical          │
│ category         │ varchar nullable                              │
│ subcategory      │ varchar nullable                              │
│ department_id    │ FK → departments.id                           │
│ created_by       │ FK → users.id                                 │
│ assigned_to      │ FK → users.id nullable                        │
│ asset_id         │ FK → assets.id nullable                       │
│ sla_response_due_at      │ timestamp nullable  (SLA deadline)     │
│ sla_resolution_due_at    │ timestamp nullable  (SLA deadline)     │
│ first_response_at│ timestamp nullable                            │
│ resolved_at      │ timestamp nullable                            │
│ closed_at        │ timestamp nullable                            │
│ sla_response_breached    │ boolean default false                 │
│ sla_resolution_breached  │ boolean default false                 │
│ created_at       │ timestamp                                     │
└──────────────────┴──────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                         comments                                 │
├──────────────────┬──────────────────────────────────────────────┤
│ id               │ bigint PK                                     │
│ ticket_id        │ FK → tickets.id                               │
│ user_id          │ FK → users.id                                 │
│ body             │ text                                          │
│ is_internal      │ boolean  (true = IT-staff-only note)          │
│ created_at       │ timestamp                                     │
└──────────────────┴──────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                      ticket_histories                            │
│                  (full audit trail of changes)                   │
├──────────────────┬──────────────────────────────────────────────┤
│ id               │ bigint PK                                     │
│ ticket_id        │ FK → tickets.id                               │
│ user_id          │ FK → users.id nullable                        │
│ action           │ varchar  (e.g. "status_changed", "assigned")  │
│ old_value        │ text nullable                                  │
│ new_value        │ text nullable                                  │
│ created_at       │ timestamp                                     │
└──────────────────┴──────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                       sla_policies                               │
├──────────────────┬──────────────────────────────────────────────┤
│ id               │ bigint PK                                     │
│ department_id    │ FK → departments.id nullable (null = default) │
│ priority         │ enum: low | medium | high | critical          │
│ response_hours   │ integer                                       │
│ resolution_hours │ integer                                       │
└──────────────────┴──────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                          assets                                  │
├──────────────────┬──────────────────────────────────────────────┤
│ id               │ bigint PK                                     │
│ asset_tag        │ varchar UNIQUE  (e.g. SEG-LT-0001)            │
│ name             │ varchar nullable                              │
│ category         │ varchar  (matches asset_categories.name)      │
│ manufacturer     │ varchar nullable                              │
│ model            │ varchar nullable                              │
│ serial_number    │ varchar nullable UNIQUE                       │
│ status           │ varchar  default 'in_stock'                   │
│ assigned_to      │ FK → users.id nullable                        │
│ holder_name      │ varchar nullable  (free-text holder)          │
│ department_id    │ FK → departments.id nullable                  │
│ location         │ varchar nullable                              │
│ purchase_date    │ date nullable                                 │
│ assign_date      │ date nullable                                 │
│ purchase_cost    │ decimal(12,2) nullable                        │
│ purchase_link    │ varchar nullable                              │
│ warranty_expiry  │ date nullable                                 │
│ notes            │ text nullable                                 │
└──────────────────┴──────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│             asset_categories  /  asset_locations                 │
├──────────────────┬──────────────────────────────────────────────┤
│ id               │ bigint PK                                     │
│ name             │ varchar UNIQUE  (English)                     │
│ name_zh          │ varchar nullable  (Chinese)                   │
└──────────────────┴──────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                      asset_histories                             │
│                  (audit trail for assets)                        │
├──────────────────┬──────────────────────────────────────────────┤
│ id               │ bigint PK                                     │
│ asset_id         │ FK → assets.id  (cascade on delete)           │
│ user_id          │ FK → users.id                                 │
│ action           │ varchar  (e.g. "assigned", "status_changed")  │
│ field            │ varchar nullable                              │
│ old_value        │ text nullable                                 │
│ new_value        │ text nullable                                 │
│ created_at       │ timestamp                                     │
└──────────────────┴──────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                       attachments                                │
│             (polymorphic: tickets OR assets)                     │
├──────────────────┬──────────────────────────────────────────────┤
│ id               │ bigint PK                                     │
│ attachable_type  │ varchar  (App\Models\Ticket | Asset)          │
│ attachable_id    │ bigint                                        │
│ user_id          │ FK → users.id                                 │
│ filename         │ varchar  (stored name)                        │
│ original_name    │ varchar                                       │
│ mime_type        │ varchar                                       │
│ size             │ unsigned bigint  (bytes)                      │
│ path             │ varchar  (path on private 'local' disk)       │
│ created_at       │ timestamp                                     │
└──────────────────┴──────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                       notifications                              │
│               (Laravel DB notification table)                    │
├──────────────────┬──────────────────────────────────────────────┤
│ id               │ uuid PK                                       │
│ type             │ varchar  (fully qualified notification class)  │
│ notifiable_type  │ varchar  (e.g. "App\Models\User")             │
│ notifiable_id    │ bigint   FK → users.id                        │
│ data             │ json     (notification payload)               │
│ read_at          │ timestamp nullable                            │
│ created_at       │ timestamp                                     │
└──────────────────┴──────────────────────────────────────────────┘
```

---

## Ticket Lifecycle

```
                ┌─────────────────────┐
                │ User submits ticket │
                └──────────┬──────────┘
                           │
                    ┌──────▼──────┐
                    │   open      │  ← IT staff sees it
                    └──────┬──────┘
                           │ IT Staff picks up
                    ┌──────▼──────┐
                    │ in_progress │
                    └──────┬──────┘
                           │ Waiting on user
                    ┌──────▼──────┐
                    │   pending   │  (optional waiting state)
                    └──────┬──────┘
                           │ Issue fixed
                    ┌──────▼──────┐
                    │  resolved   │
                    └──────┬──────┘
                           │ After confirmation / auto
                    ┌──────▼──────┐
                    │   closed    │
                    └─────────────┘
```

### Status Descriptions

| Status | Who Can Set | Meaning |
|--------|-------------|---------|
| `open` | System (auto on create) | Ticket is in IT queue, waiting to be picked up |
| `in_progress` | IT Staff | IT is actively working on it |
| `pending` | IT Staff | Waiting for user response / external action |
| `resolved` | IT Staff | Issue resolved, awaiting closure |
| `closed` | IT Staff / Admin | Ticket closed |

---

## API Reference

All endpoints are prefixed with `/api`. The Vue app uses same-origin Laravel
Sanctum sessions for both password and Microsoft sign-in.

### Authentication

```
GET  /api/auth/csrf-cookie            Initialize the browser's CSRF cookie
POST /api/auth/register               Request an email verification link
POST /api/auth/verify-email           Verify email and choose a password
GET  /api/auth/register/departments   Departments list for the sign-up form
POST /api/auth/login                  Email + password login
POST /api/auth/forgot-password        Send password reset link
POST /api/auth/reset-password         Reset password with token
GET  /api/auth/providers              Which sign-in methods are switched on
GET  /api/auth/redirect/microsoft     Get Microsoft OAuth URL (needs ?state=)
POST /api/auth/callback/microsoft     Exchange code and one-use state for a browser session

GET  /api/auth/me          [auth]     Current user
POST /api/auth/logout      [auth]     End the current session
PATCH /api/auth/locale     [auth]     Update UI language (en/zh)
PATCH /api/auth/department [auth]     Set a missing department once
```

This release adds a session version to `users` and creates `security_logs`.
Back up the database before applying the two migrations. A rollback drops
the new audit history. Release the API and SPA together and check existing
environment overrides for the session lifetime and permitted origins.

On the first visit after the upgrade, users sign in again. Login returns
`{user}` and sets the HttpOnly session cookie. The SPA removes the previous
`token` entry from local storage. Older `auth_token` bearer credentials are
rejected. Independently provisioned API tokens retain their existing expiry
and can still use `Authorization: Bearer <token>`.

The default idle timeout is 480 minutes. Background ticket polling does not
extend it. Signing out only ends the current browser session. Password resets,
account deactivation, email or role changes invalidate all sessions for the
affected user. If sign-out fails while offline, the browser suppresses session
restoration and offers a retry. Reconnect and confirm before leaving a shared device.

The sign-in origin must match `FRONTEND_URL` or an explicit host and port in
`SANCTUM_STATEFUL_DOMAINS`. Keep the session cookie host-only on a dedicated
hostname. The secure cookie flag defaults to true for an HTTPS `APP_URL`.
The Microsoft Web redirect URI stays at `<FRONTEND_URL>/auth/callback`.
The Vue callback sends the code and state by POST. The server checks that
the state belongs to the initiating session and expires it after 10 minutes.

The browser initializes its CSRF cookie before the first write if needed.
Verification and password reset links carry the token and email in the URL
fragment. The app clears them from the address bar and still accepts older
query-string links. Password resets require an active, verified account.

### Tickets

```
GET    /api/tickets            [auth]  List tickets (paginated, filterable)
POST   /api/tickets            [auth]  Create ticket (multipart: supports attachments)
GET    /api/tickets/:id        [auth]  Detail + comments + history + attachments
PUT    /api/tickets/:id        [auth]  Update ticket (title/description/priority/category)
DELETE /api/tickets/:id        [admin] Delete ticket
PATCH  /api/tickets/:id/status [it]    Change status
PATCH  /api/tickets/:id/assign [it]    Reassign or clear the assignee
```

Regular users create tickets for their own active department. If the profile
has no department, the first submission saves the selection. An administrator
can change it later. IT staff can create tickets for any active department.
The initial assignee must be an active IT staff member or administrator.

Query params for `GET /api/tickets`:
- `status`, `priority`, `department_id`, `assigned_to`, `search`, `sla_breached`, `page`, `per_page` (1–100, default 20)

### Comments

```
GET  /api/tickets/:id/comments          [auth]  List comments
POST /api/tickets/:id/comments          [auth]  Add comment (is_internal flag)
DELETE /api/tickets/:id/comments/:cid   [auth]  Delete comment
```

### Admin

```
GET  /api/admin/security-logs        [admin]  Filter security events and result counts
GET  /api/admin/security-logs/export [admin]  Download filtered events as Excel
GET  /api/users                    [admin]  List all users (paginated)
GET  /api/users/it-staff           [auth]   Active IT staff and administrators
GET  /api/users/assignable         [it]     Search active users (asset assignment)
POST /api/users                    [admin]  Create user
PUT  /api/users/:id                [admin]  Update user, including role and department
DELETE /api/users/:id              [admin]  Delete user
PATCH /api/users/:id/toggle-active [admin]  Enable / disable account

GET    /api/departments            [auth]   List departments
POST   /api/departments            [admin]  Create
PUT    /api/departments/:id        [admin]  Update
DELETE /api/departments/:id        [admin]  Delete

GET  /api/sla-policies             [auth]   List SLA policies
POST /api/sla-policies             [admin]  Create
DELETE /api/sla-policies/:id       [admin]  Delete
```

#### Security log

Open **Admin → Security log** (管理 → 安全日志) to review sign-ins, sign-outs,
blocked access, account changes, password resets, export events and failed
queue jobs. Staff and ordinary requesters cannot view or export these events.
Filter by name or numeric user ID (actor or affected account), exact IP, action,
result and date range. The screen uses the viewer's timezone. A spreadsheet
contains all matching rows in UTC, up to 5,000 per export. Narrow the filters
if there are more matches.

Only account IDs, display names, role changes, timestamps, event type, result
and the request IP are stored. The log excludes request bodies, credentials
and exception details. Repeated rate-limit entries from one IP are grouped
for one minute. IP accuracy depends on the trusted proxy configuration.
The list and export honor `SECURITY_LOG_RETENTION_DAYS` (default 90) immediately.
The Laravel scheduler must be running for `helpdesk:prune-security-logs`
to delete older events at 02:30 UTC each day. Earlier activity is not backfilled.

### Inventory (Assets)

> Inventory endpoints require IT staff (admin included). Category/location **management** is admin-only.

```
GET    /api/assets                       [it]     List assets (paginated, filterable)
GET    /api/assets/meta                  [it]     Filter metadata (categories, locations, counts)
GET    /api/assets/export                [it]     Export assets to CSV
POST   /api/assets/import                [it]     Import assets from CSV
GET    /api/assets/:id                   [it]     Asset detail + history + attachments
POST   /api/assets                       [it]     Create asset
PUT    /api/assets/:id                   [it]     Update asset
DELETE /api/assets/:id                   [it]     Delete asset
PATCH  /api/assets/:id/assign            [it]     Assign / unassign to a user
PATCH  /api/assets/:id/status            [it]     Change status
POST   /api/assets/:id/attachments       [it]     Upload attachments
DELETE /api/assets/:id/attachments/:aid  [it]     Delete an attachment

GET    /api/asset-categories             [it]     List categories
POST   /api/asset-categories             [admin]  Create category
PUT    /api/asset-categories/:id         [admin]  Update category
DELETE /api/asset-categories/:id         [admin]  Delete category
GET    /api/asset-locations              [it]     List locations
POST   /api/asset-locations              [admin]  Create location
PUT    /api/asset-locations/:id          [admin]  Update location
DELETE /api/asset-locations/:id          [admin]  Delete location
```

### Attachments

Ticket, comment and asset uploads accept up to 5 files per request, with a
limit of 10 MiB per file and 20 MiB combined.

```
GET /api/attachments/:id/download   [auth]  Download (authorization mirrors the parent ticket/asset)
```

### Dashboard & Notifications

```
GET /api/dashboard/stats           [it]    KPIs + chart data
GET /api/dashboard/sla             [it]    SLA compliance data

GET  /api/notifications            [auth]  List notifications
GET  /api/notifications/unread-count [auth] Unread count
PATCH /api/notifications/:id/read  [auth]  Mark one as read
PATCH /api/notifications/mark-all-read [auth] Mark all read
```

---

## Quick Start (Local)

### Prerequisites

- PHP 8.4.x (minimum 8.4.28) with `pdo_pgsql`, `pdo_sqlite`, `mbstring`, `openssl`, `xml`, `gd` and `zip`. The locked PhpSpreadsheet release requires PHP below 8.5.
- Composer
- Node.js 26 LTS (see `it-helpdesk-frontend/.nvmrc`)
- PostgreSQL 18 or SQLite for a new local environment

### 1 — Backend

```bash
cd it-helpdesk-backend

# Install PHP dependencies
php composer.phar install
php composer.phar check-platform-reqs
# With a global Composer installation, use composer in place of php composer.phar.

# Copy environment file
cp .env.example .env

# Generate app key
php artisan key:generate

# For SQLite (zero-config local dev):
# Set DB_CONNECTION=sqlite and DB_DATABASE=database/database.sqlite in .env
touch database/database.sqlite

# Run migrations + seed
php artisan migrate
php artisan db:seed

# Start dev server
php artisan serve
# → http://localhost:8000
```

### 2 — Frontend

```bash
cd it-helpdesk-frontend

npm install
npm run dev
# → http://localhost:5173
```

#### Browser regression tests

From `it-helpdesk-frontend`, build with Node.js 26 and run the Chromium
suite. No external Microsoft tenant or mail service is needed.

```bash
npm ci
npx playwright install chromium
npm run build
npm run test:auth       # Fast checks with simulated API responses
npm run test:browser    # Also test a real Laravel session on loopback
```

Set `HELPDESK_CHROMIUM` to an existing Chromium executable to skip the browser installation.
The full suite requires the PHP CLI with SQLite and the backend Composer
development dependencies. It uses local ports 4173 and 8793, a fresh temporary
database and an isolated test account.

For pushes and pull requests targeting `main`, **Actions → CI / Deploy**
runs PHPUnit on SQLite, PostgreSQL 14 and PostgreSQL 18. A separate job
checks for tracked local credentials and databases by filename, builds
the frontend and runs the full browser suite. PostgreSQL services
are temporary. Failed browser runs attach an HTML report for five days.
The deployment job remains disabled.

### 3 — Bootstrap Admin

After first login, promote your account to admin in the DB:

```sql
UPDATE users SET role = 'admin' WHERE email = 'your@email.com';
```

Or via Laravel Tinker:

```bash
php artisan tinker
>>> \App\Models\User::where('email','your@email.com')->update(['role'=>'admin']);
```

---

## Environment Variables

### Backend (`it-helpdesk-backend/.env`)

Copy from `.env.example`. Key variables:

```env
APP_NAME="IT HelpDesk"
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:5173        # Used in reset-password email links
SESSION_DRIVER=database
SESSION_COOKIE=it_helpdesk_session
SESSION_LIFETIME=480
SECURITY_LOG_RETENTION_DAYS=90

# Database — PostgreSQL (production)
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=it_helpdesk
DB_USERNAME=postgres
DB_PASSWORD=secret

# Database — SQLite (local dev, zero-config)
# DB_CONNECTION=sqlite
# DB_DATABASE=database/database.sqlite

# Email
MAIL_MAILER=smtp
MAIL_HOST=smtp.office365.com             # or smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=helpdesk@yourcompany.com   # Sender account
MAIL_PASSWORD=                           # Account password or App Password
MAIL_FROM_ADDRESS=helpdesk@yourcompany.com
MAIL_FROM_NAME="${APP_NAME}"

# Use MAIL_MAILER=log during development (emails go to storage/logs/laravel.log)

# Microsoft 365 sign-in (optional; off while these are empty)
AZURE_CLIENT_ID=
AZURE_CLIENT_SECRET=
AZURE_TENANT_ID=            # your own Directory (tenant) ID; "common" is refused
```

### Frontend (`it-helpdesk-frontend/.env`)

No required variables for local dev — the Vite proxy points to `http://localhost:8000` by default.

---

## Email Setup (Office 365)

The forgot-password and ticket notification emails are sent via SMTP.

### Microsoft 365 (Office 365 SMTP)

1. **Enable SMTP AUTH** for the sending account:
   - Microsoft 365 Admin Center → **Users → Active users**
   - Click the sending account → **Mail** tab → **Manage email apps**
   - Tick **Authenticated SMTP** → Save

2. **App Password** (if MFA is enabled on the account):
   - Go to [account.microsoft.com/security](https://account.microsoft.com/security)
   - Security → App passwords → Create new
   - Use the generated password as `MAIL_PASSWORD`

3. **`.env` settings:**
   ```env
   MAIL_MAILER=smtp
   MAIL_HOST=smtp.office365.com
   MAIL_PORT=587
   MAIL_USERNAME=helpdesk@yourcompany.com
   MAIL_PASSWORD=your_password_or_app_password
   MAIL_FROM_ADDRESS=helpdesk@yourcompany.com
   ```

### Gmail Alternative

```env
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=youraddress@gmail.com
MAIL_PASSWORD=your_gmail_app_password   # Requires 2FA + App Password
```

### Dev / Testing

```env
MAIL_MAILER=log   # Emails written to storage/logs/laravel.log
```

---

## OAuth Setup

### Microsoft 365 (optional)

1. [Azure Portal](https://portal.azure.com) → Microsoft Entra ID → App registrations
2. New registration (single tenant) → **Web** redirect URI: `https://yourdomain.com/auth/callback`
3. Certificates & secrets → New client secret
4. Copy the Application (client) ID, the Directory (tenant) ID and the secret to `.env`
5. `AZURE_TENANT_ID` must be your own tenant ID. `common` is refused, because it would accept any Microsoft account
6. Only addresses on the `REGISTRATION_DOMAINS` domains can sign in; an existing account with the same email is linked, not duplicated

> **Note:** OAuth login is optional. Users can also log in with email + password.

---

## Role Permissions

| Action | `user` | `it_staff` | `admin` |
|--------|--------|-----------|---------|
| Create ticket (own dept) | ✅ | ✅ | ✅ |
| View own tickets | ✅ | ✅ | ✅ |
| View all tickets | ❌ | ✅ | ✅ |
| Change ticket status | ❌ | ✅ | ✅ |
| Reassign a ticket after creation | ❌ | ✅ | ✅ |
| Write internal notes | ❌ | ✅ | ✅ |
| Manage users | ❌ | ❌ | ✅ |
| View and export the security log | ❌ | ❌ | ✅ |
| Manage departments | ❌ | ❌ | ✅ |
| Manage SLA policies | ❌ | ❌ | ✅ |
| View / manage inventory (assets) | ❌ | ✅ | ✅ |
| Manage asset categories / locations | ❌ | ❌ | ✅ |
| View "My Tasks" board | ❌ | ✅ | ✅ |
| View dashboard | ❌ | ✅ | ✅ |

---

## Production Deployment

### Server Requirements

- Ubuntu 22.04 / Debian 12
- Nginx
- PHP 8.4.x FPM (minimum 8.4.28)
- A supported PostgreSQL release (18 is covered by CI)
- Node.js 26 LTS (build only, included in the Docker build stage)

The current Compose file still specifies PostgreSQL 14 for the existing
database. [Upstream support ended on November 12, 2026](https://www.postgresql.org/support/versioning/).
Plan a separate database migration with a tested backup and restore before
public access. Changing the image tag alone cannot upgrade the data directory.

### Backend

```bash
cd it-helpdesk-backend

composer install --no-dev --optimize-autoloader
composer check-platform-reqs --no-dev
cp .env.example .env
# Fill in APP_KEY, DB_*, MAIL_* (AZURE_* only for Microsoft sign-in)
php artisan key:generate
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Production `.env` additions:

```env
APP_ENV=production
APP_DEBUG=false
LOG_LEVEL=error
```

### Frontend

```bash
cd it-helpdesk-frontend

npm ci
npm run build
# Serve dist/ via Nginx
```

### Nginx Config

```nginx
server {
    listen 443 ssl http2;
    server_name helpdesk.yourcompany.com;

    # Frontend SPA
    root /var/www/it-helpdesk-frontend/dist;
    index index.html;

    location / {
        try_files $uri /index.html;
    }

    # Proxy API + storage to Laravel
    location ~ ^/(api|storage)/ {
        proxy_pass http://127.0.0.1:8000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-Proto https;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    }

    ssl_certificate     /etc/letsencrypt/live/helpdesk.yourcompany.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/helpdesk.yourcompany.com/privkey.pem;
}
```

### Queue Worker (Supervisor)

Email notifications use queued jobs. Run a worker:

```bash
# /etc/supervisor/conf.d/it-helpdesk.conf
[program:it-helpdesk-worker]
command=php /var/www/it-helpdesk-backend/artisan queue:work --sleep=3 --tries=3
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/log/supervisor/it-helpdesk-worker.log
```

### Docker

The API, queue worker and scheduler share the PHP 8.4 FPM image. The deployment
script pulls current base images on every build. Composer checks the actual
PHP version and extensions before the image is deployed.

```bash
# From the configured project root
docker compose build --pull --no-cache app nginx
docker compose up -d
docker compose exec -T app php-fpm -v
docker compose exec -T app composer check-platform-reqs --no-dev
```

See `docker-compose.yml` for port configuration.

---

## License

MIT
