# Production Deployment

## Flow

1. GitHub Actions runs on push to `main`.
2. CI runs natively on GitHub Actions:
   - PHP 8.4
   - PostgreSQL service
   - Node 22
   - Python 3.11 virtualenv
3. CI installs dependencies, runs migrations, builds frontend assets, installs Python speaker-service dependencies, and runs the test suite.
4. CI syncs `public/build` to `/home/andy/apps/talker/public/build`.
5. CI runs [`deploy/remote-deploy.sh`](./remote-deploy.sh) on the VPS.
6. The deploy script updates the checked-out repository with:
   - `git fetch origin main`
   - `git reset --hard origin/main`
7. The deploy script runs:
   - `composer install --no-dev`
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
- PHP, Composer, PostgreSQL access, and the Python runtime are installed directly on the VPS.
- Host Nginx proxies to the native Laravel runtime already configured on the server.
- Let’s Encrypt remains managed on the host.

## Notes

- The CI workflow verifies Python dependencies for `python/speaker_verification`, but it does not start the speaker verification service in CI.
- Python service process management on the VPS remains host-specific and is not changed by this refactor.
