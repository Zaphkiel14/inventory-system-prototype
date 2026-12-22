<?php

namespace App\Livewire\Users;

use App\Livewire\Concerns\SortsTable;
use App\Models\User;
use App\Services\Users\UserAccessGuard;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Defer;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admin-only list of user accounts with search, sort and quick admin/active toggles.
 *
 * Deferred: the page paints a skeleton first and loads the list straight after paint.
 */
#[Defer]
#[Title('Users')]
class UserList extends Component
{
    use SortsTable {
        sort as protected sortTable;
    }
    use WithPagination;

    public string $search = '';

    public string $sortBy = 'name';

    public string $sortDirection = 'asc';

    /** Page sizes the list allows; anything else falls back to the first. */
    private const PER_PAGE_OPTIONS = [10, 25, 50];

    public int $perPage = 10;

    public function mount(): void
    {
        Gate::authorize('manage-users');
    }

    public function sort(string $column): void
    {
        Gate::authorize('manage-users');

        $this->sortTable($column);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[On('user-saved')]
    public function refreshUsers(): void
    {
        unset($this->users);
    }

    public function openEdit(int $id): void
    {
        Gate::authorize('manage-users');

        $this->dispatch('edit-user', id: $id)->to(UserEditForm::class);
    }

    public function toggleAdmin(int $id): void
    {
        Gate::authorize('manage-users');

        $this->changeAccess($id, fn (User $user): array => [! $user->is_admin, $user->is_active]);
    }

    public function toggleActive(int $id): void
    {
        Gate::authorize('manage-users');

        $this->changeAccess($id, fn (User $user): array => [$user->is_admin, ! $user->is_active]);
    }

    /** @return LengthAwarePaginator<int, User> */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return User::query()
            ->select(['id', 'name', 'email', 'is_admin', 'is_active', 'notify_stock_alerts', 'notify_new_requests', 'created_at'])
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query->where('name', 'like', "%{$this->search}%")
                        ->orWhere('email', 'like', "%{$this->search}%");
                });
            })
            ->orderBy($this->sortColumn() ?? 'name', $this->sortDirection())
            ->orderBy('id')
            ->paginate($this->pageSize());
    }

    /**
     * Skeleton shown until the deferred load returns.
     *
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        return view('livewire.users.placeholders.user-list');
    }

    /** @return array<string, string> */
    public function sortOptions(): array
    {
        return [
            'name' => 'Name',
            'email' => 'Email',
            'is_admin' => 'Role',
            'is_active' => 'Status',
            'created_at' => 'Created',
        ];
    }

    public function render(): View
    {
        return view('livewire.users.user-list');
    }

    /**
     * Apply a new admin/active pair to one user, unless UserAccessGuard objects.
     *
     * @param  callable(User): array{0: bool, 1: bool}  $next
     */
    protected function changeAccess(int $id, callable $next): void
    {
        /** @var User $actor */
        $actor = Auth::user();

        $result = DB::transaction(function () use ($actor, $id, $next): string|User {
            $user = User::query()->lockForUpdate()->findOrFail($id);

            [$isAdmin, $isActive] = $next($user);

            $violations = app(UserAccessGuard::class)->violations($actor, $user, $isAdmin, $isActive);

            if ($violations !== []) {
                return reset($violations);
            }

            $user->is_admin = $isAdmin;
            $user->is_active = $isActive;
            $user->save();

            return $user;
        }, attempts: 3);

        if (is_string($result)) {
            Flux::toast(text: $result, heading: 'Not allowed', variant: 'danger');

            return;
        }

        unset($this->users);

        Flux::toast(
            text: match (true) {
                $result->wasChanged('is_admin') => $result->is_admin
                    ? "{$result->name} is now an admin."
                    : "{$result->name} is no longer an admin.",
                default => $result->is_active
                    ? "{$result->name} can sign in again."
                    : "{$result->name} has been deactivated.",
            },
            heading: 'Success',
            variant: 'success'
        );
    }

    /**
     * The page size, limited to PER_PAGE_OPTIONS (perPage is client-writable).
     */
    protected function pageSize(): int
    {
        return in_array($this->perPage, self::PER_PAGE_OPTIONS, true) ? $this->perPage : self::PER_PAGE_OPTIONS[0];
    }
}
