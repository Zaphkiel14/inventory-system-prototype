<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\IntegrationSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Issues a Sanctum token for an integration (e.g. PMSS). Each token belongs
 * to a service user that cannot sign in: it has a random password and is not
 * an admin. Deactivating that user refuses every token it owns.
 */
class IssueApiToken extends Command
{
    protected $signature = 'ims:issue-api-token
        {name : Service user and token name, e.g. pmss}
        {--abilities=* : Abilities to grant (ict-properties:read, registration-requests:create); repeat or comma-separate}';

    protected $description = 'Create an integration API token for a service user and print it once';

    public function handle(): int
    {
        $name = trim((string) $this->argument('name'));
        $slug = Str::slug($name);

        if ($slug === '') {
            $this->components->error('Give the token a name made of letters or numbers.');

            return self::FAILURE;
        }

        $given = array_map('strval', (array) $this->option('abilities'));
        $abilities = collect(explode(',', implode(',', $given)))
            ->map(fn (string $value): string => trim($value))
            ->filter()
            ->unique()
            ->values();

        $unknown = $abilities->reject(fn (string $ability): bool => in_array($ability, IntegrationSettings::abilities(), true));

        if ($abilities->isEmpty() || $unknown->isNotEmpty()) {
            $this->components->error($unknown->isNotEmpty()
                ? 'Unknown abilities: '.$unknown->implode(', ')
                : 'Pass at least one ability with --abilities=.');
            $this->line('Allowed: '.implode(', ', IntegrationSettings::abilities()));

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => "{$slug}@service.invalid"]);

        if ($user->exists && ! $user->is_active) {
            $this->components->error("The service user for \"{$name}\" is inactive. Reactivate it first.");

            return self::FAILURE;
        }

        if (! $user->exists) {
            $user->forceFill([
                'name' => $name,
                'password' => Hash::make(Str::random(64)),
                'is_admin' => false,
                'is_active' => true,
                'notify_stock_alerts' => false,
                'notify_new_requests' => false,
                'email_verified_at' => now(),
                'onboarding_completed_at' => now(),
            ])->save();
        }

        $token = $user->createToken($name, $abilities->all());

        $this->components->info('Token created. Copy it now; it is not shown again.');
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
