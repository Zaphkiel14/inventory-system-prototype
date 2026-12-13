<?php

namespace App\Livewire\Concerns;

use App\Services\AdministrativeAreas\AdministrativeAreaService;
use Closure;
use Throwable;

trait ValidatesAdministrativeArea
{
    /**
     * The area must exist in the administrative-areas API (any level).
     */
    protected function knownArea(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            try {
                $area = app(AdministrativeAreaService::class)->find((int) $value);
            } catch (Throwable) {
                $fail('Administrative areas could not be loaded. Please try again later.');

                return;
            }

            if ($area === null) {
                $fail('Select a valid :attribute.');
            }
        };
    }
}
