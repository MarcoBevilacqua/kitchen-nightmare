# Kitchen Nightmare — Project Guide for AI Agents

## Stack
The product is a **mobile app** (iOS and Android), backed by an **API-only Laravel backend**, in one monorepo:

| Part | Location | Stack |
|---|---|---|
| Backend API | repo root (`app/`, `routes/api.php`, …) | PHP 8.5 (Sail runtime), Laravel 13, Sanctum (token auth), Fortify (actions only, its routes are disabled), PostgreSQL 18 |
| Mobile app | `mobile/` | Expo (React Native) + TypeScript (strict), expo-router, TanStack Query, expo-secure-store |
| Specs | `specs/` | Spec-driven workflow (see below) |

- PostgreSQL 18 runs as service `pgsql` in `compose.yaml`; a `testing` database is created automatically.
- Backend tests: PHPUnit 12 (`tests/Feature`, `tests/Unit`). Static analysis: Larastan level 7. Style: Pint.
- Mobile tests: Jest (`jest-expo`) + React Native Testing Library. Lint: `expo lint`. Types: `tsc --noEmit`.
- There is **no web UI**: no Livewire, Blade pages, Vite or Tailwind. `routes/web.php` only holds links opened from emails.

## Running commands (Windows host, everything runs in Docker)
Never run `php`/`composer` on the host, because they are not installed. Use the app container:

| Task | Command |
|---|---|
| Start / stop | `docker compose up -d` / `docker compose down` |
| Artisan | `docker compose exec -T laravel.test php artisan <cmd>` |
| Composer | `docker compose exec -T laravel.test composer <cmd>` |
| Tests | `docker compose exec -T laravel.test php artisan test --compact` (add `--filter=Name`) |
| Lint (fix) | `docker compose exec -T laravel.test vendor/bin/pint --dirty` |
| Types | `docker compose exec -T laravel.test vendor/bin/phpstan analyse` |
| psql | `docker compose exec -T pgsql psql -U sail laravel` |
| Mobile: dev server | `cd mobile && npx expo start` (on the host) |
| Mobile: tests | `cd mobile && npm test` |
| Mobile: lint / types | `cd mobile && npm run lint` / `npm run typecheck` |

The mobile app reaches the API at `EXPO_PUBLIC_API_URL` (`mobile/.env`). From a physical phone or an Android
emulator, `localhost` is not the host: use the host's LAN IP (or `10.0.2.2` on the Android emulator).

> **Override for the Laravel Boost guidelines below:** wherever they say `vendor/bin/sail <x>`, run
> `docker compose exec -T laravel.test <x>` instead (e.g. `sail artisan` → `docker compose exec -T laravel.test php artisan`).
> Sail's script does not run on native Windows/Git Bash, only inside WSL2. Run `npm`/`npx` on the host, inside `mobile/`, never in the container.
> Boost's "only create documentation files if requested" rule does **not** apply to `specs/`, because writing specs is part of the workflow.

## Spec-driven workflow (mandatory for features)
Every non-trivial feature goes through `specs/` before any code is written:

1. **Specify:** `/spec-new <idea>` writes `specs/NNN-slug/spec.md` (WHAT and WHY, no implementation).
2. **Clarify:** open questions are resolved with the user, then the spec status becomes `approved`.
3. **Plan:** `/spec-plan NNN` writes `plan.md` (HOW: data model, migrations, API endpoints and resources, policies, mobile screens and API client).
4. **Tasks:** the plan is broken into `tasks.md`: small, ordered, test-first, each one traceable to an acceptance criterion.
5. **Implement:** `/spec-implement NNN` runs tasks one at a time, red → green → refactor.
6. **Verify:** `/spec-verify NNN` checks every acceptance criterion against tests and code and updates the status to `done`.

Rules:
- Do not write production code for a feature whose spec is not `approved`.
- Every acceptance criterion (`AC-n`) must be covered by at least one test that names it in a comment or test name.
- If implementation reveals the spec is wrong, stop and update the spec (and tell the user). Do not silently diverge.
- Bug fixes and small chores may skip specs but still need a regression test.

## Conventions: backend API
- **Routes:** all endpoints live in `routes/api.php` under `/api/v1/…`, named (`v1.receipts.store`). Protected routes use `auth:sanctum` (and `verified` where the spec requires a verified email).
- **Controllers:** thin, resourceful controllers under `app/Http/Controllers/Api/V1`. They validate, authorize, call an Action, and return a Resource.
- **Responses:** always Eloquent API Resources (`app/Http/Resources/V1`), never raw models. Validation errors use Laravel's standard 422 JSON shape, which the mobile app relies on.
- **Validation:** Form Requests (`app/Http/Requests/Api/V1`). Share rules via `app/Concerns/*ValidationRules`.
- **Business logic:** keep it in `app/Actions/*` (single-purpose invokable classes), not in controllers.
- **Authorization:** use Policies, and call `$this->authorize()` (or `Gate`) in controllers. For resources a user does not own, return 404 so their existence is not revealed.
- **Long-running work** (OCR/AI extraction, imports): queued jobs. The API returns the resource with a status, and the app polls it.
- **Database (PostgreSQL):** foreign keys use `constrained()->cascadeOnDelete()` or `restrictOnDelete()` explicitly. Use `jsonb` for semi-structured data, `timestampTz` for timestamps, and partial or unique indexes where a query needs them. Every migration must have a working `down()`.
- **Models:** declare `$fillable` or use `#[Fillable]`, define casts in `casts()`, add factory states for every meaningful state.
- **Tests:** feature tests use `RefreshDatabase` against PostgreSQL (`testing` DB), never SQLite, because behaviour differs. Test endpoints with `getJson`/`postJson` and `Sanctum::actingAs()`, and assert the JSON structure.

## Conventions: mobile app (`mobile/`)
The developer is a Laravel expert but new to TypeScript and React Native. Prefer conventional, well-documented
patterns over clever ones, and explain non-obvious TS/RN idioms in the plan or PR.
- **Routing:** expo-router (file-based) in `mobile/src/app/`. Screens stay thin and use hooks from `mobile/src/`.
- **API access:** a single typed client in `mobile/src/api/` (base URL from `EXPO_PUBLIC_API_URL`, bearer token, 401 → logout, 422 → field errors). Server state goes through TanStack Query hooks (`useReceipts`, …). Do not call `fetch` in screens.
- **Types:** `strict` TypeScript, no `any`. API response types live in `mobile/src/api/types.ts` and mirror the backend Resources. Change both in the same PR.
- **Secrets:** the auth token lives in `expo-secure-store`, never in AsyncStorage. No API keys for OCR/AI in the app: extraction always goes through the backend.
- **Tests:** Jest + React Native Testing Library for hooks and screens, with the API client mocked. Tests name the AC they cover, like backend tests.
- **Dependencies:** install with `npx expo install <pkg>` so versions match the Expo SDK.

## Done means
Backend tests green, Pint clean, PHPStan clean; mobile `npm test`, `npm run lint` and `npm run typecheck` clean (when `mobile/` changed); and the spec's ACs ticked.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `vendor/bin/sail composer show --direct` to list direct dependencies with versions, or `vendor/bin/sail composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `vendor/bin/sail npm run build` or ask the user to run `vendor/bin/sail npm run dev` or `vendor/bin/sail composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `vendor/bin/sail artisan route:list`). Use `vendor/bin/sail artisan list` to discover available commands and `vendor/bin/sail artisan [command] --help` to check parameters.
- Inspect routes with `vendor/bin/sail artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `vendor/bin/sail artisan config:show app.name`, `vendor/bin/sail artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `vendor/bin/sail artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `vendor/bin/sail artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== sail rules ===

# Laravel Sail

- This project runs inside Laravel Sail's Docker containers. You MUST execute all commands through Sail.
- Start services using `vendor/bin/sail up -d` and stop them with `vendor/bin/sail stop`.
- Open the application in the browser by running `vendor/bin/sail open`.
- Always prefix PHP, Artisan, Composer, and Node commands with `vendor/bin/sail`. Examples:
    - Run Artisan Commands: `vendor/bin/sail artisan migrate`
    - Install Composer packages: `vendor/bin/sail composer install`
    - Execute Node commands: `vendor/bin/sail npm run dev`
    - Execute PHP scripts: `vendor/bin/sail php [script]`
- View all available Sail commands by running `vendor/bin/sail` without arguments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `vendor/bin/sail artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `vendor/bin/sail artisan list` and check their parameters with `vendor/bin/sail artisan [command] --help`.
- If you're creating a generic PHP class, use `vendor/bin/sail artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `vendor/bin/sail artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `vendor/bin/sail artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/sail bin pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/sail bin pint --test --format agent`, simply run `vendor/bin/sail bin pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `vendor/bin/sail artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `vendor/bin/sail artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/sail bin phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
