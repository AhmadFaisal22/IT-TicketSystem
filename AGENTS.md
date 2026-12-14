# IT HelpDesk — Internal IT Ticketing System

A bilingual (English/Chinese) internal IT ticketing system built with:
- **Backend**: Laravel 13 + PostgreSQL + Laravel Sanctum + Laravel Socialite
- **Frontend**: Vue 3 + Vite + TypeScript + Tailwind CSS + Pinia + vue-i18n

## Project Structure

```
Agentic Workflow/
├── it-helpdesk-backend/   Laravel 13 REST API
└── it-helpdesk-frontend/  Vue 3 SPA
```

## Quick Start

### Backend

```bash
cd it-helpdesk-backend

# 1. Install dependencies
php composer.phar install

# 2. Copy .env and configure
copy .env.example .env

# 3. Edit .env:
#    - Set DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD
#    - Optional Microsoft sign-in: AZURE_CLIENT_ID / AZURE_CLIENT_SECRET / AZURE_TENANT_ID
#    - Set FRONTEND_URL=http://localhost:5173

# 4. Generate app key
php artisan key:generate

# 5. Run migrations + seed
php artisan migrate
php artisan db:seed

# 6. Run dev server
php artisan serve
```

### Frontend

```bash
cd it-helpdesk-frontend
npm install
npm run dev
```

Frontend runs at http://localhost:5173
Backend runs at http://localhost:8000

## Key Features

| Feature | Description |
|---------|-------------|
| Login | Email + password; optional Microsoft 365 SSO |
| Bilingual | EN/中文 toggle per user, persisted |
| Ticket Workflow | Open → In Progress → Pending → Resolved → Closed |
| SLA Tracking | Per-department + per-priority response/resolution deadlines |
| Department Chat | Threaded comments on tickets (with IT internal notes) |
| Notifications | In-app bell + email on ticket events |
| Dashboard | Charts: trends, status, priority, department, IT workload |
| RBAC | Admin / IT Staff / End User roles |

## Database Schema

- `users` — id, name, email, microsoft_id, role, department_id, locale (`google_id` is a leftover, unused column)
- `departments` — id, name, name_zh (bilingual)
- `sla_policies` — id, department_id (nullable=default), priority, response_hours, resolution_hours
- `tickets` — id, ticket_number (TKT-00001), title, description, status, priority, department_id, sla deadlines
- `comments` — id, ticket_id, user_id, body, is_internal
- `ticket_histories` — audit trail of changes
- `notifications` — Laravel DB notifications (type, data, read_at)
- `security_logs` — admin-only authentication and account history, retained for 90 days by default

## API Endpoints

```
GET  /api/auth/csrf-cookie           → Initialize CSRF protection
POST /api/auth/login                 → Start an HttpOnly session with email + password
GET  /api/auth/providers             → Which sign-in methods are switched on
GET  /api/auth/redirect/microsoft    → Microsoft OAuth redirect URL (needs ?state=)
POST /api/auth/callback/microsoft    → Verify code and one-use state, start a session
GET  /api/auth/me                    → Current user
POST /api/auth/logout
PATCH /api/auth/department           → Complete a missing department once
GET  /api/admin/security-logs        → Admin-only security history
GET  /api/admin/security-logs/export → Download filtered Excel spreadsheet

GET  /api/tickets                    → List (paginated, filterable)
POST /api/tickets                    → Create
GET  /api/tickets/:id                → Detail + comments + history
PATCH /api/tickets/:id/status        → Change status (IT staff)
PATCH /api/tickets/:id/assign        → Assign (IT staff)

GET  /api/tickets/:id/comments       → Thread
POST /api/tickets/:id/comments       → Reply (is_internal flag)

GET  /api/dashboard/stats            → KPIs + charts data
GET  /api/dashboard/sla              → SLA compliance data

GET  /api/departments                → Department list
GET  /api/users/it-staff             → IT staff for assignment
GET  /api/notifications              → User notifications
```

## OAuth Setup

Sign-in is by email and password. Microsoft 365 single sign-on is optional
and stays switched off until the Azure credentials are set.

### Microsoft Azure
1. https://portal.azure.com → Microsoft Entra ID → App registrations
2. New registration (single tenant), add a **Web** redirect URI: `<FRONTEND_URL>/auth/callback`
   (e.g. `http://localhost:5173/auth/callback`; in production it must be an https domain)
3. Copy the Application (client) ID and the Directory (tenant) ID, create a Client Secret
4. Set `AZURE_TENANT_ID` to that tenant ID. `common` is refused: it would accept any Microsoft account
5. Only addresses on the `REGISTRATION_DOMAINS` domains (default `segsolar.com`) can sign in;
   an existing account with the same email is linked, not duplicated

## Roles

| Role | Can Do |
|------|--------|
| `user` | Create tickets for their department, view own tickets, comment |
| `it_staff` | View all tickets, change status, assign, internal notes |
| `admin` | Everything + manage users, departments, SLA policies |

> First user to log in gets `user` role by default.
> An admin must manually promote them via Admin → Users.
> To bootstrap: directly UPDATE the first user in DB to role='admin'.
