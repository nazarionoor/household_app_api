# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A plain PHP (no framework, no Composer, no build step) REST API + minimal server-rendered test UI for a household-management app: calendar, expenses, gallery, groceries, subscriptions, households/invitations, users. Runs under WAMP (Apache + MySQL) at `http://localhost/projects/household_app_api/`. There is no package manager, linter, or test suite in this repo — "running" it means having WAMP serve the folder and a `household_app` MySQL database available.

Every `.php` file under `api/**` is hit directly by the frontend as its own endpoint (e.g. `POST /api/groceries/create_item.php`) — there is no central router or framework dispatch. `public/index.php` is just a standalone health-check stub, not a front controller.

## Database / migrations

- No migration framework. Each file in `database/migrations/` (e.g. `run_groceries_migration.php`) is a standalone script that connects via `getDatabaseConnection()` and runs `CREATE TABLE IF NOT EXISTS ...`. Apply one by hitting it directly in a browser or via `php database/migrations/run_groceries_migration.php`.
- Table/column naming convention: every table has a short domain prefix, and every column in that table repeats the prefix in `UPPER_SNAKE_CASE`, e.g. `us_users.US_ID`, `gi_grocery_items.GI_ITEM_NAME`, `at_auth_tokens.AT_TOKEN_HASH`. Known prefixes: `us_` users, `ho_` households (+ `ho_invitations`), `uh_` user-household membership (roles: `owner`/`admin`/`member`, `UH_IS_ACTIVE` flag), `at_` auth tokens, `gr_`/`gi_` grocery lists/items, `su_` subscriptions. Follow this convention exactly for any new table/migration.
- All PKs are `BIGINT UNSIGNED AUTO_INCREMENT`; FKs are declared explicitly with named `FK_` constraints and sensible `ON DELETE` behavior (`CASCADE` for owning household, `RESTRICT`/`SET NULL` for the acting user).

## Two coexisting conventions — use the newer one

The codebase has an older convention and a newer one that are **not interchangeable**; mixing their `require`s breaks endpoints. When adding or editing an endpoint, follow the newer convention unless you're touching a file that already uses the older one.

**Newer / current convention** (groceries, subscriptions, households/invitations, users/household_users — this is where active development is happening):
- `api/config/database.php` → `getDatabaseConnection(): PDO` and `getAppConfig(): array`, reading `api/config/env.php` (gitignored, real secrets) and falling back to `api/config/env.example.php` if it doesn't exist.
- `api/helpers/response.php` → `applyCorsHeaders()`, `handleOptionsRequest()`, `sendJsonResponse()`, `sendErrorResponse()`.
- `api/helpers/request.php` → `getJsonRequestBody()`, `requirePostMethod()`, `requireGetMethod()`, `getBearerToken()`.
- `api/middleware/auth.php` → `getAuthenticatedUserId(PDO $pdo): int`, checked against `at_auth_tokens` (SHA-256 hash of a bearer token, must be unrevoked and unexpired).
- Per-domain helper files (`api/groceries/grocery_helpers.php`, `api/subscriptions/subscription_helpers.php`) hold a bootstrap function (`applyGroceriesBootstrap()` / `applySubscriptionBootstrap()`), a `require*HouseholdAccess()` check against `uh_user_households`, payload validation/normalization, and row→JSON mapping functions. Add new domain logic here, not in `models/`.
- Standard endpoint shape:
  ```php
  require_once __DIR__ . '/grocery_helpers.php'; // or the four requires directly

  if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      applyCorsHeaders();
      handleOptionsRequest();
      sendErrorResponse('Method not allowed.', 405);
  }

  try {
      $pdo = applyGroceriesBootstrap(); // CORS + OPTIONS + DB connection
      $userId = getAuthenticatedUserId($pdo);
      $body = getJsonRequestBody();
      // validate, do work
      sendJsonResponse(true, 'Message.', [...], 200);
  } catch (Throwable $exception) {
      sendErrorResponse('Could not do the thing.', 500, ['error' => $exception->getMessage()]);
  }
  ```

**Older / legacy convention** (`api/auth/*.php`, `api/dashboard/dashboard.php`): root-level `config/database.php` (auto-connects on require, hardcoded credentials, no env file) + `config/app.php` (`$appUrl`, `$frontendUrl`, `$authTokenDays`) + `core/response.php` (`sendJsonResponse()`, `getJsonInput()`) + `core/auth_middleware.php` (`requireAuth(PDO $pdo): array` returns the full joined user row, `requireHouseholdAccess()`) + `core/mailer.php`. Don't add new endpoints on this path — it's kept only for the existing auth flow.

Both conventions define a `sendJsonResponse()`/CORS pair with the same shape (`{success, message, data}`); don't `require` both in the same file.

## Unimplemented endpoints

Many endpoint files under `api/calendar/`, `api/expenses/`, `api/gallery/`, most of `api/households/` (except `api/households/invitations/*`), and `api/users/get_profile.php` / `update_profile.php` are stubs:
```php
require_once __DIR__ . '/../../core/response.php';
sendJsonResponse(false, 'Endpoint not implemented yet.', [], 501);
```
When implementing one of these, replace the stub using the newer convention above (`api/config` + `api/helpers` + `api/middleware`), not the `core/` stub it currently imports. `models/*.php` are all empty placeholders (`// Model placeholder for future implementation.`) — actual query/validation logic lives in the endpoint file and its domain `*_helpers.php`, so don't expect logic there.

## Auth model

Bearer tokens only (no JWT/sessions). `POST /api/auth/login.php` generates a random 32-byte token, stores `hash('sha256', $token)` in `at_auth_tokens` with an expiry (`$authTokenDays` in `config/app.php`), and returns the raw token to the client. Every authenticated endpoint re-hashes the incoming `Authorization: Bearer <token>` header and looks it up. Household-level access is a row check against `uh_user_households` (`UH_IS_ACTIVE = 1`), not embedded in the token — a user can belong to multiple households with different roles.

## Frontend test pages

`dashboard.html` (root) and each `api/<domain>/index.html` are self-contained static HTML+vanilla-JS pages used to exercise the API manually — not a SPA build. They call `apiBaseUrl = '/projects/household_app_api/api'` and keep the token/household id in `localStorage`/`sessionStorage` (`authToken`, `householdUser`, `currentHouseholdId`). Root `index.html` just redirects to `api/index.html` (the login page). When changing an endpoint's request/response shape, check whether its matching `index.html` needs updating too.
