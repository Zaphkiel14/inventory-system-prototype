<?php

namespace App\Support;

use App\Models\Settings;

/**
 * Settings for the PMSS integration, stored in the `settings` table like
 * PropertySettings. The ICT category is found by its saved id, never by name.
 * The Registration Requests page is hidden from non-admins unless switched on.
 */
final class IntegrationSettings
{
    public const ICT_CATEGORY_ID = 'integrations.ict_category_id';

    public const REGISTRATION_REQUESTS_VISIBLE = 'integrations.registration_requests_visible';

    /** Abilities a PMSS token may hold. */
    public const ABILITY_ICT_PROPERTIES_READ = 'ict-properties:read';

    public const ABILITY_REGISTRATION_REQUESTS_CREATE = 'registration-requests:create';

    /**
     * @return list<string>
     */
    public static function abilities(): array
    {
        return [self::ABILITY_ICT_PROPERTIES_READ, self::ABILITY_REGISTRATION_REQUESTS_CREATE];
    }

    public static function ictCategoryId(): ?int
    {
        $value = InventoryCache::settings()[self::ICT_CATEGORY_ID] ?? null;

        return filled($value) ? (int) $value : null;
    }

    public static function setIctCategoryId(int $id): void
    {
        Settings::query()->updateOrCreate(['key' => self::ICT_CATEGORY_ID], ['value' => $id]);
    }

    /**
     * Whether non-admin staff can see the Registration Requests page.
     * Admins always can, and the API accepts requests either way.
     */
    public static function registrationRequestsVisible(): bool
    {
        return (bool) (int) (InventoryCache::settings()[self::REGISTRATION_REQUESTS_VISIBLE] ?? 0);
    }

    public static function setRegistrationRequestsVisible(bool $on): void
    {
        Settings::query()->updateOrCreate(['key' => self::REGISTRATION_REQUESTS_VISIBLE], ['value' => $on ? 1 : 0]);
    }
}
