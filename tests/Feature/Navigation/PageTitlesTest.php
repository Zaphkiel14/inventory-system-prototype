<?php

use App\Models\User;
use App\Support\IntegrationSettings;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    fakeAreaHierarchy();
    IntegrationSettings::setRegistrationRequestsVisible(true);
});

/**
 * Every staff page in config/navigation.php (the Users page is admin-only and
 * needs a password confirmation, so it is left out).
 *
 * @return array<string, array{0: string, 1: string}>
 */
function staffPages(): array
{
    $pages = [];

    foreach ((require __DIR__.'/../../../config/navigation.php')['sections'] as $key => $section) {
        if (in_array($key, ['users', 'onboarding'], true)) {
            continue;
        }

        foreach ($section['pages'] as $route => $label) {
            if ($route === 'security.edit') {
                continue; // asks the user to confirm their password first
            }

            $pages[$route] = [$route, $label];
        }
    }

    return $pages;
}

test('every staff page has its own title', function (string $route, string $label) {
    $html = $this->get(route($route))->assertOk()->getContent();

    expect(preg_match('~<title>\s*(.*?)\s*</title>~s', $html, $m))->toBe(1)
        ->and(trim($m[1]))->toStartWith($label)
        ->and(trim($m[1]))->not->toBe(config('app.name'));
})->with(fn () => staffPages());

test('every staff page has exactly one h1', function (string $route) {
    $html = $this->get(route($route))->assertOk()->getContent();

    expect(preg_match_all('~<h1[\s>]~i', $html))->toBe(1);
})->with(fn () => array_map(fn (array $page) => [$page[0]], staffPages()));

test('the titles are all different', function () {
    $titles = collect(staffPages())->map(function (array $page) {
        preg_match('~<title>\s*(.*?)\s*</title>~s', $this->get(route($page[0]))->getContent(), $m);

        return trim($m[1]);
    });

    expect($titles->unique()->count())->toBe($titles->count());
});

test('the main landmark can be skipped to', function () {
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('id="main-content"', false)
        ->assertSee('Skip to main content');
});

test('the sidebar links to all three Configurations pages', function () {
    $this->get(route('dashboard'))->assertOk()
        ->assertSee(route('configurations.storage-locations'), false)
        ->assertSee(route('configurations.property-settings'), false)
        ->assertSee(route('configurations.sticker-profiles'), false)
        ->assertSee('Storage Locations')
        ->assertSee('Property Settings')
        ->assertSee('Sticker Profiles');
});

test('the user manual has its own title and one h1', function () {
    $html = $this->get(route('manual.index'))->assertOk()->getContent();

    expect(preg_match('~<title>\s*(.*?)\s*</title>~s', $html, $m))->toBe(1)
        ->and(trim($m[1]))->toStartWith('User Manual')
        ->and(preg_match_all('~<h1[\s>]~i', $html))->toBe(1);
});
