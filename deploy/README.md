# Production Deployment

This project deploys to the VPS at `talker.click` with a dedicated production compose file: [`compose.prod.yml`](../compose.prod.yml).

## Flow

1. GitHub Actions runs on push to `main`.
2. CI installs Composer dependencies so `vendor/bin/sail` is available.
3. CI builds frontend assets with `./vendor/bin/sail npm run build`.
4. CI syncs `public/build` to `/home/andy/apps/talker/public/build` so the server uses prebuilt Vite assets.
5. CI runs [`deploy/remote-deploy.sh`](./remote-deploy.sh) on the VPS.
6. The deploy script updates the checked-out repository with:
   - `git fetch origin main`
   - `git reset --hard origin/main`
7. The deploy script rebuilds containers with `docker compose -f compose.prod.yml up -d --build --remove-orphans`, then runs:
   - `php artisan optimize:clear`
   - `php artisan migrate --force`

## Required GitHub Secrets

- `DEPLOY_HOST`: VPS hostname or IP.
- `DEPLOY_PORT`: SSH port. Usually `22`.
- `DEPLOY_USER`: SSH user on the VPS.
- `DEPLOY_SSH_KEY`: private SSH key used by GitHub Actions.
- `DEPLOY_KNOWN_HOSTS`: output of `ssh-keyscan -p <port> <host>`.
- `DEPLOY_PATH`: target app path on the VPS, for example `/home/andy/apps/talker`.

## Server Expectations

- A production `.env` file already exists at `${DEPLOY_PATH}/.env`.
- The production repository is already cloned at `${DEPLOY_PATH}` and has `origin` pointing to this GitHub repo.
- Docker and the Docker Compose plugin are installed on the VPS.
- Host Nginx proxies `talker.click` to `127.0.0.1:8080`.
- Let’s Encrypt remains managed on the host.

## Production Services

- `laravel`: exposed only on `127.0.0.1:8080:80`
- `pgsql`: internal only
- `speaker-verification`: internal only

`compose.prod.yml` is standalone. Production does not use compose overrides or merge behavior.
