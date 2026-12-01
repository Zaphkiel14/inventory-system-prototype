<?php

namespace App\Services\Users;

use App\Models\User;

/**
 * Keeps at least one active admin and stops admins from locking themselves out.
 *
 * Call it inside a DB transaction with the target row already locked: the
 * remaining-admin count locks the other admin rows, so two admins demoting
 * each other at the same time can't both succeed.
 */
class UserAccessGuard
{
    /**
     * The reasons the change isn't allowed, keyed by field (is_admin / is_active).
     *
     * @return array<string, string>
     */
    public function violations(User $actor, User $target, bool $isAdmin, bool $isActive): array
    {
        $errors = [];

        if ($actor->is($target)) {
            if (! $isAdmin && $target->is_admin) {
                $errors['is_admin'] = __("You can't remove your own admin access.");
            }

            if (! $isActive && $target->is_active) {
                $errors['is_active'] = __("You can't deactivate your own account.");
            }

            if ($errors !== []) {
                return $errors;
            }
        }

        $wasActiveAdmin = $target->is_admin && $target->is_active;
        $staysActiveAdmin = $isAdmin && $isActive;

        if ($wasActiveAdmin && ! $staysActiveAdmin && ! $this->hasOtherActiveAdmin($target)) {
            $field = $isAdmin ? 'is_active' : 'is_admin';
            $errors[$field] = __('At least one active admin is required. Make another user an admin first.');
        }

        return $errors;
    }

    protected function hasOtherActiveAdmin(User $target): bool
    {
        return User::query()
            ->admins()
            ->active()
            ->whereKeyNot($target->getKey())
            ->lockForUpdate()
            ->count() > 0;
    }
}
