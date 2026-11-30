---
name: laravel-best-practices
description: Write or review PHP 8.3+ / Laravel 13 code against modern best practices (strict types, enums, FormRequests, Resources, policies, thin controllers, services, queues, Eloquent performance, testing, security). Use when writing new Laravel code (endpoints, models, jobs, commands, events) or when the user asks to check PHP/Laravel code for best practices.
---

# PHP & Laravel Best Practices

Project rules in `CLAUDE.md` win over this skill. Read it first; this skill fills in the general practice around it.

## 1. Mode
- **Writing code**: apply sections 2–9 as you go, then run the checklist in section 10.
- **Reviewing code**: scope it (files, folder, branch diff via `git diff main...HEAD`), skip `vendor/`, `storage/`,
  `bootstrap/cache/`, generated files, then report per section 11.

## 2. PHP language
- `declare(strict_types=1);` in every file. Typed properties, params and return types everywhere (`void`, `never`,
  `?T`, union types); no `mixed` unless the value truly is anything (decoded JSON) — then narrow it immediately.
- Backed enums for fixed value sets (`app/Enums`), `tryFrom()` on untrusted input. No status string literals.
- `final` classes by default; `readonly` promoted constructor properties; `final readonly` DTOs instead of arrays
  passed between layers. Arrays crossing a boundary get a `@param array{key: type}` shape or become a DTO.
- `match` over `switch`; early returns over nesting; named arguments for boolean/optional params.
- Never suppress errors with `@`. Catch the narrowest exception; never swallow one silently (log or rethrow).
- No implicit coercion: cast at the edges (`(int) config(...)`, `$request->integer('x')`, `->string('x')->value()`).

## 3. HTTP layer
- Routes: grouped, named, resourceful where it fits; middleware (`auth:sanctum`, `can:`, `throttle:`) on the group.
- Validation in **FormRequest** classes only (`rules()` + `authorize()` or policy middleware). Use
  `$request->validated()` / `safe()`, never `$request->all()` into a model.
- Responses through **API Resources** (`JsonResource`/collections); never return raw models. Hidden/sensitive columns
  are `#[Hidden]` and absent from Resources.
- Controllers are thin: validate → call a service/action → return a Resource. No queries beyond a simple
  `find`/relation load, no HTTP calls, no business rules.
- Authorization via **policies** and route-model binding. Scope ownership in the policy/binding, not by hand.
  Return 404 for other users' resources when existence must not leak.
- Correct status codes: 201 created, 202 accepted/queued, 204 no content, 422 validation/business refusal, 429 rate.
- Domain errors are custom exceptions rendered centrally in `bootstrap/app.php` as `{message, code}`.

## 4. Domain & services
- Business logic in `app/Services` (or single-purpose action classes); inject dependencies through the constructor,
  not `app()`/facades inside domain code when a contract is cleaner to test.
- External I/O (device, HTTP APIs) behind one client class with timeouts, retries only for transient errors, and
  typed exceptions.
- Wrap multi-write operations in `DB::transaction()`. For concurrent writers use locks (`Cache::lock`,
  `lockForUpdate`) or conditional updates (`where('revision', $old)->update(...)`).
- Every tunable in `config/*.php` with an env default. Never call `env()` outside `config/`.

## 5. Eloquent & database
- Model attributes: `#[Fillable]` / `#[Hidden]` / `#[Table]`, `casts()` method (enums, `encrypted`, `datetime`,
  `array`/`AsArrayObject`). Never `$guarded = []`.
- Prevent N+1: eager load (`with`, `load`, `withCount`); `Model::shouldBeStrict()` outside production.
- Select what you need; `chunkById()` / `lazyById()` for large sets; `exists()` instead of `count() > 0`.
- Query scopes for reusable conditions; relations instead of manual foreign-key queries.
- Migrations: indexes on foreign keys and filtered/sorted columns; foreign keys with explicit `cascadeOnDelete()` etc.
  Never edit a migration that has run in a shared environment — add a new one.
- Portable SQL across SQLite/PostgreSQL/MySQL; no DB `ENUM`; aggregate in PHP if a function differs by vendor.
- Pruning via `Prunable`/`MassPrunable` + scheduled `model:prune`.

## 6. Queues, events, scheduling, commands
- Jobs: small serializable payloads (IDs, not models with heavy relations), `ShouldBeUnique` / `WithoutOverlapping`
  where duplicates hurt, explicit `$tries`, `backoff()`, `failed()`; idempotent handlers.
- Broadcasts: private channels, `broadcastAs()` short name, minimal `broadcastWith()`; a broadcast failure must not
  break the action (`SafeBroadcast::dispatch()` here).
- Commands: `#[Signature]`/`#[Description]` attributes, return `self::SUCCESS`/`FAILURE`, logic in a service.
- Schedule in `routes/console.php` with `withoutOverlapping()` / `onOneServer()` as needed.
- Long-running processes: catch per unit of work, bound every wait, restart workers after deploys.

## 7. Security
- Mass assignment guarded; validate every input including route/query params; whitelist sort/filter fields.
- Secrets encrypted at rest, never logged or returned. `Log` context must not include tokens/passwords.
- Rate-limit auth and expensive endpoints (named limiters). CSRF on session routes. SSRF: validate user-supplied
  hosts/URLs (`LanHost` here). Use `Hash`, `Crypt`, `Str::random` / `random_bytes`, constant-time compares.
- No raw SQL with interpolated input; `DB::raw` only with bindings.

## 8. Testing
- Feature test per endpoint: happy path, validation 422, auth 401, foreign resource 404/403, external failure paths.
- `RefreshDatabase`, factories with states, `actingAs`. Fake the boundaries: `Http::fake()` (incl.
  `Http::failedConnection()`), `Queue::fake()`, `Event::fake()`, `Bus::fake()`. Time with `travelTo()`, never `sleep`.
- Unit-test pure logic classes without the framework where possible. Assert JSON structure and status, not internals.

## 9. Style & tooling
- PSR-12 via `vendor/bin/pint` (project preset). Static analysis (Larastan/PHPStan) if installed.
- Naming: singular models, plural tables, `VerbNoun` jobs/actions, `*Request`, `*Resource`, `*Policy`, `*Service`.
- No commented-out code, no `dd()`/`dump()`/`ray()` left behind.

## 10. Before finishing (writing mode)
1. `docker compose exec app php artisan test` (or the throwaway-container command in CLAUDE.md) passes.
2. `vendor/bin/pint --test` clean.
3. New endpoint → FormRequest + Resource + policy + feature test + API table row in CLAUDE.md.
4. Listener/job/command changed → `docker compose restart worker`.

## 11. Report (review mode)
1. **Summary**: scope, overall health, top 3 fixes.
2. **Findings table**, ordered by impact:
   | # | Area | Severity | Location (file:line) | Problem | Suggested fix |
3. **Details** for High findings with short before/after sketches.
4. **Next steps**: offer to apply fixes, safest high-impact first; one change at a time, tests after each.

Severity: High = security hole, data loss/race, N+1 on a hot path, broken contract; Medium = logic in the wrong
layer, missing validation/Resource/policy/test; Low = typing gaps, naming, style.
