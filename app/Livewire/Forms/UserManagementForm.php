<?php

namespace App\Livewire\Forms;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Services\Users\UserAccessGuard;
use App\Support\SessionPasswordHash;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Form;

/**
 * Admin-only create/edit of user accounts. Admin and active flags are set
 * explicitly (they are never mass assignable), and every change to them goes
 * through UserAccessGuard.
 */
class UserManagementForm extends Form
{
    use PasswordValidationRules, ProfileValidationRules;

    #[Locked]
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $is_admin = false;

    public bool $is_active = true;

    public bool $notify_stock_alerts = true;

    public bool $notify_new_requests = true;

    /**
     * Blank state for a new user.
     */
    public function initialize(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    public function load(User $user): void
    {
        $this->reset();

        $this->userId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->is_admin = $user->is_admin;
        $this->is_active = $user->is_active;
        $this->notify_stock_alerts = $user->notify_stock_alerts;
        $this->notify_new_requests = $user->notify_new_requests;
    }

    /**
     * @return array<string, array<int, Password|Unique|ValidationRule|array<mixed>|string>>
     */
    protected function rules(): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($this->userId),
            'password' => $this->userId === null
                ? $this->passwordRules()
                : ['nullable', 'string', Password::default(), 'confirmed'],
            'is_admin' => ['boolean'],
            'is_active' => ['boolean'],
            'notify_stock_alerts' => ['boolean'],
            'notify_new_requests' => ['boolean'],
        ];
    }

    /**
     * Create the user. Admin-created accounts start verified.
     */
    public function store(): User
    {
        $this->normalizeEmail();
        $this->validate();

        $user = DB::transaction(function (): User {
            $user = new User;
            $user->fill([
                'name' => $this->name,
                'email' => $this->email,
                'password' => $this->password,
                'notify_stock_alerts' => $this->notify_stock_alerts,
                'notify_new_requests' => $this->notify_new_requests,
            ]);
            $user->is_admin = $this->is_admin;
            $user->is_active = $this->is_active;
            $user->email_verified_at = now();
            $user->save();

            return $user;
        });

        $this->initialize();

        return $user;
    }

    /**
     * Update the loaded user. A blank password keeps the current one.
     *
     * @throws ValidationException when the change would demote or deactivate
     *                             the acting admin or the last active admin
     */
    public function update(): User
    {
        $this->normalizeEmail();
        $this->validate();

        /** @var User $actor */
        $actor = Auth::user();

        // Retried so two admins demoting each other at once (a deadlock on the
        // admin row locks) doesn't surface as a 500.
        $user = DB::transaction(function () use ($actor): User {
            $user = User::query()->lockForUpdate()->findOrFail($this->userId);

            $violations = app(UserAccessGuard::class)
                ->violations($actor, $user, $this->is_admin, $this->is_active);

            if ($violations !== []) {
                throw ValidationException::withMessages(
                    collect($violations)
                        ->mapWithKeys(fn (string $message, string $field) => [$this->getPropertyName().'.'.$field => $message])
                        ->all(),
                );
            }

            $user->fill([
                'name' => $this->name,
                'email' => $this->email,
                'notify_stock_alerts' => $this->notify_stock_alerts,
                'notify_new_requests' => $this->notify_new_requests,
            ]);

            if ($this->password !== '') {
                $user->password = $this->password;
            }

            $user->is_admin = $this->is_admin;
            $user->is_active = $this->is_active;
            $user->save();

            return $user;
        }, attempts: 3);

        // An admin changing their own password keeps this session; their
        // other sessions (and a changed user's sessions) end via auth.session.
        if ($user->wasChanged('password')) {
            SessionPasswordHash::refreshFor($user);
        }

        $this->reset('password', 'password_confirmation');

        return $user;
    }

    /**
     * Fortify lowercases the email at login (fortify.lowercase_usernames), so
     * store it lowercased too: otherwise a mixed-case address can't sign in
     * and case-only duplicates slip past the unique rule.
     */
    protected function normalizeEmail(): void
    {
        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }
    }
}
