# Auth system: PHP + MySQL + MongoDB + Redis

Flow: `register.html` -> `login.html` -> `profile.html`

| Layer | Used for |
|---|---|
| MySQL | username, email, password hash (PDO prepared statements) |
| MongoDB | profile: name, age, dob, contact, bio, interests |
| Redis | login sessions (`session:<token>`, sliding TTL) and login rate limiting |
| Bootstrap 5 + jQuery | responsive UI, AJAX calls (no page-reload form posts) |

## Run locally or on a server (Docker)
```bash
cp .env.example .env        # then edit every "change_me" value
docker compose up -d --build
# open http://localhost:8080
```

## Deploy
Any VPS with Docker (DigitalOcean, AWS Lightsail, Hetzner...):
1. `git clone` the repo, create `.env`, run `docker compose up -d --build`.
2. Put HTTPS in front (Caddy or Nginx + Let's Encrypt) and proxy to port 8080.
3. Only expose 80/443. MySQL, Mongo and Redis ports are not published.

## Without Docker
Needs PHP 8.1+ with `pdo_mysql`, `mongodb`, `redis` extensions, plus Composer:
`composer install`, import `sql/schema.sql`, set hosts in `.env` to `127.0.0.1`, serve the folder with Apache/Nginx.

## Security notes
- Passwords: `password_hash` (bcrypt). Secrets live in `.env`, which is blocked by `.htaccess` and git-ignored.
- All SQL uses prepared statements. Input is trimmed, length-limited, validated, and `strip_tags` is applied to free text; the front end renders with `.text()`.
- Session token is random 256-bit, stored in Redis only; sent as `X-Auth-Token` from `localStorage`. Logout deletes it server side.
- Login is limited to 5 attempts per 15 minutes per IP + account name.
- For production also: serve over HTTPS only, add auth to MongoDB, and consider a strict Content-Security-Policy.

## Account recovery
`forgot.html` -> email with a one-time link -> `reset.html`. The link is valid for 15 minutes and works once.
Only a hash of the token is kept in Redis. Resetting a password signs the user out on every device.
- `MAIL_MODE=log`: the link is written to the app log (`docker compose logs app`). With `APP_ENV=local` it is also shown on the page.
- `MAIL_MODE=smtp`: real email through your SMTP provider (fill the `SMTP_` lines in `.env`).

## Validation (browser and server use the same rules)
- Username 3-30 letters, numbers, underscores. Email valid, max 254.
- Password 8-72 characters with a letter and a number, and not containing the username.
- Full name 2-80 letters. Date of birth valid, not in the future, age 13-120. Age is calculated from the date of birth.
- Contact number 7-15 digits (optional). Up to 10 interests of 2-30 characters. Bio up to 500 characters.
