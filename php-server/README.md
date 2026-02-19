# WP-FOSS PHP Server

PHP REST API replacing the Spring Boot backend for Hostinger shared hosting.

---

## Requirements

- PHP 8.1+
- MySQL 8+ (or MariaDB 10.4+)
- Composer

On Windows the easiest way to get all three is [Laragon](https://laragon.org/download) (Full edition).

---

## First-time setup

### 1. Install dependencies

```bash
composer install
```

### 2. Set up the database

- Create a MySQL database (e.g. `wpfoss_db`)
- Import the schema:

```bash
# Via MySQL CLI
mysql -u root -p wpfoss_db < database/schema.sql
```

Or paste `database/schema.sql` into phpMyAdmin / HeidiSQL SQL tab and run it.

### 3. Configure environment

The `.env` file is pre-configured for local development.
Edit it if your MySQL credentials differ:

```
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=wpfoss_db
DB_USER=root
DB_PASS=
JWT_SECRET=local_dev_secret_key_for_wpfoss_php_testing_only
CORS_ORIGIN=http://localhost:3000
```

---

## Running locally

```bash
php -S localhost:8081 public/index.php
```

The API is now available at `http://localhost:8081`.

**On Windows with Laragon** (PHP not in PATH), use the full path:

```powershell
& "C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe" -S localhost:8081 public/index.php
```

> Keep this terminal open while developing. Stop with Ctrl+C.

---

## Creating the first admin user

1. Sign up via the React app or directly:

```powershell
Invoke-RestMethod -Uri "http://localhost:8081/api/auth/signup" `
  -Method POST -ContentType "application/json" `
  -Body '{"username":"admin","email":"admin@example.com","password":"yourpassword"}'
```

2. Promote to admin in HeidiSQL / phpMyAdmin:

```sql
UPDATE users SET verified = 1 WHERE username = 'admin';
INSERT INTO user_roles (user_id, role)
  SELECT id, 'ROLE_ADMIN' FROM users WHERE username = 'admin';
```

---

## Connecting the React app

In `document-management/.env.local`:

```
REACT_APP_API_URL=http://localhost:8081
```

Restart the React dev server after changing this file.

---

## Deploying to Hostinger

See `.env.production` for the production database credentials.

Steps:
1. Upload the entire `php-server/` folder to the server (SCP or file manager)
2. SSH in and run `composer install --no-dev --optimize-autoloader`
3. Copy `.env.production` contents into `.env` on the server
4. Set a strong `JWT_SECRET` (min 32 characters)
5. Import `database/schema.sql` in phpMyAdmin
6. Point the subdomain document root to `php-server/public/`

---

## API endpoints

| Method | Path | Auth | Description |
|--------|------|------|-------------|
| POST | `/api/auth/signup` | Public | Register new user |
| POST | `/api/auth/signin` | Public | Login, returns JWT |
| POST | `/api/auth/signout` | JWT | Invalidate token |
| GET | `/api/admin/users` | Admin | List all users |
| POST | `/api/admin/users` | Admin | Create user (pre-verified) |
| PUT | `/api/admin/users/{id}/verify` | Admin | Verify a user |
| PUT | `/api/admin/users/{id}/role` | Admin | Update user roles |
| DELETE | `/api/admin/users/{id}` | Admin | Delete user |
| GET | `/api/organizations` | JWT | List organisations |
| POST | `/api/organizations` | Admin | Create organisation |
| PUT | `/api/organizations/{id}` | Admin | Update organisation |
| PATCH | `/api/organizations/{id}/name` | Admin | Rename organisation |
| DELETE | `/api/organizations/{id}` | Admin | Delete organisation |
| GET | `/api/categories/dashboard` | JWT | User's dashboard categories |
| GET | `/api/categories/available` | JWT | Categories not on dashboard |
| POST | `/api/categories` | Admin | Create category |
| PUT | `/api/categories/{id}` | Admin | Rename category |
| DELETE | `/api/categories/{id}` | Admin | Delete category |
| PUT | `/api/categories/dashboard` | JWT | Reorder dashboard |
| POST | `/api/categories/{id}/add` | JWT | Add category to dashboard |
| DELETE | `/api/categories/{id}/remove` | JWT | Remove from dashboard |
| POST | `/api/links/category/{id}` | Admin | Create link |
| PUT | `/api/links/{id}` | Admin | Update link |
| DELETE | `/api/links/{id}` | Admin | Delete link |
| PUT | `/api/links/category/{id}/order` | JWT | Reorder links |
