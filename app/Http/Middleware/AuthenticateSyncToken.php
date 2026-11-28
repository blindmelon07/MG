<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets kiosk PCs holding the shared sync token use the sync API. Without a
 * token configured (e.g. on a kiosk itself) the API doesn't exist.
 */
class AuthenticateSyncToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('sync.server_token');

        abort_if($expected === '', 404);

        $given = (string) $request->bearerToken();

        abort_unless($given !== '' && hash_equals($expected, $given), 401, 'Invalid sync token.');

        return $next($request);
    }
}
