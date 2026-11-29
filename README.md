# Time Manager — development setup

This development setup runs React, Laravel, and MySQL in Docker. It is not a production deployment configuration.

## First run

1. Install and start Docker Desktop.
2. If `salle_reserve_back/.env` does not exist, copy `salle_reserve_back/.env.example` to `salle_reserve_back/.env`. Do not overwrite an existing `.env` or change an existing application key.
3. From the project root, run:

   ```sh
   docker compose up --build -d
   ```

4. If `APP_KEY` is empty in the backend `.env`, generate it **once**:

   ```sh
   docker compose exec backend php artisan key:generate
   ```

5. Create the tables and the first administrator:

   ```sh
   docker compose exec backend php artisan migrate
   docker compose exec backend php artisan user:create-initial-admin
   ```

   The command asks for a username and password interactively and refuses to create another initial admin if one already exists. There are no default user credentials and no public registration endpoint.
6. Open <http://localhost:3000> and sign in. Use `localhost` consistently, not `127.0.0.1`, for browser access so the session and CSRF cookies work.

React calls Laravel at `http://localhost:8000`. Laravel connects to MySQL at `mysql:3306` within the Docker network. For MySQL Workbench on the same computer, select **Standard TCP/IP**, host `127.0.0.1`, port `3307`, username `salle_user`, and default schema `salle_reserve`. Use the database user's password (`MYSQL_PASSWORD` from initial setup); XAMPP is not required. The published port is bound to loopback only. Compose uses local development database passwords by default; to override them, set `MYSQL_PASSWORD` and `MYSQL_ROOT_PASSWORD` in the shell or a root Compose `.env` before first startup. These settings initialize a new MySQL volume only; changing them later does not change existing MySQL users. Never use the defaults in production.

After changing backend `.env` values, restart the backend with `docker compose up -d backend` so the container receives the new environment.

## Authentication

The React application uses Sanctum's session cookies: it obtains `/sanctum/csrf-cookie`, signs in at `POST /api/session/login`, and signs out at `POST /api/session/logout`. Requests to `/api/user` and other protected endpoints include the session cookie and, for state-changing requests, the CSRF header. Use the same hostname (`localhost`) for the frontend and backend.

For Postman, send `POST /api/login` with JSON containing `username` and `password`, then send the returned token using `Authorization: Bearer <token>`. `POST /api/logout` revokes the current bearer token. Session logout and token logout are separate; logging out of one does not revoke the other. When testing bearer tokens in Postman, avoid sending browser session cookies or a frontend Origin/Referer header: Sanctum gives a first-party session priority over a bearer token.

An administrator deactivating a teacher profile (`PUT /api/enseignants/{id}` with `{"actif": false}`) also disables its linked teacher login and revokes its bearer tokens. Existing browser sessions lose access on their next protected request and remain invalid after reactivation. Setting `actif` back to `true` re-enables the linked login, but the teacher must sign in again. Profiles and reservation history are preserved. Deleting an eligible profile also disables (but does not delete) its linked teacher account; deletion is refused when there is reservation history.

An admin can create a teacher profile and its login together by supplying `username`, `password`, and `password_confirmation` to `POST /api/enseignants`, or add a login to an existing active unlinked profile with `POST /api/enseignants/{id}/account`. Passwords require at least eight characters and are stored hashed. These accounts must change their password on first sign-in: `POST /api/password` requires `current_password`, `password`, and `password_confirmation`. Protected API routes are blocked until then, except current-user, password-change and logout routes. Changing a password revokes bearer tokens and invalidates other browser sessions; an active browser session can continue after the change. Existing profiles and accounts are not forced to change their passwords. No password is sent by email; the admin must communicate temporary credentials securely.

Admins manage directories and consult reservations and the timetable in read-only mode. Planning managers (`responsable`) can book for any teacher. Teachers (`enseignant`) can book only for themselves and manage only reservations assigned to their linked profile. Admin attempts to create, update or cancel reservations return HTTP 403, even for bookings they previously created.

Reservations use the `Africa/Casablanca` timezone. Create and update requests accept dates as `YYYY-MM-DD` and times as `HH:MM`; the start must be strictly in the future. Already-started reservations remain viewable but cannot be edited or cancelled.

## Timetable API

Authenticated admins, planning managers, and teachers can call `GET /api/timetable?start_date=2026-11-01&end_date=2026-11-30`. Dates are inclusive and the range must be between 1 and 62 days, covering normal weekly and monthly views. Optional `salle_id` and `enseignant_id` filters can be used together. Only confirmed reservations appear; cancelled reservations remain in `GET /api/reservations`.

Each event contains its ID, local `start` and `end` values, and the room, course, and teacher names/IDs. Times are ISO-style local wall times without an offset; calendar clients must interpret them using the response's `timezone` (`Africa/Casablanca`). Emails, creator accounts, and teacher account links are not included. Timetable visibility does not grant permission to change a reservation.

## Paginated lists

`GET /api/salles`, `/api/enseignants`, `/api/cours`, and `/api/reservations` return 10 items by default. Use `?page=2&per_page=20` to choose a page and page size. `per_page` must be an integer from 1 to 50; `page` must be an integer from 1 to 1,000,000. Invalid values return a 422 validation response.

The existing named list (such as `salles`) remains an array, and the response now includes `pagination` with `current_page`, `per_page`, `total`, `last_page`, `from`, `to`, `previous_page_url`, and `next_page_url`. A page beyond the last returns an empty array and null `from`/`to`. Clients that previously expected all items must request additional pages. Reservation history still includes cancelled entries; `/api/timetable` remains a separate unpaginated date-range endpoint.

### Classroom search and filters

`GET /api/salles` accepts optional `search` (partial classroom name or location), `statut` (`disponible`, `maintenance`, or `inactive`), and `min_capacite` (positive integer). Filters can be combined with pagination, for example `GET /api/salles?search=Bloc%20A&statut=disponible&min_capacite=30&page=1&per_page=10`. Invalid or empty filter values return a 422 validation response. `%`, `_`, and `!` in search text are treated as literal characters, not SQL wildcards. Case and accent matching depend on the database collation.

### Teacher search

`GET /api/enseignants?search=Sara` searches teacher first and last names. Two-word searches support first-name/last-name or last-name/first-name order. Administrators and planning managers can also search by email; teachers cannot search by email or receive email/account-link fields. The filter works with `page` and `per_page`, and invalid or empty searches return 422. SQL wildcard characters are treated literally; case and accent matching depend on the database collation.

### Course search

An active teacher with a linked profile can add a course from **Cours → Ajouter un cours** (`POST /api/cours`, with `nom` and optional `description`). The server links the new course to the signed-in teacher. It appears in the shared course catalogue and reservation picker. The teacher can edit or delete their own courses and view the rest. Admins can manage all courses; the responsable has read access. Courses with reservation history cannot be deleted.

`GET /api/cours?search=Math` searches course names by partial text and works with `page` and `per_page`. Empty or invalid searches return 422. `%`, `_`, and `!` are treated literally; case and accent matching depend on the database collation.

### Reservation filters

`GET /api/reservations` accepts optional `start_date` and `end_date` (inclusive, `YYYY-MM-DD`), `salle_id`, `enseignant_id`, and `statut` (`confirmee` or `annulee`). Date bounds can be used independently; if both are supplied, the end cannot precede the start. Room and teacher IDs must exist. Filters can be combined with pagination, for example `GET /api/reservations?start_date=2027-05-01&end_date=2027-05-31&statut=confirmee&per_page=10`. Invalid filters return 422. Without a status filter, confirmed and cancelled reservations remain visible. The separate timetable endpoint retains its own date-range rules.

Authenticated teachers can use `GET /api/mes-reservations` with the same filters and pagination to see only reservations assigned to their linked teacher profile, including those created by another user. The server derives ownership from the authenticated account; supplying another teacher ID cannot expand the results. An account without a linked profile receives an empty list. Creator account fields are not included.

### API messages and temporary pop-ups

Action responses generally include a `message` that the frontend can display temporarily; existing resource fields are unchanged. Session logout remains a `204 No Content` response, so the frontend can provide its own success text. API errors are returned as JSON even without an `Accept: application/json` header. Typical error statuses include `401` (unauthenticated), `403` (forbidden), `404` (not found), `409` (conflict), and `422` (invalid input or state). Validation responses also include field-specific `errors`; other error responses may only contain `message`. The React pop-up is not implemented yet, and no notification history or email is created.

## Isolated MySQL reservation concurrency checks

The regular Laravel tests use SQLite and do not verify MySQL row locking. To run the separate concurrency checks, start a **new, dedicated** Compose project name, for example:

```sh
docker compose -p tm-reservation-race -f compose.concurrency.yaml up --build --abort-on-container-exit --exit-code-from test
docker compose -p tm-reservation-race -f compose.concurrency.yaml down
```

The test Compose file creates a separate MySQL service with a temporary in-memory filesystem, no published ports, and no development database volume. It runs two independent Laravel request processes against a fresh `tm_concurrency` database. Do not use an existing project name for this command. Never point the test runner at a development or production database. The check covers competing creates for the same classroom and the same teacher; it is not exhaustive proof of all concurrency cases.

## Daily commands

```sh
docker compose up -d
docker compose logs -f
docker compose exec backend php artisan test
docker compose exec frontend npm test -- --watchAll=false --runInBand
docker compose down
```

`docker compose down` keeps the database in the `mysql_data` volume. Do not add `-v` unless you intentionally want to delete the database and dependency volumes. After changing dependency lockfiles, rebuild and update the corresponding dependency volume (for example, run `docker compose exec backend composer install` or `docker compose exec frontend npm ci`).

The dashboards are placeholders. Backend classroom, teacher, course, reservation, and timetable APIs are implemented; statistics and the React action pop-ups are not implemented yet. The planned pop-ups are temporary and do not use a notification history or email. Future API routes must use server-side authorization and reservation ownership policies.
