<?php

use App\Livewire\Manual\UserManual;
use App\Models\User;
use App\Support\IntegrationSettings;
use App\Support\Manual\ManualLibrary;
use App\Support\Manual\ManualMarkdown;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * Attacks on the in-app manual, run against the real guides.
 */
beforeEach(function () {
    IntegrationSettings::setRegistrationRequestsVisible(false);

    $this->staff = User::factory()->create();
    $this->admin = User::factory()->admin()->create();
});

/** @return list<array<string, mixed>> */
function gatedManualGuides(): array
{
    $manifest = json_decode(File::get(config('manual.path').'/manual.json'), true, flags: JSON_THROW_ON_ERROR);

    return array_values(array_filter(
        array_merge(...array_column($manifest['sections'], 'guides')),
        fn (array $guide): bool => ($guide['gate'] ?? null) !== null,
    ));
}

it('refuses a client that changes the open guide', function () {
    Livewire::actingAs($this->staff)->test(UserManual::class)->set('slug', 'add-a-user');
})->throws(CannotUpdateLockedPropertyException::class);

it('hides every restricted guide from staff by address, search and list', function () {
    $guides = gatedManualGuides();
    expect($guides)->not->toBeEmpty();

    $library = app(ManualLibrary::class);

    foreach ($guides as $guide) {
        $this->actingAs($this->staff)->get(route('manual.show', $guide['slug']))->assertNotFound();
        $this->actingAs($this->admin)->get(route('manual.show', $guide['slug']))->assertOk();

        expect(array_column($library->search($this->staff, $guide['title']), 'slug'))->not->toContain($guide['slug']);
    }

    $page = $this->actingAs($this->staff)->get(route('manual.index'))->assertOk();

    foreach ($guides as $guide) {
        $page->assertDontSee(route('manual.show', $guide['slug']), false);
    }
});

it('serves staff only the screenshots their own guides show', function () {
    $library = app(ManualLibrary::class);
    $blocked = 0;

    foreach (File::files(config('manual.images')) as $file) {
        $allowed = $library->allowsImage($this->staff, $file->getFilename());
        $blocked += $allowed ? 0 : 1;

        $this->actingAs($this->staff)->get(route('manual.image', $file->getFilename()))
            ->assertStatus($allowed ? 200 : 404);
    }

    expect($blocked)->toBeGreaterThan(0)
        ->and($library->allowsImage($this->staff, '33-users.png'))->toBeFalse();
});

it('signs out a deactivated user instead of showing the manual', function (string $url) {
    $this->actingAs(User::factory()->create(['is_active' => false]))->get($url)->assertRedirect();
    $this->assertGuest();
})->with(['/manual', '/manual/overview', '/manual/images/08-items.png']);

it('keeps screenshots out of shared caches', function () {
    $response = $this->actingAs($this->staff)->get(route('manual.image', '08-items.png'))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('private')->not->toContain('public');
});

it('survives malformed query strings', function (string $query) {
    expect($this->actingAs($this->staff)->get('/manual?'.$query)->status())->toBeLessThan(500);
})->with([
    'search as array' => 'q[]=x',
    'job as array' => 'for[]=stock',
    'invalid UTF-8 search' => 'q=%FF%FE',
    'invalid UTF-8 job' => 'for=%C3%28',
    'null byte' => 'q=a%00b',
    'regex characters' => 'q='.'%28%28%28%5B%2A%2B%3F%2F',
    'very long' => 'q='.str_repeat('a%20', 1500),
]);

it('answers a long search quickly', function () {
    $start = hrtime(true);
    app(ManualLibrary::class)->search($this->staff, str_repeat('a b c d e f g h ', 500));

    expect((hrtime(true) - $start) / 1e9)->toBeLessThan(3.0);
});

it('renders no active markup from a guide', function (string $markdown) {
    $html = app(ManualMarkdown::class)->parse($markdown)['html'];

    expect($html)->not->toMatch('~<(script|iframe|svg|img|object|style)\b~i')
        ->not->toMatch('~<[^>]*\son\w+\s*=~i')
        ->not->toMatch('~(href|src)="\s*(javascript|data|vbscript):~i');
})->with([
    'raw script' => '<script>console.log(1)</script>',
    'raw handler' => 'Text <img src=x onerror=console.log(1)>',
    'script link' => '[x](javascript:console.log(1))',
    'data link' => '[x](data:text/html;base64,PHNjcmlwdD4=)',
    'guide link breaking out' => '[x](<guide:a" onclick="console.log(1)>)',
    'image outside the folder' => '![x](../../.env)',
    'remote image' => '![x](https://example.com/a.png)',
    'image caption' => '![" onerror="console.log(1)](https://example.com/a.png)',
]);
