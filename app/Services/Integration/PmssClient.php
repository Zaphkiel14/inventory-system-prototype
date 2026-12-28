<?php

namespace App\Services\Integration;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

/**
 * Calls the preventive maintenance system (PMSS). PMSS pushes registration
 * requests on a schedule; this asks it to push the waiting ones now.
 */
class PmssClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.pmss.url')) && filled(config('services.pmss.token'));
    }

    /**
     * Ask PMSS to send its waiting registration requests. It only queues them:
     * they arrive later through our own registration request API.
     *
     * @return int how many requests PMSS queued
     *
     * @throws ConnectionException|RequestException|UnexpectedValueException
     */
    public function requestPendingRegistrations(): int
    {
        $response = Http::acceptJson()
            ->withToken((string) config('services.pmss.token'))
            ->withoutRedirecting()
            ->connectTimeout((int) config('services.pmss.connect_timeout', 3))
            ->timeout((int) config('services.pmss.timeout', 5))
            ->post(rtrim((string) config('services.pmss.url'), '/').'/api/v1/registration-requests/send');

        $response->throw();

        $queued = $response->json('data.queued');

        if (! is_int($queued) || $queued < 0) {
            throw new UnexpectedValueException('PMSS returned no "data.queued" count.');
        }

        return $queued;
    }
}
