# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

A task management app built for learning: Laravel 13 + Vue (Inertia) + Docker, developed on WSL. Docs are in Japanese: `README.md` (overview, diagrams, startup, tests), `docs/aws.md` (Terraform, deploy, operations) and `docs/setup.md` (setting up a new PC).

Routes return `Inertia::render('Name', props)`, which renders `resources/js/Pages/Name.vue` inside the single Blade template `resources/views/app.blade.php`. Tasks have CRUD (`TaskController`). Registration and login are hand-written on Laravel's `Auth` (`Http/Controllers/Auth`, no Fortify or starter kit), and all task routes require login. Every logged-in user sees all tasks, but only the creator (`tasks.user_id`) can edit or delete one: `TaskPolicy` decides, and the `can` middleware in `routes/web.php` enforces it before validation. `user_id` is deliberately not fillable; create tasks through `$user->tasks()`.

`Services/PrioritySuggester` asks Ollama (on the host, `OLLAMA_URL`) for a task priority; the form fills in the answer but never saves it. An empty `OLLAMA_URL` hides the feature, which is how production runs. Tests never call the real Ollama: PHPUnit fakes HTTP, and the E2E image points to an unreachable URL.

`routes/ai.php` registers a local (stdio) MCP server, `App\Mcp\Servers\TaskServer`, with tools to list and create tasks; `.mcp.json` lets Claude Code start it in the `app` container. It has no authentication (created tasks belong to the user in `MCP_USER_EMAIL`), so never register it with `Mcp::web`. MCP input skips Laravel's trim/empty-to-null middleware, so tools normalize it themselves, and creation reuses `TaskRequest`'s rules.

## Commands

PHP and Composer are deliberately not installed on the host. Run them in the `app` container; do not install PHP on the host.

```bash
docker compose up -d                                  # app on http://localhost:8000, plus Vite (5173) and MySQL
docker compose exec app php artisan migrate
docker compose exec app php artisan test              # all tests
docker compose exec app php artisan test --filter=test_name
docker compose exec app php artisan test tests/Feature/ExampleTest.php
docker compose exec app vendor/bin/pint               # format (add --test to only check)
docker compose exec app composer require vendor/package
./e2e/run.sh                                         # browser E2E tests (args go to `playwright test`, e.g. -g 削除)
docker compose exec node npm run build                # production build
docker compose exec node npm install -D package
```

When running non-interactively, use `docker compose exec -T`.

Node runs only in the `node` service, which runs `npm install` and the Vite dev server on startup. The `app` image has no Node, so `composer setup` and `composer dev` do not work there.

CI (`.github/workflows/ci.yml`) runs PHPUnit, Pint and E2E as separate jobs on every PR and on pushes to `main`, using `docker/app/Dockerfile` and `./e2e/run.sh`. On `main`, a `deploy` job then runs `deploy/ci.sh`, which skips successfully when the AWS base does not exist. Runs on `main` are serialized, and re-running an outdated run refuses to deploy, so an older commit does not overwrite a newer one.

`.github/workflows/ai-review.yml` has Claude review each new PR using the 観点 in `.claude/skills/review-changes/SKILL.md`. The job running Claude has a read-only token and only Read/Grep/Glob; a separate job posts the comment. Keep that split.

## Environment

- `docker/app/Dockerfile` builds PHP 8.4 CLI, and the app is served by `php artisan serve` (no nginx or FPM). The repo is bind-mounted at `/var/www/html`. The container runs as UID 1000 so that generated files belong to the host user.
- Development uses MySQL 8.4: `.env.example` matches the credentials in `compose.yaml`. MySQL's port is not published to the host.
- `HandleInertiaRequests` encrypts Inertia's browser history only on HTTPS or localhost. Browsers cannot encrypt elsewhere, and enabling it there breaks page navigation. The `auth.user` prop it shares reaches every page, so keep it to what the screen shows.
- Inertia SSR is disabled in both `vite.config.js` and `AppServiceProvider`, because PHP and Node run in separate containers.
- `tests/TestCase.php` calls `withoutVite()`, so tests need no built assets.
- E2E tests (`e2e/`, Playwright) run in a separate Compose project (`compose.e2e.yaml`) with its own MySQL and built assets. Source is copied into the image, not mounted, so it never touches the dev database or `public/hot`. `auth.setup.js` registers a user first, and `tasks.spec.js` reuses its saved login. Keep the Playwright version identical in `e2e/Dockerfile` and `e2e/package.json`.
- PHPUnit tests use in-memory SQLite (`phpunit.xml`), not MySQL, so MySQL-specific SQL in migrations or queries can behave differently in tests.
- Sessions, cache and queue all use the `database` driver, so the app needs migrations to have run. No queue worker runs in Compose; queued jobs wait until `php artisan queue:work` is run.
- `.npmrc` sets `ignore-scripts=true`, so npm packages' install scripts do not run.

## AWS (`infra/`)

Terraform, run on the host (not in a container). State is in S3. `infra/bootstrap/` holds what must survive `terraform destroy` (the state bucket and the GitHub OIDC role); never destroy it. `terraform fmt`, `validate` and `plan` are safe to run; never run `apply` or `destroy` without the user's approval. PRs that touch `infra/` run `.github/workflows/terraform.yml`, which comments a value-free summary of the plan using a read-only role; new resource types may need read permissions added in `infra/bootstrap/github.tf`. The repo is public, so never print raw plan output, the account ID or IP addresses in workflows. `infra/terraform.tfvars` holds the user's IP address and is gitignored; never commit it.

## Deploy (`docker/prod/`, `deploy/`)

One Fargate task runs nginx and PHP-FPM (they share `127.0.0.1`). `docker/prod/Dockerfile` builds both images and its `.dockerignore` is an allowlist, so new top-level directories must be added there. `deploy/` holds the ecspresso v3 config; its jsonnet files read resource IDs from the Terraform state in S3 (use double quotes for indexed resources: `aws_subnet.public["a"]`). Never run `deploy/push.sh` or `ecspresso` commands that change AWS without the user's approval.

## Laravel Boost

Laravel Boost is not installed yet. The skeleton recommends installing it before making application changes:

```bash
docker compose exec app composer require laravel/boost --dev
docker compose exec app php artisan boost:install
```

`boost:install` is interactive and writes its own guidelines into the agent files. Keep the Docker instructions above when it does.
