<?php

use App\Enums\ManualRole;
use App\Support\Manual\ManualMarkdown;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/*
 * The real guides in resources/manual, checked against the app they describe.
 */

/**
 * @return list<array<string, mixed>>
 */
function manualGuides(): array
{
    $manifest = json_decode(File::get(config('manual.path').'/manual.json'), true, flags: JSON_THROW_ON_ERROR);

    return array_merge(...array_column($manifest['sections'], 'guides'));
}

/**
 * @return array<string, string> Markdown by slug
 */
function manualFiles(): array
{
    return collect(File::glob(config('manual.path').'/guides/*.md'))
        ->mapWithKeys(fn (string $path): array => [basename($path, '.md') => File::get($path)])
        ->all();
}

/**
 * @return list<array{0: string, 1: string}> [slug, target] for every Markdown link or image
 */
function manualTargets(bool $images): array
{
    $targets = [];

    foreach (manualFiles() as $slug => $markdown) {
        preg_match_all('~(!?)\[[^\]]*\]\(\s*([^)\s]+)[^)]*\)~', $markdown, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            if (($match[1] === '!') === $images) {
                $targets[] = [$slug, $match[2]];
            }
        }
    }

    return $targets;
}

it('has a file for every guide and an entry for every file, with unique slugs', function () {
    $slugs = array_column(manualGuides(), 'slug');

    expect($slugs)->not->toBeEmpty()
        ->and(array_values(array_unique($slugs)))->toBe($slugs)
        ->and($slugs)->toEqualCanonicalizing(array_keys(manualFiles()));
});

it('gives every guide a title, a summary and known jobs', function () {
    foreach (manualGuides() as $guide) {
        expect($guide['title'] ?? '')->not->toBeEmpty($guide['slug'])
            ->and($guide['summary'] ?? '')->not->toBeEmpty($guide['slug'])
            ->and($guide['roles'] ?? [])->not->toBeEmpty($guide['slug']);

        foreach ($guide['roles'] as $role) {
            expect(ManualRole::tryFrom($role))->not->toBeNull("{$guide['slug']}: unknown role {$role}");
        }
    }
});

it('points every guide at a page that exists and needs no parameter', function () {
    foreach (manualGuides() as $guide) {
        if (($guide['route'] ?? null) === null) {
            continue;
        }

        $route = Route::getRoutes()->getByName($guide['route']);

        expect($route)->not->toBeNull("{$guide['slug']}: no route {$guide['route']}");
        expect($route->parameterNames())->toBe([], "{$guide['slug']}: {$guide['route']} needs a parameter");
        expect($route->methods())->toContain('GET');
    }
});

it('only names gates that exist and gates the guides for restricted pages', function () {
    $required = [
        'users.index' => 'manage-users',
        'property-management.registration-requests' => 'view-registration-requests',
    ];

    foreach (manualGuides() as $guide) {
        if (($guide['gate'] ?? null) !== null) {
            expect(Gate::has($guide['gate']))->toBeTrue("{$guide['slug']}: no gate {$guide['gate']}");
        }

        if (isset($required[$guide['route'] ?? ''])) {
            expect($guide['gate'] ?? null)->toBe($required[$guide['route']], $guide['slug']);
        }
    }
});

it('relates and links only to guides that exist', function () {
    $slugs = array_column(manualGuides(), 'slug');

    foreach (manualGuides() as $guide) {
        foreach ($guide['related'] ?? [] as $related) {
            expect($slugs)->toContain($related);
        }
    }

    foreach (manualTargets(images: false) as [$slug, $target]) {
        if (str_starts_with($target, 'guide:')) {
            expect($slugs)->toContain(strtok(substr($target, 6), '#'));
        } else {
            // An address typed into the text would go stale when a page moves; guides name a route instead.
            expect($target)->toStartWith('#', "{$slug}: link to {$target}");
        }
    }
});

it('shows only screenshots that exist', function () {
    foreach (manualTargets(images: true) as [$slug, $image]) {
        expect(File::exists(config('manual.images').'/'.$image))->toBeTrue("{$slug}: no image {$image}");
    }
});

it('renders every screenshot as a figure', function () {
    // An image that shares its paragraph with text only shows as its caption.
    $referenced = array_count_values(array_column(manualTargets(images: true), 0));

    foreach (manualFiles() as $slug => $markdown) {
        $html = app(ManualMarkdown::class)->parse($markdown)['html'];

        expect(substr_count($html, '<figure>'))->toBe($referenced[$slug] ?? 0, $slug);
    }
});
