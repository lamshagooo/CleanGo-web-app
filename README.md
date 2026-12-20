
# CleanGo – Cleaning Service Booking Application

## Project Description

CleanGo is a web application that connects customers
with professional cleaning service providers.

Customers can browse cleaners, view their profiles,
select cleaning services, and book appointments.

The application is developed as a university project
for the Web Programming course.

## Technologies

### Frontend
- HTML5
- CSS3
- JavaScript
- Bootstrap 5
- Single Page Application (SPA)

### Backend
- PHP
- FlightPHP REST API
- MySQL
- PDO
- JWT Authentication (firebase/php-jwt)
- OpenAPI / Swagger

## User Roles

### Guest (not logged in)
- Browse cleaners, cleaner profiles, services and reviews

### Customer
- Register and log in
- Book cleaning services and choose the address with the address search
- View and cancel own bookings
- Leave a review for a completed booking

### Cleaner
- Register and log in
- Create and edit own cleaner profile
- Choose which services they offer
- Confirm, complete or cancel own appointments

### Admin
- Full CRUD for all six entities in the Admin Dashboard
  (users, cleaner profiles, services, cleaner services, bookings, reviews)

## Database Design

The planned database contains six entities:

1. Users
2. CleanerProfiles
3. Services
4. CleanerServices
5. Bookings
6. Reviews

The draft Entity Relationship Diagram is available
in docs/CleanGoERD.png.

## Current Features – Milestone 4

- Registration and login with JWT tokens (`POST /auth/register`, `POST /auth/login`)
- Passwords hashed with `password_hash()`
- Reusable middleware in `backend/middleware`:
  - `AuthMiddleware` checks the `Authorization: Bearer <token>` header (401)
  - `RoleMiddleware` checks the user's role (403)
  - `RequestLogMiddleware` logs every response (method, path, status, user, role)
  - `ErrorMiddleware` turns errors into JSON (400, 404, 409, 500) and logs them
- Ownership checks in the services: customers only see their own bookings,
  cleaners only see bookings for their profile
- Logs in `backend/logs/info.log` and `backend/logs/error.log`
- Frontend connected to the API with `fetch()` for all six entities
- Role-based navigation and pages
- Address search (Nominatim) on the booking page

### Access rules

| Route | Who can use it |
|-------|----------------|
| `GET` services, cleaner-profiles, cleaner-services, `/cleaner-profiles/{id}/reviews` | Everyone (public) |
| `POST /auth/register`, `POST /auth/login` | Everyone (public) |
| `GET /auth/me`, `GET /locations/search` | Any logged-in user |
| `GET/PATCH /bookings`, `GET /bookings/{id}` | Logged in; only own bookings (admin: all) |
| `POST /bookings`, `POST /reviews` | Customer (own booking) or admin |
| `POST/PATCH /cleaner-profiles`, `POST/PATCH/DELETE /cleaner-services` | Cleaner (own profile) or admin |
| Everything else (users, service changes, deletes, reviews list) | Admin only |

401 = missing, invalid or expired token, or wrong password. 403 = logged in but not allowed.

### Demo accounts

All sample users have the password `Password123!`:

| Email | Role |
|-------|------|
| admin@example.com | admin |
| ema@example.com | customer |
| amila@example.com | cleaner |
| sara@example.com | cleaner |

## Features – Milestone 3

- Service classes with validation for all six entities
- REST API with FlightPHP (GET, POST, PATCH, DELETE) returning JSON
- OpenAPI documentation and Swagger UI at `/docs`
- Address search with OpenStreetMap Nominatim (`GET /locations/search`)

## Features – Milestone 1

- Responsive frontend layout
- SPA navigation using JavaScript
- Home page
- Cleaner listing
- Individual cleaner profiles
- Booking form with price estimation
- Login and registration forms
- My Bookings page
- Cleaner Dashboard
- Admin Dashboard
- Form validation

Since Milestone 4 all data comes from the database through the API.

## External API

Milestone 3 uses OpenStreetMap Nominatim to search for cleaning locations by address.
In Swagger, open `GET /locations/search`, choose **Try it out**, and enter a public
address such as `Vijecnica, Sarajevo`. The response contains up to five matches
with a display address, latitude, and longitude.

The public service is for manual searches using public addresses. Use no personal
or confidential addresses, autocomplete, or bulk requests. CleanGo limits requests
to one per second per server and displays OpenStreetMap attribution.
If the provider fails or times out, the API returns a short error message and
writes the problem to `backend/logs/error.log`. Successful searches are written
to `backend/logs/info.log`. The search needs a logged-in user.
Set the server environment variable `NOMINATIM_SEARCH_URL` to switch to another
compatible Nominatim server. The public endpoint requires no API key.
[Nominatim usage policy](https://operations.osmfoundation.org/policies/nominatim/)

## Project Structure

- frontend/ – User interface
- backend/ – PHP REST API, services, DAOs, Swagger and tests
- docs/ – ERD and AI usage documentation
- AGENTS.md – AI coding instructions
- README.md – Project documentation

## Running the Project Locally (Windows + XAMPP)

Tested requirements: PHP 8.0 or newer (XAMPP PHP 8.0.30 works), MySQL or
MariaDB, Composer. Apache is not needed. The commands below are for
PowerShell, run from the project folder (for example `C:\xampp\CleanGo-web-app`).
If the `php` command is not found, use `C:\xampp\php\php.exe` instead.

1. **Start MySQL** in the XAMPP Control Panel. These steps use port 3307.

2. **Back up the existing database** (recommended before every change):

   ```powershell
   C:\xampp\mysql\bin\mysqldump.exe -u root -h 127.0.0.1 -P 3307 cleango_db --result-file=cleango_backup.sql
   ```

3. **Update the database.**
   - Existing Milestone 3 database: run `database/milestone4.sql` once. It
     deletes nothing and can safely be run again.

     ```powershell
     cmd /c "C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 -P 3307 < database\milestone4.sql"
     ```

   - New database: import `database/cleango.sql` the same way (or with phpMyAdmin → Import).

4. **Configuration.** Copy `backend/config/config.example.php` to
   `backend/config/config.php` if it does not exist. Set the database values
   (port `3307`) and a `jwt_secret` of at least 32 characters:

   ```powershell
   php -r "echo bin2hex(random_bytes(32));"
   ```

5. **Install the libraries** (FlightPHP and firebase/php-jwt):

   ```powershell
   composer install
   ```

6. **Start the API** (terminal 1, keep it open):

   ```powershell
   php -S 127.0.0.1:8083 -t backend/public backend/public/index.php
   ```

7. **Start the frontend** (terminal 2, keep it open):

   ```powershell
   php -S 127.0.0.1:8080 -t frontend
   ```

8. Open http://127.0.0.1:8080 and log in with a demo account (see above).
   The frontend calls the API at `http://127.0.0.1:8083` (`API_URL` in
   `frontend/js/api.js`). The API sends CORS headers so the two ports can talk.

9. **Swagger UI:** http://127.0.0.1:8083/docs. Call `POST /auth/login`, copy the
   token, click **Authorize** and paste it. Swagger UI loads from a CDN and
   needs internet access.

### Testing each role in the browser

- **Guest:** open *Find Cleaners* and a cleaner profile without logging in.
  *Book Now* sends you to the login page. Opening `#admin-dashboard` also asks you to log in.
- **Customer** (`ema@example.com`): book a cleaner. Search an address
  (for example `Vijecnica, Sarajevo`) and click a result, or type the address yourself.
  In *My Bookings*, cancel a pending booking and review a completed one.
  Opening `#admin-dashboard` shows "Access denied".
- **Cleaner** (`amila@example.com`): in *Cleaner Dashboard* confirm, complete
  or cancel appointments, edit the profile and tick the offered services.
  A new cleaner can register on the *Sign up* page and create a profile here.
- **Admin** (`admin@example.com`): in *Admin Panel* change user roles,
  cleaner rates, service prices, cleaner-service pairs, booking status and
  review ratings, add services and assign services, and delete records.
  Records that other records still use cannot be deleted. The page then shows
  the API's error message.

### Running the tests

Use a test database loaded with `database/cleango.sql`. The tests log in with
the demo accounts and create and remove their own records.

```powershell
php backend/tests/smoke.php http://127.0.0.1:8083 crud
```

This checks login, registration, 401 and 403 responses, ownership rules and
CRUD for all six entities.

For repeatable location tests, start the local fake provider in one terminal.

```powershell
php -S 127.0.0.1:8084 -t backend/tests backend/tests/nominatim_stub.php
```

Start another API instance pointing to the fake provider in a second terminal.

```powershell
$env:NOMINATIM_SEARCH_URL = 'http://127.0.0.1:8084/search'
php -S 127.0.0.1:8085 -t backend/public backend/public/index.php
```

Run the test from a third terminal.

```powershell
php backend/tests/smoke.php http://127.0.0.1:8085 locations
```

### Logs

- `backend/logs/info.log` – every request (method, path, status code, user and
  role), successful logins, registrations and successful external API calls
- `backend/logs/error.log` – failed logins, 401 and 403 requests, database
  errors, server errors and external API failures

Passwords and tokens are never written to the logs. Log files are ignored by Git.

## Future Development

Milestone 5:
- Final validation
- Deployment
- Final documentation

## AI Usage

AI assistance is documented in docs/AI_LOG.md.

## Deployment

Not deployed yet.
