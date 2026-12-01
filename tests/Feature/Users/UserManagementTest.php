<?php

use App\Livewire\Users\UserCreateForm;
use App\Livewire\Users\UserEditForm;
use App\Livewire\Users\UserList;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin', 'email' => 'ada@example.com']);
});

describe('access', function () {
    it('sends guests to the login page', function () {
        $this->get(route('users.index'))->assertRedirect(route('login'));
    });

    it('forbids non-admins from the users page before asking for a password confirmation', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('users.index'))
            ->assertForbidden();
    });

    it('shows the users page to an admin who recently confirmed their password', function () {
        $this->actingAs($this->admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('users.index'))
            ->assertOk();
    });

    it('asks an admin without a recent confirmation to confirm their password', function () {
        $this->actingAs($this->admin)
            ->get(route('users.index'))
            ->assertRedirect(route('password.confirm'));
    });

    it('shows the Users sidebar item to admins only', function () {
        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertSee(route('users.index'), false);

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertDontSee(route('users.index'), false);
    });
});

describe('non-admin calling actions directly', function () {
    beforeEach(function () {
        $this->staff = User::factory()->create(['email' => 'staff@example.com']);
    });

    it('cannot toggle admin or active on the list', function (string $method) {
        $list = Livewire::actingAs($this->admin)->withoutLazyLoading()->test(UserList::class);

        $this->actingAs($this->staff);
        $list->call($method, $this->staff->id)->assertForbidden();

        $this->staff->refresh();
        expect($this->staff->is_admin)->toBeFalse()
            ->and($this->staff->is_active)->toBeTrue();
    })->with(['toggleAdmin', 'toggleActive']);

    it('cannot create a user', function () {
        $form = Livewire::actingAs($this->admin)->test(UserCreateForm::class);

        $this->actingAs($this->staff);
        $form->set('form.name', 'Sneaky')
            ->set('form.email', 'sneaky@example.com')
            ->set('form.password', 'Str0ng!Passw0rd#2026')
            ->set('form.password_confirmation', 'Str0ng!Passw0rd#2026')
            ->set('form.is_admin', true)
            ->call('save')
            ->assertForbidden();

        expect(User::where('email', 'sneaky@example.com')->exists())->toBeFalse();
    });

    it('cannot save an edit', function () {
        $form = Livewire::actingAs($this->admin)->test(UserEditForm::class)
            ->dispatch('edit-user', id: $this->staff->id);

        $this->actingAs($this->staff);
        $form->set('form.is_admin', true)->call('save')->assertForbidden();

        expect($this->staff->refresh()->is_admin)->toBeFalse();
    });
});

describe('as an admin', function () {
    beforeEach(function () {
        $this->actingAs($this->admin);
    });

    it('lists and searches users', function () {
        User::factory()->create(['name' => 'Bea Nurse', 'email' => 'bea@example.com']);
        User::factory()->create(['name' => 'Carl Clerk', 'email' => 'carl@example.com']);

        Livewire::withoutLazyLoading()->test(UserList::class)
            ->assertSee('Bea Nurse')
            ->assertSee('Carl Clerk')
            ->set('search', 'bea@')
            ->assertSee('Bea Nurse')
            ->assertDontSee('Carl Clerk');
    });

    it('sorts users by name in both directions', function () {
        User::factory()->create(['name' => 'Zed Zebra']);
        User::factory()->create(['name' => 'Bea Nurse']);

        Livewire::withoutLazyLoading()->test(UserList::class)
            ->assertSeeInOrder(['Ada Admin', 'Bea Nurse', 'Zed Zebra'])
            ->call('sort', 'name')
            ->assertSeeInOrder(['Zed Zebra', 'Bea Nurse', 'Ada Admin'])
            ->call('sort', 'name')
            ->assertSeeInOrder(['Ada Admin', 'Bea Nurse', 'Zed Zebra']);
    });

    it('creates a verified non-admin user who can log in', function () {
        Livewire::test(UserCreateForm::class)
            ->set('form.name', 'New Staff')
            ->set('form.email', 'new.staff@example.com')
            ->set('form.password', 'Str0ng!Passw0rd#2026')
            ->set('form.password_confirmation', 'Str0ng!Passw0rd#2026')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('user-saved');

        $user = User::where('email', 'new.staff@example.com')->firstOrFail();
        expect($user->is_admin)->toBeFalse()
            ->and($user->is_active)->toBeTrue()
            ->and($user->email_verified_at)->not->toBeNull()
            ->and($user->password)->not->toBe('Str0ng!Passw0rd#2026')
            ->and(Hash::check('Str0ng!Passw0rd#2026', $user->password))->toBeTrue();

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => 'new.staff@example.com', 'password' => 'Str0ng!Passw0rd#2026']);
        $this->assertAuthenticatedAs($user);
    });

    it('does not let is_admin or is_active be mass-assigned', function () {
        expect(fn () => User::create([
            'name' => 'Mass Assign',
            'email' => 'mass@example.com',
            'password' => 'Str0ng!Passw0rd#2026',
            'is_admin' => true,
            'is_active' => false,
        ]))->toThrow(MassAssignmentException::class);

        expect(User::where('email', 'mass@example.com')->exists())->toBeFalse();
    });

    it('rejects a duplicate email on edit', function () {
        $user = User::factory()->create(['email' => 'bea@example.com']);

        Livewire::test(UserEditForm::class)
            ->dispatch('edit-user', id: $user->id)
            ->set('form.email', 'ada@example.com')
            ->call('save')
            ->assertHasErrors(['form.email']);

        expect($user->refresh()->email)->toBe('bea@example.com');
    });

    it('keeps the old password when the edit leaves it blank', function () {
        $user = User::factory()->create();
        $oldHash = $user->password;

        Livewire::test(UserEditForm::class)
            ->dispatch('edit-user', id: $user->id)
            ->assertSet('form.name', $user->name)
            ->set('form.name', 'Renamed')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('user-saved');

        $user->refresh();
        expect($user->name)->toBe('Renamed')
            ->and($user->password)->toBe($oldHash);
    });

    it('promotes and demotes another user', function () {
        $user = User::factory()->create();

        Livewire::withoutLazyLoading()->test(UserList::class)->call('toggleAdmin', $user->id);
        expect($user->refresh()->is_admin)->toBeTrue();

        Livewire::withoutLazyLoading()->test(UserList::class)->call('toggleAdmin', $user->id);
        expect($user->refresh()->is_admin)->toBeFalse();
    });

    it('cannot demote or deactivate themselves from the list', function (string $method) {
        Livewire::withoutLazyLoading()->test(UserList::class)->call($method, $this->admin->id);

        $this->admin->refresh();
        expect($this->admin->is_admin)->toBeTrue()
            ->and($this->admin->is_active)->toBeTrue();
    })->with(['toggleAdmin', 'toggleActive']);

    it('cannot demote or deactivate themselves through the edit form', function (string $field) {
        Livewire::test(UserEditForm::class)
            ->dispatch('edit-user', id: $this->admin->id)
            ->set("form.{$field}", false)
            ->call('save')
            ->assertHasErrors(["form.{$field}"]);

        $this->admin->refresh();
        expect($this->admin->is_admin)->toBeTrue()
            ->and($this->admin->is_active)->toBeTrue();
    })->with(['is_admin', 'is_active']);

    it('can demote or deactivate an admin while another active admin remains', function (string $method, string $attribute) {
        $other = User::factory()->admin()->create();

        Livewire::withoutLazyLoading()->test(UserList::class)->call($method, $other->id);

        expect($other->refresh()->{$attribute})->toBeFalse();
    })->with([
        ['toggleAdmin', 'is_admin'],
        ['toggleActive', 'is_active'],
    ]);

    it('rejects tampering with the locked user id on edit', function () {
        $user = User::factory()->create();

        Livewire::test(UserEditForm::class)
            ->dispatch('edit-user', id: $user->id)
            ->set('form.userId', $this->admin->id);
    })->throws(CannotUpdateLockedPropertyException::class);
});

describe('seeded admin', function () {
    it('creates an active admin from the configured account outside production', function () {
        config()->set('admin.email', 'boss@example.com');
        config()->set('admin.password', 'Configured!Passw0rd');

        $this->seed(DatabaseSeeder::class);

        $seeded = User::where('email', 'boss@example.com')->firstOrFail();
        expect($seeded->is_admin)->toBeTrue()
            ->and($seeded->is_active)->toBeTrue()
            ->and(Hash::check('Configured!Passw0rd', $seeded->password))->toBeTrue();
    });

    it('refuses to seed in production without a configured email and password', function () {
        app()->detectEnvironment(fn () => 'production');
        config()->set('admin.email', '');
        config()->set('admin.password', '');
        $usersBefore = User::count();

        expect(fn () => app(DatabaseSeeder::class)->run())->toThrow(RuntimeException::class, 'ADMIN_EMAIL');
        expect(User::count())->toBe($usersBefore);
    });
});
