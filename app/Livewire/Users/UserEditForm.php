<?php

namespace App\Livewire\Users;

use App\Livewire\Forms\UserManagementForm;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Edit User" modal, opened by the list's edit-user event.
 */
class UserEditForm extends Component
{
    public UserManagementForm $form;

    public function mount(): void
    {
        Gate::authorize('manage-users');
    }

    #[On('edit-user')]
    public function edit(int $id): void
    {
        Gate::authorize('manage-users');

        $this->form->resetValidation();
        $this->form->load(User::findOrFail($id));

        Flux::modal('user-edit-form')->show();
    }

    /**
     * Whether the admin is editing their own account. The view disables the
     * admin and active switches with it; the form still rejects the change.
     */
    #[Computed]
    public function editingSelf(): bool
    {
        return $this->form->userId !== null && $this->form->userId === Auth::id();
    }

    public function save(): void
    {
        Gate::authorize('manage-users');

        if ($this->form->userId === null) {
            return;
        }

        $user = $this->form->update();

        Flux::modal('user-edit-form')->close();

        Flux::toast(
            text: "{$user->name} was updated.",
            heading: 'Success',
            variant: 'success'
        );

        $this->dispatch('user-saved');
    }

    public function render(): View
    {
        return view('livewire.users.user-edit-form');
    }
}
