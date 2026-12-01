<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RequirePassword (password.confirm) that also stops Livewire updates.
 *
 * For JSON-accepting requests the parent returns a 423 response instead of a
 * redirect. Livewire runs persistent middleware through a pipeline and only
 * aborts on a redirect, so a crafted Livewire update with
 * `Accept: application/json` would run the action anyway. Throwing the 423
 * makes it stop in every case; browser requests still redirect to the
 * confirm-password page as before.
 */
class RequirePasswordConfirmation extends RequirePassword
{
    /**
     * @param  Closure(Request): (Response)  $next
     * @param  string|null  $redirectToRoute
     * @param  string|int|null  $passwordTimeoutSeconds
     */
    public function handle($request, Closure $next, $redirectToRoute = null, $passwordTimeoutSeconds = null): Response
    {
        $response = parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);

        if ($response->getStatusCode() === 423) {
            throw new HttpResponseException($response);
        }

        return $response;
    }
}
