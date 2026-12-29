<?php

namespace App\Support;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Builds the header breadcrumb trail from the current route name and the
 * map in config/navigation.php.
 */
class Breadcrumbs
{
    /**
     * @return array<int, array{label: string, url: ?string, icon: ?string, pages: array<int, array{label: string, url: string, current: bool}>}>
     */
    public static function current(): array
    {
        return static::for(Route::currentRouteName());
    }

    /**
     * @return array<int, array{label: string, url: ?string, icon: ?string, pages: array<int, array{label: string, url: string, current: bool}>}>
     */
    public static function for(?string $routeName): array
    {
        $home = config('navigation.home');

        // One guide of the User Manual is still the User Manual page.
        if ($routeName === 'manual.show') {
            $routeName = 'manual.index';
        }

        $trail = [static::crumb(
            label: $home['label'],
            url: $routeName === $home['route'] ? null : static::url($home['route']),
            icon: $home['icon'] ?? null,
        )];

        if ($routeName === null || $routeName === $home['route']) {
            return $trail;
        }

        foreach (config('navigation.sections', []) as $section) {
            if (! array_key_exists($routeName, $section['pages'])) {
                continue;
            }

            // A one-page section has nothing to switch to: show just the page.
            if (count($section['pages']) === 1) {
                $trail[] = static::crumb(label: $section['pages'][$routeName]);

                return $trail;
            }

            $pages = collect($section['pages'])
                ->filter(fn ($_, string $name) => static::canVisit($name))
                ->map(fn (string $label, string $name) => [
                    'label' => $label,
                    'url' => route($name),
                    'current' => $name === $routeName,
                ])
                ->values()
                ->all();

            $trail[] = static::crumb(label: $section['label'], pages: $pages);
            $trail[] = static::crumb(label: $section['pages'][$routeName]);

            return $trail;
        }

        // Route not in the map: fall back to a readable version of its name.
        $trail[] = static::crumb(label: Str::of($routeName)->afterLast('.')->replace(['-', '_'], ' ')->title());

        return $trail;
    }

    /**
     * @param  array<int, array{label: string, url: string, current: bool}>  $pages
     * @return array{label: string, url: ?string, icon: ?string, pages: array<int, array{label: string, url: string, current: bool}>}
     */
    protected static function crumb(string $label, ?string $url = null, ?string $icon = null, array $pages = []): array
    {
        return compact('label', 'url', 'icon', 'pages');
    }

    /**
     * Whether the route exists and the current user passes its `can:` middleware,
     * so section dropdowns never list pages the user would get a 403 on.
     */
    protected static function canVisit(string $routeName): bool
    {
        $route = Route::getRoutes()->getByName($routeName);

        if ($route === null) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                $ability = explode(',', substr($middleware, 4))[0];

                if (Gate::denies($ability)) {
                    return false;
                }
            }
        }

        return true;
    }

    protected static function url(string $routeName): ?string
    {
        return Route::has($routeName) ? route($routeName) : null;
    }
}
