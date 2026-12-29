# Management

Developed by [Tutela AI Research Labs](https://tutelalabs.ai/) (Tutela Laboratories for Applied
Artificial Intelligence Research). Contact: support@tutelalabs.com

IT management for a group of sites: devices, device types, locations and places, users with a role per
location. This is the Laravel + MySQL + Next.js version of [it_handel](https://github.com/YasRam/it_handel).

| Part | Folder | Stack |
| --- | --- | --- |
| API | `backend/` | Laravel 12, MySQL 8, Laravel Sanctum (session login), spatie/laravel-permission |
| App | `frontend/` | Next.js 15 (App Router), React 19 |

The browser only talks to Next.js. Next.js forwards `/api/*` and `/sanctum/*` to Laravel, so the login
cookie stays first-party and no CORS setup is needed.

## What is in this phase

- Sign-in with account lockout, forced password change, forgot/reset password by e-mail
- Users, and roles made of permissions (screen + action), given per location
- Locations and places
- Device types: Arabic/English names, order, extra fields per type
- Devices: list, add, edit, move, Excel import/export, decommission (request or direct), decommissioned list
- Import of all of the above from the old Postgres (Supabase) database

Still in the Node.js version, coming next: tasks, helpdesk tickets, floor maps, purchase/upgrade/transfer
requests, notifications, activity log with undo.

## Run it on your computer

Needs PHP 8.2+, Composer, MySQL 8 and Node.js 20+.

1. Create the database (MySQL):

   ```sql
   CREATE DATABASE management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

2. API:

   ```bash
   cd backend
   cp .env.example .env        # then set DB_USERNAME / DB_PASSWORD
   composer install
   php artisan key:generate
   php artisan migrate --seed  # prints the first "admin" password once
   php artisan serve           # http://127.0.0.1:8000
   ```

   For demo accounts (admin/admin123, provider/provider123, ...) set `SEED_DEMO_USERS=true` in `.env`
   before `migrate --seed`. Local use only.

3. App, in a second terminal:

   ```bash
   cd frontend
   cp .env.example .env.local
   npm install
   npm run dev                 # http://localhost:3000
   ```

## Bring over the data from the old system

1. In `backend/.env`, set `LEGACY_DATABASE_URL` to the old Postgres connection string (Supabase:
   Project settings, Database, Connection string). PHP needs the `pdo_pgsql` extension for this step.
2. Run:

   ```bash
   php artisan import:legacy
   ```

   It empties the MySQL database, then copies locations, places, users, roles, device types, devices and
   decommissioning history. Ids stay the same. Passwords keep working; each one is upgraded at that
   user's next login.

## Tests

```bash
cd backend
php artisan test   # uses the MySQL database "management_test" (create it like "management")
```

## Database changes

Add a new migration (`php artisan make:migration ...`); never edit one that already ran.
