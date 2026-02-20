# Local Development Setup

## Overview

The application has two backend options:
- **Spring Boot** (Java + PostgreSQL) — primary local dev server
- **PHP** (Laragon + MySQL) — mirrors the Hostinger production environment

---

## Option A: Spring Boot Backend (Primary Local Dev)

### Prerequisites
- Java 17+ (`java -version`)
- Maven 3.8+ (`mvn -version`)
- PostgreSQL 14+ (running on port 5432)
- Node.js 18+ and npm

### 1. Database Setup

Open pgAdmin or psql and create the database:
```sql
CREATE DATABASE wpfoss_db;
```

The schema is auto-managed by Hibernate (`spring.jpa.hibernate.ddl-auto=update`). Tables are created on first run.

### 2. Environment Variables

Create `server/.env` (or set system environment variables):
```
DB_USER=postgres
DB_PASSWORD=your_postgres_password
JWT_SECRET=your_long_random_secret_key_here
CORS_ORIGIN=http://localhost:3000
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=your_email@gmail.com
SMTP_PASS=your_app_password
SMTP_FROM=your_email@gmail.com
SMTP_FROM_NAME=Document Manager
APP_URL=http://localhost:3000
```

> For Gmail: enable 2FA and generate an App Password at myaccount.google.com/apppasswords

### 3. Run the Backend
```bash
cd server
mvn spring-boot:run
```
Server starts on **http://localhost:8081**

### 4. Run the Frontend
```bash
cd document-management
npm install
npm start
```
Frontend starts on **http://localhost:3000**

### 5. First Admin Account
1. Open http://localhost:3000 and sign up
2. Connect to PostgreSQL and run:
```sql
UPDATE users SET verified = true WHERE email = 'your@email.com';
INSERT INTO user_roles (user_id, role)
  SELECT id, 'ROLE_ADMIN' FROM users WHERE email = 'your@email.com';
```

---

## Option B: PHP Backend Locally with Laragon

Use this to replicate the Hostinger production environment for debugging.

### Prerequisites
- [Laragon](https://laragon.org/download/) (Full version — includes Apache, MySQL, PHP)
- PHP 8.1+ (select in Laragon menu)
- Composer (`composer -V`)
- Node.js 18+ and npm

### 1. Install Laragon
1. Download and install Laragon Full from laragon.org
2. Start Laragon
3. Click **Menu → PHP → 8.x** to ensure PHP 8.1+ is active

### 2. Place the PHP Server Files
Copy (or symlink) the `php-server/` folder into Laragon's web root:
```
C:\laragon\www\php-server\
```

### 3. Configure the Virtual Host Doc Root
Laragon automatically creates `http://php-server.test/` pointing to `C:\laragon\www\php-server\`.
Since the entry point is in `public/`, configure the doc root:

**Option 1 — Via Laragon UI:**
Menu → Apache → sites-enabled → add/edit the `php-server.test.conf`:
```apache
DocumentRoot "C:/laragon/www/php-server/public"
<Directory "C:/laragon/www/php-server/public">
    AllowOverride All
    Require all granted
</Directory>
```
Restart Apache in Laragon.

**Option 2 — PHP built-in server (quickest):**
```bash
cd C:\laragon\www\php-server
php -S localhost:8080 public/index.php
```
API available at **http://localhost:8080**

### 4. Install Dependencies
```bash
cd C:\laragon\www\php-server
composer install
```

### 5. Database Setup
Open **HeidiSQL** (bundled with Laragon) or use Laragon → Menu → HeidiSQL:
1. Connect to `127.0.0.1:3306` with user `root`, no password (Laragon default)
2. Create a new database: `wpfoss_db`
3. Select the database, click the **Query** tab
4. Paste and run the contents of `database/schema.sql`
5. Also run the `password_reset_tokens` table SQL:
```sql
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id         BIGINT       NOT NULL AUTO_INCREMENT,
    email      VARCHAR(255) NOT NULL,
    token      VARCHAR(64)  NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reset_token (token),
    KEY idx_reset_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### 6. Configure Environment
Copy `.env.production` to `.env` in the `php-server/` folder:
```bash
cp php-server/.env.production php-server/.env
```
Edit `php-server/.env`:
```
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=wpfoss_db
DB_USER=root
DB_PASS=
JWT_SECRET=your_local_jwt_secret

SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=your_email@gmail.com
SMTP_PASS=your_app_password
SMTP_FROM=your_email@gmail.com
SMTP_FROM_NAME=Document Manager

CORS_ORIGIN=http://localhost:3000
APP_URL=http://localhost:3000
```

### 7. Run the Frontend (pointing to PHP backend)
```bash
cd document-management
npm install
REACT_APP_API_URL=http://localhost:8080/index.php?_url= npm start
```
Or set it in `.env.local`:
```
REACT_APP_API_URL=http://localhost:8080/index.php?_url=
```

### 8. First Admin Account
1. Sign up at http://localhost:3000
2. In HeidiSQL, run:
```sql
UPDATE users SET verified = 1 WHERE email = 'your@email.com';
INSERT INTO user_roles (user_id, role)
  SELECT id, 'ROLE_ADMIN' FROM users WHERE email = 'your@email.com';
```

### 9. Test the API
```bash
curl -X POST http://localhost:8080/auth/signup \
  -H "Content-Type: application/json" \
  -d '{"username":"test","email":"test@test.com","password":"password123"}'
```

---

## Switching Between Backends

| Setting | Spring Boot | PHP (Laragon) |
|---|---|---|
| API Port | 8081 | 8080 |
| `.env.local` REACT_APP_API_URL | *(empty — uses relative)* | `http://localhost:8080/index.php?_url=` |
| Database | PostgreSQL | MySQL (Laragon) |
