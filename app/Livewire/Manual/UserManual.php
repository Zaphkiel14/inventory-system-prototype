<?php

namespace App\Livewire\Manual;

use App\Enums\ManualRole;
use App\Models\User;
use App\Support\Manual\ManualLibrary;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The User Manual: one guide beside the list of guides, with search and a
 * filter by job. Opens on the first guide, the overview. Read-only.
 */
class UserManual extends Component
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** A ManualRole value, or '' for every job. */
    #[Url(as: 'for', except: '')]
    public string $role = '';

    /** Null at /manual, which shows the first guide. */
    #[Locked]
    public ?string $slug = null;

    public function mount(?string $guide = null): void
    {
        $this->slug = $guide;
        $this->normalise();
    }

    public function updated(): void
    {
        $this->normalise();
    }

    public function clearSearch(): void
    {
        $this->search = '';
    }

    public function clearRole(): void
    {
        $this->role = '';
    }

    public function render(ManualLibrary $library): View
    {
        $this->normalise();

        $user = $this->user();
        $role = ManualRole::tryFrom($this->role);
        $slug = $this->slug ?? $library->firstSlug($user);

        // Checked on every request: a demoted admin loses an admin guide on their next action.
        $guide = $slug === null ? null : $library->find($user, $slug, $role);

        abort_if($guide === null, 404);

        [$previous, $next] = $library->neighbours($user, $guide['slug'], $role);

        return view('livewire.manual.user-manual', [
            'sections' => $library->sections($user, $role),
            'guide' => $guide,
            'html' => $library->html($user, $guide['slug'], $role),
            'results' => trim($this->search) === '' ? null : $library->search($user, $this->search, $role),
            'related' => $library->related($user, $guide['slug'], $role),
            'previous' => $previous,
            'next' => $next,
            'roleOptions' => ManualRole::optionsFor($user),
        ])->title($this->slug === null ? 'User Manual' : $guide['title']);
    }

    /**
     * Both values come from the query string: cap the search and drop a job
     * that doesn't exist or isn't offered to this user.
     */
    private function normalise(): void
    {
        $this->search = mb_substr($this->search, 0, ManualLibrary::MAX_QUERY_LENGTH);

        if (ManualRole::tryFrom($this->role)?->isVisibleTo($this->user()) !== true) {
            $this->role = '';
        }
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
