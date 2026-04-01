# Production Deployment

This project deploys to the VPS at `talker.click` with a dedicated production compose file: [`compose.prod.yml`](../compose.prod.yml).

## Flow

1. GitHub Actions runs on push to `main`.
2. CI installs Composer dependencies so `vendor/bin/sail` is available.
3. CI builds frontend assets with `./vendor/bin/sail npm run build`.
4. CI syncs `public/build` to `/home/andy/apps/talker/public/build` so the server uses prebuilt Vite assets.
5. CI builds and pushes three production images to GHCR:
   - Laravel app from [`docker/app/production/Dockerfile`](../docker/app/production/Dockerfile)
   - PostgreSQL from [`docker/pgsql/Dockerfile`](../docker/pgsql/Dockerfile)
   - speaker-verification from [`python/speaker_verification/Dockerfile`](../python/speaker_verification/Dockerfile)
6. CI runs [`deploy/remote-deploy.sh`](./remote-deploy.sh) on the VPS.
7. The deploy script updates the checked-out repository with:
   - `git fetch origin main`
   - `git reset --hard origin/main`
8. The deploy script logs into GHCR, pulls all prebuilt images, runs `docker compose -f compose.prod.yml up -d --remove-orphans`, then runs:
   - `php artisan optimize:clear`
   - `php artisan migrate --force`

## Required GitHub Secrets

- `DEPLOY_HOST`: VPS hostname or IP.
- `DEPLOY_PORT`: SSH port. Usually `22`.
- `DEPLOY_USER`: SSH user on the VPS.
- `DEPLOY_SSH_KEY`: private SSH key used by GitHub Actions.
- `DEPLOY_KNOWN_HOSTS`: output of `ssh-keyscan -p <port> <host>`.
- `DEPLOY_PATH`: target app path on the VPS, for example `/home/andy/apps/talker`.
- `DEPLOY_GHCR_USERNAME`: username used by the VPS to pull the GHCR image.
- `DEPLOY_GHCR_TOKEN`: GHCR token with package read access for the VPS pull.

## GitHub Permissions

- Workflow job `deploy` needs `packages: write` to push the image to GHCR.
- The GHCR package must be readable by the VPS pull credentials. Public package visibility also works, but the current deploy flow assumes explicit login.

## Zero-Build Production

- The VPS no longer builds Laravel, PostgreSQL, or speaker-verification images.
- Production only pulls tagged GHCR images and runs containers.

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
