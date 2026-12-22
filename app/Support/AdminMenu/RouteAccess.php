<?php

namespace App\Support\AdminMenu;

use App\Enums\Module;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use LogicException;

/**
 * Whether the user passes the `can:` and `module:` middleware of a route.
 * Other middleware (authentication, throttling, password confirmation) does
 * not decide what the menu shows.
 */
class RouteAccess
{
    public function allows(User $user, string $routeName): bool
    {
        $route = Route::getRoutes()->getByName($routeName);

        if ($route === null) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            [$name, $parameters] = array_pad(explode(':', $middleware, 2), 2, '');

            $passes = match ($name) {
                'can' => $this->can($user, $routeName, explode(',', $parameters)),
                'module' => Module::from($parameters)->isEnabled(),
                default => true,
            };

            if (! $passes) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  non-empty-list<string>  $parameters  Ability, then an optional model class.
     */
    private function can(User $user, string $routeName, array $parameters): bool
    {
        $ability = $parameters[0];
        $model = $parameters[1] ?? null;

        if ($model === null) {
            return Gate::forUser($user)->allows($ability);
        }

        if (! class_exists($model)) {
            throw new LogicException("Menu route [{$routeName}] is authorised against a record; the menu leads only to screens without one.");
        }

        return Gate::forUser($user)->allows($ability, $model);
    }
}
