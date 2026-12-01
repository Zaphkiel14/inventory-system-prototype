<?php

namespace App\Livewire\Users;

use App\Livewire\Forms\UserManagementForm;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * "Add User" modal. The list opens it client-side, so the form is reset after
 * each save rather than when the modal opens.
 */
class UserCreateForm extends Component
{
    public UserManagementForm $form;

    public function mount(): void
    {
        Gate::authorize('manage-users');

        $this->form->initialize();
    }

    public function save(): void
    {
        Gate::authorize('manage-users');

        $user = $this->form->store();

        Flux::modal('user-create-form')->close();

        Flux::toast(
            text: "{$user->name} can now sign in.",
            heading: 'User created',
            variant: 'success'
        );

        $this->dispatch('user-saved');
    }

    public function render(): View
    {
        return view('livewire.users.user-create-form');
    }
}
