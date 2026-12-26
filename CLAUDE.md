# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

A task management app built for learning: Laravel 13 + Vue (Inertia) + Docker, developed on WSL. The README is a Japanese environment-setup memo written for repeating the setup on a new PC.

The code is still the stock Laravel skeleton. Vue and Inertia are the intended stack but are **not installed yet**; the only page is the Blade `welcome` view.

## Commands

PHP and Composer are deliberately not installed on the host. Run them in the `app` container; do not install PHP on the host.

```bash
docker compose up -d                                  # app on http://localhost:8000, plus MySQL
docker compose exec app php artisan migrate
docker compose exec app php artisan test              # all tests
docker compose exec app php artisan test --filter=test_name
docker compose exec app php artisan test tests/Feature/ExampleTest.php
docker compose exec app vendor/bin/pint               # format (add --test to only check)
docker compose exec app composer require vendor/package
```

When running non-interactively, use `docker compose exec -T`.

Node is not in the `app` image and there is no Node service in `compose.yaml`, so `npm run dev` / `npm run build` (Vite 8, Tailwind 4) need Node to be provided first. The same applies to `composer setup`, which calls npm.

## Environment

- `docker/app/Dockerfile` builds PHP 8.4 CLI, and the app is served by `php artisan serve` (no nginx or FPM). The repo is bind-mounted at `/var/www/html`. The container runs as UID 1000 so that generated files belong to the host user.
- Development uses MySQL 8.4: `.env` needs `DB_CONNECTION=mysql`, `DB_HOST=db`, and the database credentials from `compose.yaml`. `.env.example` still has the SQLite default, so a fresh copy must be edited. MySQL's port is not published to the host.
- Tests use in-memory SQLite (`phpunit.xml`), not MySQL, so MySQL-specific SQL in migrations or queries can behave differently in tests.
- Sessions, cache and queue all use the `database` driver, so the app needs migrations to have run. No queue worker runs in Compose; queued jobs wait until `php artisan queue:work` is run.
- `.npmrc` sets `ignore-scripts=true`, so npm packages' install scripts do not run.

## Laravel Boost

Laravel Boost is not installed yet. The skeleton recommends installing it before making application changes:

```bash
docker compose exec app composer require laravel/boost --dev
docker compose exec app php artisan boost:install
```

`boost:install` is interactive and writes its own guidelines into the agent files. Keep the Docker instructions above when it does.
