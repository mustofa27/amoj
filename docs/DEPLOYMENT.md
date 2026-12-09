# AMOJ Linux VPS Production Deployment Guide

This guide covers deploying **AMOJ** (Laravel 12 + PostgreSQL 16 + Redis + Judge0 CE + Dolos AST + Caddy HTTPS) on a single **Ubuntu 22.04 / 24.04 LTS** server sized for **30–80 concurrent students**.

## 1. Recommended VPS Sizing
- **CPU**: 4–8 vCPU (C++ compilation during exam bursts scales directly with CPU cores)
- **RAM**: 8–16 GB RAM
- **Disk**: 80+ GB SSD
- **Firewall**: Allow only `22/tcp` (SSH), `80/tcp`, and `443/tcp`. Never expose Judge0 (`2358`), Dolos (`3005`), Postgres (`5432`), or Redis (`6379`).

## 2. Critical Prerequisite: Judge0 `isolate` & Linux cgroups
Judge0 CE 1.13.1 uses IOI's `isolate` sandbox, which expects cgroup v1 compatibility on Ubuntu 22.04/24.04:

```bash
# Inspect kernel parameters
grep GRUB_CMDLINE_LINUX /etc/default/grub
```

If Judge0 workers report `cgroup` errors in `docker logs amoj-judge0-workers`, add `systemd.unified_cgroup_hierarchy=0` to `GRUB_CMDLINE_LINUX` in `/etc/default/grub`, then run:

```bash
sudo update-grub
sudo reboot
```

## 3. Install Docker & Clone AMOJ

```bash
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER
# Log out & back in, then deploy into /opt/amoj
```

## 4. Configure Production Secrets

1. Copy `.env.example` to `.env` and set production values:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://judge.your-university.ac.id`
   - `AMOJ_DOMAIN=judge.your-university.ac.id`
   - `DB_CONNECTION=pgsql`, `DB_HOST=postgres`, `DB_DATABASE=amoj`, `DB_USERNAME=amoj`, `DB_PASSWORD=<strong-password>`
   - `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`
   - `JUDGE0_AUTH_TOKEN=<strong-random-token>`
   - `PLAGIARISM_DRIVER=dolos`
   - `DOLOS_AUTH_TOKEN=<strong-random-token>`
2. Update `docker/judge0/judge0.conf`:
   - Set `AUTHN_TOKEN` to match `JUDGE0_AUTH_TOKEN` in `.env`
   - Set strong `REDIS_PASSWORD` and `POSTGRES_PASSWORD` (matching `JUDGE0_DB_PASSWORD` in `.env`)
   - Tune `COUNT=4` (use `COUNT=2` on 4 vCPU or `COUNT=4..6` on 8 vCPU).

## 5. Build Frontend & Launch Production Stack

```bash
# Build Vite production assets (Vue 3 + KaTeX + Monaco Editor)
npm ci && npm run build

# Start all services behind Caddy automatic HTTPS
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build

# Run migrations, seed languages, and optimize Laravel caches
docker compose exec app php artisan key:generate --force
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --class=LanguageSeeder --force
docker compose exec app php artisan optimize
```

## 6. Pre-Exam Verification Checklist (Run Before Every Midterm/Final)

```bash
# 1. Verify DB, Storage, Judge0 CE, and Dolos AST sidecar
docker compose exec app php artisan amoj:health --strict

# 2. Verify real C++ compilation & execution in Judge0 isolate sandbox
docker compose exec app php artisan judge0:ping --smoke-test

# 3. Stress-test 80 simultaneous C++ submissions to confirm queue latency
docker compose exec app php artisan amoj:load-test --count=80
```

## 7. Automated Daily Backups

```bash
chmod +x /opt/amoj/scripts/backup.sh /opt/amoj/scripts/restore.sh
crontab -e
# Add:
0 2 * * * /opt/amoj/scripts/backup.sh >> /var/log/amoj-backup.log 2>&1
```

## 8. Poltera SSO Integration (`https://sso.poltera.ac.id`)

1. Register AMOJ in the **Poltera SSO Admin Panel**:
   - **Name**: `AMOJ Online Judge`
   - **Redirect URI (`redirect_uri`)**: `https://amoj.poltera.ac.id/auth/sso/callback`
   - **Backchannel Logout URI (`backchannel_logout_uri`)**: `https://amoj.poltera.ac.id/auth/sso/logout`
   - **Post-Logout Redirect URIs (`post_logout_redirect_uris`)**: `https://amoj.poltera.ac.id/login`
   - **Allowed Scopes**: `openid`, `profile`, `email`
   - **Allowed User Types**: `student` and `employee`
   - **Role Assignments**: assign the application-scoped lecturer / TA / student roles allowed to access AMOJ.
2. Add the generated credentials to `/opt/amoj/.env`:
   ```dotenv
   SSO_ENABLED=true
   SSO_ALLOW_LOCAL_LOGIN=true
   SSO_BASE_URL=https://sso.poltera.ac.id
   SSO_CLIENT_ID=<YOUR_CLIENT_ID>
   SSO_CLIENT_SECRET=<YOUR_CLIENT_SECRET>
   SSO_REDIRECT_URI=https://amoj.poltera.ac.id/auth/sso/callback
   SSO_SCOPES="openid profile email"
   SSO_FRONTCHANNEL_LOGOUT=true
   SSO_POST_LOGOUT_REDIRECT_URI=https://amoj.poltera.ac.id/login
   SSO_TRIGGER_BACKCHANNEL_LOGOUT=true
   SSO_BACKCHANNEL_MAX_SKEW_SECONDS=300
   ```
3. Refresh Laravel config cache:
   ```bash
   docker compose exec app php artisan optimize:clear
   docker compose exec app php artisan optimize
   ```
