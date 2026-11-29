# KinoMonster

A cinema website: browse movies, watch trailers, book seats for a showtime, leave reviews. Administrators manage movies, showtimes, users and bookings and see statistical reports.

## Requirements

- PHP 8.1 or newer with `pdo_pgsql` enabled
- PostgreSQL 15 or newer

## Local database setup

Each developer should use their own local PostgreSQL database. Do not commit database passwords.

1. Create a PostgreSQL login role and database:

   ```sql
   CREATE ROLE kinomonster_app LOGIN PASSWORD '12345';
   CREATE DATABASE kinomonster OWNER kinomonster_app;
   ```

2. Create the tables and load the test data (from the `Kinomonster` directory):

   ```bash
   psql -h 127.0.0.1 -U kinomonster_app -d kinomonster -f database/schema.sql
   psql -h 127.0.0.1 -U kinomonster_app -d kinomonster -f database/seed.sql
   ```

   `schema.sql` recreates all tables from scratch, so run it again (together with `seed.sql`) whenever you need a clean database.

3. Copy the local configuration template and put your database password in it (this file is ignored by Git):

   ```bash
   cp config/database.local.php.example config/database.local.php
   ```

   Windows PowerShell: `Copy-Item config/database.local.php.example config/database.local.php`

Example configuration:

```php
<?php

return [
    'host' => '127.0.0.1',
    'port' => '5432',
    'database' => 'kinomonster',
    'user' => 'kinomonster_app',
    'password' => '12345',
];
```

## Run locally

From the `Kinomonster` directory:

```bash
php -m | grep pgsql        # should list pdo_pgsql
php -S localhost:8000
```

Open <http://localhost:8000/project.php>.

Live Server cannot execute the PHP endpoints, so use the PHP development server.

## Test accounts

Created by `database/seed.sql`:

| Role | Email | Password |
|---|---|---|
| Administrator | admin@kinomonster.kz | Admin123! |
| User | user@kinomonster.kz | User1234! |
| Other users | e.g. dias@example.com | password123 |

To make another account an administrator:

```sql
UPDATE users SET role = 'admin' WHERE email = 'someone@example.com';
```

Then log out and log in again.

## Database

`database/schema.sql` — 10 related tables:

| Table | Purpose |
|---|---|
| `users` | accounts and roles (`user` / `admin`) |
| `password_reset_tokens` | password reset links |
| `genres` | movie genres |
| `movies` | movies, posters, YouTube trailers |
| `movie_genres` | movie ↔ genre (many-to-many) |
| `halls` | cinema halls and capacity |
| `showtimes` | sessions: movie, hall, time, price |
| `bookings` | bookings and their status |
| `booking_seats` | seats in a booking (one active seat per showtime) |
| `reviews` | ratings 1–5 and comments |

`database/seed.sql` — test data: 27 movies with trailers, showtimes for the last 30 and next 14 days, users, bookings and reviews.

`database/queries.sql` — 10 report queries (JOIN, LEFT JOIN, subqueries, aggregates, GROUP BY / HAVING, date-based statistics). They are shown in the admin panel → Reports.

## Main pages

- `project.php` — home page with carousel, trailers and movie catalog.
- `pages/search.php` — live search, genre filter, sorting and pagination (`api/movies.php`, JSON).
- `pages/movie.php` — movie details, trailer, showtime and seat selection, reviews (`api/reviews.php`, JSON).
- `pages/profile.php` — user info, Edit Profile, booking history, Log Out.
- Admin panel (administrators only, one sidebar menu):
  - `pages/admin.php` — dashboard, users (delete), bookings (change status).
  - `admin-movies.php` — create, edit, deactivate/restore and delete movies; manage showtimes.
  - `pages/admin-reports.php` — 10 statistical reports.

## Local password reset

The password reset flow works without an email server during local development:

1. Open `pages/forgot-password.php` and submit the account email.
2. Follow the local development link shown on the page.
3. Choose a new password within 30 minutes.

Reset links are single-use. Only a SHA-256 hash of each token is stored in the
`password_reset_tokens` table. In production, send the same link by email instead
of displaying it on the page.

## Testing

Test cases are described in [`TESTING.md`](TESTING.md).
