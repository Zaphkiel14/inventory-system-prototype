<?php

namespace App\Enums;

use App\Models\User;

/**
 * The jobs a User Manual guide is written for, used to filter the guides.
 * They only describe the reader: the app has no such roles.
 */
enum ManualRole: string
{
    case Requester = 'requester';
    case Stock = 'stock';
    case Approver = 'approver';
    case Issuer = 'issuer';
    case Property = 'property';
    case Administrator = 'administrator';

    public function label(): string
    {
        return match ($this) {
            self::Requester => 'Requester',
            self::Stock => 'Receiving & stock',
            self::Approver => 'Approver',
            self::Issuer => 'Issuer',
            self::Property => 'Property officer',
            self::Administrator => 'Administrator',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Requester => 'sky',
            self::Stock => 'green',
            self::Approver => 'amber',
            self::Issuer => 'violet',
            self::Property => 'teal',
            self::Administrator => 'rose',
        };
    }

    public function isVisibleTo(User $user): bool
    {
        return $this !== self::Administrator || $user->isAdmin();
    }

    /**
     * The filter choices a user is offered, as value => label.
     *
     * @return array<string, string>
     */
    public static function optionsFor(User $user): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            if ($role->isVisibleTo($user)) {
                $options[$role->value] = $role->label();
            }
        }

        return $options;
    }
}
