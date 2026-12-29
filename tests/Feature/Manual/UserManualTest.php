<?php

use App\Livewire\Manual\UserManual;
use App\Models\User;
use App\Support\IntegrationSettings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * A small fixture manual, so these tests don't depend on the real guides
 * (ManualContentTest covers those). "users-guide" needs manage-users and
 * "requests-guide" needs view-registration-requests.
 */
beforeEach(function () {
    $this->manualDir = storage_path('framework/testing/manual-'.Str::random(12));
    File::ensureDirectoryExists($this->manualDir.'/guides');
    File::ensureDirectoryExists($this->manualDir.'/images');

    $guide = fn (string $slug, string $title, array $extra = []): array => [
        'slug' => $slug, 'title' => $title, 'summary' => "Summary of {$slug}.", 'roles' => ['stock'],
        'keywords' => [], 'route' => null, 'related' => [], 'gate' => null, ...$extra,
    ];

    File::put($this->manualDir.'/manual.json', json_encode(['sections' => [
        ['key' => 'basics', 'title' => 'Basics', 'guides' => [
            $guide('overview', 'Start here', ['roles' => ['stock', 'approver', 'administrator']]),
            $guide('body-match', 'Counting shelves'),
            $guide('keyword-match', 'Sorting boxes', ['keywords' => ['zebra']]),
            $guide('zebra-title', 'Zebra labels', ['roles' => ['approver']]),
            $guide('open-guide', 'Opening guide', ['related' => ['users-guide', 'zebra-title', 'requests-guide']]),
        ]],
        ['key' => 'admin', 'title' => 'Administration', 'guides' => [
            $guide('users-guide', 'Secret accounts', ['gate' => 'manage-users', 'roles' => ['administrator']]),
            $guide('requests-guide', 'Registration queue', ['gate' => 'view-registration-requests']),
        ]],
        ['key' => 'end', 'title' => 'Wrap up', 'guides' => [
            $guide('last-guide', 'Closing the day'),
        ]],
    ]]));

    $bodies = [
        'overview' => 'Welcome to the manual.',
        'body-match' => 'Count the zebra stripes on each shelf before you receive goods.',
        'keyword-match' => 'Put boxes in order.',
        'zebra-title' => 'Print the labels.',
        'open-guide' => "Read [the accounts page](guide:users-guide) and [the labels](guide:zebra-title).\n\n![Shared screen](shared.png)",
        'users-guide' => "Manage the accounts. Xylophone.\n\n![Admin screen](admin-only.png)\n\n![Shared screen](shared.png)",
        'requests-guide' => "Review the queue.\n\n![Queue](queue.png)",
        'last-guide' => 'Turn things off.',
    ];

    foreach ($bodies as $slug => $body) {
        File::put($this->manualDir."/guides/{$slug}.md", $body);
    }

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

    foreach (['shared.png', 'admin-only.png', 'queue.png', 'unused.png'] as $image) {
        File::put($this->manualDir."/images/{$image}", $png);
    }

    config(['manual.path' => $this->manualDir, 'manual.images' => $this->manualDir.'/images']);
    IntegrationSettings::setRegistrationRequestsVisible(false);

    $this->staff = User::factory()->create();
    $this->admin = User::factory()->admin()->create();
});

afterEach(fn () => File::deleteDirectory($this->manualDir));

/**
 * @return list<string> slugs of the current search results, best first
 */
function manualResults(User $user, string $search, string $role = ''): array
{
    $results = Livewire::actingAs($user)->test(UserManual::class)
        ->set('role', $role)
        ->set('search', $search)
        ->viewData('results');

    return array_column($results ?? [], 'slug');
}

it('sends a guest to the login page', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with(['/manual', '/manual/open-guide', '/manual/images/shared.png']);

it('opens on the first guide, beside the list of guides by section', function () {
    $this->actingAs($this->staff)->get(route('manual.index'))->assertOk()
        ->assertSeeInOrder(['Basics', 'Start here', 'Counting shelves', 'Wrap up', 'Closing the day', 'Welcome to the manual.'])
        ->assertDontSee('Manual home');
});

it('opens a guide with its own title and a single h1', function () {
    $this->actingAs($this->staff);

    $html = $this->get(route('manual.show', 'last-guide'))->assertOk()->assertSee('Turn things off.')->getContent();

    expect(preg_match('~<title>\s*(.*?)\s*</title>~s', $html, $title))->toBe(1)
        ->and($title[1])->toStartWith('Closing the day')
        ->and(preg_match_all('~<h1[\s>]~i', $html))->toBe(1);
});

it('returns 404 for a guide that does not exist', function () {
    $this->actingAs($this->staff)->get('/manual/no-such-guide')->assertNotFound();
});

describe('search', function () {
    it('ranks a title match above a keyword match above a body match', function () {
        expect(manualResults($this->staff, 'zebra'))->toBe(['zebra-title', 'keyword-match', 'body-match']);
    });

    it('ignores filler words such as "how to"', function () {
        expect(manualResults($this->staff, 'how to zebra'))->toBe(manualResults($this->staff, 'zebra'));
    });

    it('needs every remaining word to match', function () {
        expect(manualResults($this->staff, 'zebra stripes'))->toBe(['body-match']);
    });

    it('matches the start of a word, not the middle of one', function (string $term, array $slugs) {
        File::put($this->manualDir.'/guides/body-match.md', 'Ask the basics department.');
        File::put($this->manualDir.'/guides/keyword-match.md', 'A partial adjustment.');

        expect(manualResults($this->staff, $term))->toBe($slugs);
    })->with([
        'middle of a word' => ['ics', []],
        'middle of a word that also starts another' => ['par', ['keyword-match']],
        'start of a longer word' => ['adjust', ['keyword-match']],
    ]);

    it('ranks a whole word above the start of a longer word', function () {
        File::put($this->manualDir.'/guides/body-match.md', 'Record an adjustment.');
        File::put($this->manualDir.'/guides/last-guide.md', 'You can adjust it.');

        expect(manualResults($this->staff, 'adjust'))->toBe(['last-guide', 'body-match']);
    });

    it('highlights a match only at the start of a word', function () {
        File::put($this->manualDir.'/guides/body-match.md', 'Basics of ics.');

        $results = Livewire::actingAs($this->staff)->test(UserManual::class)
            ->set('search', 'ics')
            ->viewData('results');

        expect((string) $results[0]['snippetHtml'])->toBe('Basics of <mark>ics</mark>.');
    });

    it('ignores accents', function () {
        File::put($this->manualDir.'/guides/last-guide.md', 'Visit the café.');

        expect(manualResults($this->staff, 'cafe'))->toBe(['last-guide']);
    });

    it('says when nothing matches and can be cleared', function () {
        Livewire::actingAs($this->staff)->test(UserManual::class)
            ->set('search', 'qqqqqq')
            ->assertSee('No guides found')
            ->assertDontSee('Welcome to the manual.')
            ->call('clearSearch')
            ->assertSet('search', '')
            ->assertDontSee('No guides found')
            ->assertSee('Welcome to the manual.');
    });

    it('reads the search from the address and highlights the match', function () {
        $this->actingAs($this->staff)->get(route('manual.index', ['q' => 'zebra']))->assertOk()
            ->assertSee('<mark>Zebra</mark>', false)
            ->assertDontSee('Welcome to the manual.');
    });

    it('escapes what was typed', function () {
        $this->actingAs($this->staff)
            ->get(route('manual.index', ['q' => '<script>alert(1)</script>']))
            ->assertOk()
            ->assertDontSee('<script>alert(1)', false);
    });

    it('escapes markup found in guide text and titles', function () {
        File::put($this->manualDir.'/guides/last-guide.md', 'Lantern <img src=x onerror=alert(1)> `<b>bold</b>` [bad](javascript:alert(2))');

        $this->actingAs($this->staff);

        foreach ([route('manual.show', 'last-guide'), route('manual.index', ['q' => 'lantern bold'])] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Lantern')
                ->assertDontSee('<img src=x', false)
                ->assertDontSee('<b>bold</b>', false)
                ->assertDontSee('href="javascript:', false);
        }
    });
});

describe('job filter', function () {
    it('limits the list and the search to the chosen job', function () {
        Livewire::actingAs($this->staff)->test(UserManual::class)
            ->set('role', 'approver')
            ->assertSee('Zebra labels')
            ->assertDontSee('Counting shelves')
            ->call('clearRole')
            ->assertSee('Counting shelves');

        expect(manualResults($this->staff, 'zebra', 'approver'))->toBe(['zebra-title']);
    });

    it('shows every job when the address names an unknown or hidden one', function (string $for) {
        Livewire::withQueryParams(['for' => $for])
            ->actingAs($this->staff)
            ->test(UserManual::class)
            ->assertSet('role', '')
            ->assertSee('Counting shelves')
            ->assertSee('Zebra labels');
    })->with(['nonsense', 'administrator']);

    it('lets an admin filter by the administrator job', function () {
        Livewire::withQueryParams(['for' => 'administrator'])
            ->actingAs($this->admin)
            ->test(UserManual::class)
            ->assertSet('role', 'administrator')
            ->assertSee('Secret accounts')
            ->assertDontSee('Counting shelves');
    });
});

describe('gated guides', function () {
    it('keeps them out of the list, search, related, previous and next and inner links for staff', function () {
        $this->actingAs($this->staff);
        $secret = route('manual.show', 'users-guide');

        $this->get(route('manual.index'))->assertOk()
            ->assertDontSee('Secret accounts')
            ->assertDontSee('Administration');

        expect(manualResults($this->staff, 'xylophone'))->toBeEmpty()
            ->and(manualResults($this->staff, 'accounts'))->not->toContain('users-guide');

        // Linked and related from open-guide: the link text stays, the link goes.
        $this->get(route('manual.show', 'open-guide'))->assertOk()
            ->assertSee('the accounts page')
            ->assertSee('href="'.route('manual.show', 'zebra-title').'"', false)
            ->assertDontSee('href="'.$secret.'"', false)
            ->assertDontSee('Secret accounts');

        // Neighbouring guide in reading order.
        $this->get(route('manual.show', 'last-guide'))->assertOk()
            ->assertDontSee('href="'.$secret.'"', false)
            ->assertDontSee('href="'.route('manual.show', 'requests-guide').'"', false);
    });

    it('returns 404 to staff for the guide and for an image only it shows', function () {
        $this->actingAs($this->staff);

        $this->get(route('manual.show', 'users-guide'))->assertNotFound();
        $this->get(route('manual.image', 'admin-only.png'))->assertNotFound();
        $this->get(route('manual.image', 'shared.png'))->assertOk();
    });

    it('shows them to an admin', function () {
        $this->actingAs($this->admin);

        $this->get(route('manual.index'))->assertOk()->assertSee('Secret accounts');
        $this->get(route('manual.show', 'open-guide'))->assertOk()
            ->assertSee('href="'.route('manual.show', 'users-guide').'"', false);
        $this->get(route('manual.show', 'users-guide'))->assertOk();
        $this->get(route('manual.image', 'admin-only.png'))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    });

    it('opens the Registration Requests guide to staff only while the switch is on', function () {
        $this->actingAs($this->staff);

        $this->get(route('manual.show', 'requests-guide'))->assertNotFound();
        $this->get(route('manual.image', 'queue.png'))->assertNotFound();
        $this->get(route('manual.index'))->assertDontSee('Registration queue');

        IntegrationSettings::setRegistrationRequestsVisible(true);

        $this->get(route('manual.show', 'requests-guide'))->assertOk();
        $this->get(route('manual.image', 'queue.png'))->assertOk();
        $this->get(route('manual.index'))->assertSee('Registration queue');
    });

    it('shows an admin the Registration Requests guide while the switch is off', function () {
        $this->actingAs($this->admin)->get(route('manual.show', 'requests-guide'))->assertOk();
    });

    it('returns 404 on the next action once an admin reading an admin guide is demoted', function () {
        $page = Livewire::actingAs($this->admin)->test(UserManual::class, ['guide' => 'users-guide'])
            ->assertOk();

        $this->admin->forceFill(['is_admin' => false])->save();

        $page->set('search', 'anything')->assertNotFound();
    });
});

it('serves no image that a readable guide does not show', function (string $path) {
    $this->actingAs($this->admin)->get('/manual/images/'.$path)->assertNotFound();
})->with([
    'unused file' => 'unused.png',
    'missing file' => 'missing.png',
    'parent folder' => '../manual.json',
    'encoded parent folder' => '..%2Fmanual.json',
    'encoded backslash' => '..%5Cmanual.json',
    'dot dot' => '..',
]);
