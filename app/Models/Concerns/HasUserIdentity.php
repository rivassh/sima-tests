<?php

namespace App\Models\Concerns;

/**
 * Shared identity for the three Eloquent classes that map the `users` table:
 * App\Models\User (auth + factories), App\Models\RBAC\User (RBAC subsystem)
 * and App\Modules\HR\Models\User (HR module).
 *
 * Spatie's permission tables are polymorphic, so a per-class morph type would
 * scatter role assignments across three different `model_type` values and make
 * them invisible to each other — a role assigned through the HR seeder would
 * not be seen by hasRole() on the auth model, and Role::users() would return an
 * incomplete set. Pinning every user class to a single morph type keeps the
 * pivot coherent no matter which class is used.
 *
 * The guard name is pinned for the same reason: Spatie resolves a model's
 * guards by matching auth.providers.*.model against the class, so a user class
 * that is not the configured auth provider ends up with no guards at all and
 * every assignRole() call throws GuardDoesNotMatch.
 */
trait HasUserIdentity
{
    public const MORPH_TYPE = 'user';

    public function getMorphClass(): string
    {
        return static::MORPH_TYPE;
    }

    public function guardName(): string
    {
        return (string) config('auth.defaults.guard', 'web');
    }
}
