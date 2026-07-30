# AuthenticateSession is skipped when `auth.defaults.guard` differs from `sanctum.guard`

Laravel 13.23.0 · Sanctum v4.3.3 · PHP 8.4

## Run it

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan test --filter=AuthenticateSessionTest
```

Expected: 2 passing. Actual: 1 passing, 1 failing.

```
✔ stale password hash is honoured when the default guard matches
✘ stale password hash is ignored when the default guard differs
  Expected response status code [401] but received 200.
```

## Setup

Everything below is the second commit on top of a plain `laravel new` + `php artisan install:api`.

- `config/auth.php` — added a second session guard, `spa`, on the same provider as `web`.
- `config/sanctum.php` — `'guard' => ['spa']`.
- `bootstrap/app.php` — `$middleware->statefulApi();`
- `auth.defaults.guard` is left at its default, `web`.

## The two tests

Both send the same request to `/api/user` (behind `auth:sanctum`), with a session that holds a
login for the `spa` guard and a `password_hash_spa` value that does not match the user's password.
`AuthenticateSession` should flush the session and throw.

The only difference between them is one config line:

| test | `auth.defaults.guard` | `sanctum.guard` | result |
| --- | --- | --- | --- |
| `..._differs` | `web` | `['spa']` | **200** — middleware skipped |
| `..._matches` | `spa` | `['spa']` | 401 — middleware runs |

## Cause

`Sanctum\Http\Middleware\AuthenticateSession::handle()` resolves the user with `$request->user()`,
which uses `auth.defaults.guard`. It then keys and compares session hashes by the guards in
`config('sanctum.guard')`. When those name different guards, the guard clause finds no user and the
middleware returns before doing any work:

```php
if (! $request->hasSession() || ! $request->user()) {   // auth.defaults.guard
    return $next($request);
}

$guards = Collection::make(Arr::wrap(config('sanctum.guard')))   // sanctum.guard
    ->mapWithKeys(fn ($guard) => [$guard => $this->auth->guard($guard)])
    ->filter(fn ($guard) => $guard instanceof SessionGuard);
```

Note that the write path is already guard-aware — `storePasswordHashInSession($request, $guard)`
resolves `$this->auth->guard($guard)->user()`. Only the read path uses the default guard.
