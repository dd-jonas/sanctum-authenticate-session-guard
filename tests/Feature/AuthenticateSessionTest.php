<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthenticateSessionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The session holds a `password_hash_spa` value that does not match the user's current
     * password, so `Sanctum\Http\Middleware\AuthenticateSession` should flush the session and
     * throw. It does not: `handle()` looks the user up with `$request->user()`, which resolves
     * `auth.defaults.guard` (`web`) rather than the guards in `sanctum.guard` (`['spa']`), finds
     * no user there, and returns early.
     */
    public function test_stale_password_hash_is_ignored_when_the_default_guard_differs(): void
    {
        $this->assertSame('web', config('auth.defaults.guard'));
        $this->assertSame(['spa'], config('sanctum.guard'));

        $this->requestUser()->assertUnauthorized();
    }

    /**
     * The same request, with the only difference being that `auth.defaults.guard` now names the
     * same guard as `sanctum.guard`. The middleware runs and invalidates the session.
     */
    public function test_stale_password_hash_is_honoured_when_the_default_guard_matches(): void
    {
        config(['auth.defaults.guard' => 'spa']);

        $this->requestUser()->assertUnauthorized();
    }

    /**
     * Request `/api/user` (which is behind `auth:sanctum`) as a user whose session was
     * established on the `spa` guard, carrying a password hash that no longer matches.
     *
     * The `Origin` header makes `EnsureFrontendRequestsAreStateful` treat this as a first-party
     * request, so the session middleware — including `AuthenticateSession` — runs.
     */
    private function requestUser(): TestResponse
    {
        $user = User::factory()->create();

        /** @var SessionGuard $spa */
        $spa = Auth::guard('spa');

        return $this
            ->withHeader('Origin', config('app.url'))
            ->withSession([
                $spa->getName() => $user->getKey(),
                'password_hash_spa' => 'no-longer-matches-the-user-password',
            ])
            ->getJson('/api/user');
    }
}
