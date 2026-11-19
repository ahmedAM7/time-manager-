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

React calls Laravel at `http://localhost:8000`. Laravel connects to MySQL at `mysql:3306` within the Docker network; MySQL is not exposed on a host port. Compose uses local development database passwords by default; to override them, set `MYSQL_PASSWORD` and `MYSQL_ROOT_PASSWORD` in the shell or a root Compose `.env` before first startup. These settings initialize a new MySQL volume only; changing them later does not change existing MySQL users. Never use the defaults in production.

After changing backend `.env` values, restart the backend with `docker compose up -d backend` so the container receives the new environment.

## Authentication

The React application uses Sanctum's session cookies: it obtains `/sanctum/csrf-cookie`, signs in at `POST /api/session/login`, and signs out at `POST /api/session/logout`. Requests to `/api/user` and other protected endpoints include the session cookie and, for state-changing requests, the CSRF header. Use the same hostname (`localhost`) for the frontend and backend.

For Postman, send `POST /api/login` with JSON containing `username` and `password`, then send the returned token using `Authorization: Bearer <token>`. `POST /api/logout` revokes the current bearer token. Session logout and token logout are separate; logging out of one does not revoke the other. When testing bearer tokens in Postman, avoid sending browser session cookies or a frontend Origin/Referer header: Sanctum gives a first-party session priority over a bearer token.

## Daily commands

```sh
docker compose up -d
docker compose logs -f
docker compose exec backend php artisan test
docker compose exec frontend npm test -- --watchAll=false --runInBand
docker compose down
```

`docker compose down` keeps the database in the `mysql_data` volume. Do not add `-v` unless you intentionally want to delete the database and dependency volumes. After changing dependency lockfiles, rebuild and update the corresponding dependency volume (for example, run `docker compose exec backend composer install` or `docker compose exec frontend npm ci`).

The dashboards are placeholders. Classroom, teacher, course, reservation, notification and statistics features have not been implemented yet. Future API routes must use server-side authorization and reservation ownership policies.
