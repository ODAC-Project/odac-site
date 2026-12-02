<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answer the account chip without starting a session for a stranger.
 *
 * WHAT IT REPAIRS. `/compte` sits in the `contribution` group, so reaching the
 * controller means StartSession and ValidateCsrfToken have already run, and
 * the controller then calls `csrf_token()`. The chip asks for it on EVERY
 * page — so every anonymous reader of a public registry was handed a session
 * cookie and an XSRF-TOKEN, and the server opened a session for each visit.
 *
 * The HTML stayed shareable, which is what I had checked. But /confidentialite
 * promises in so many words that the reading pages set no cookie, and that
 * promise is published. A page can be cacheable and still break it.
 *
 * So: no session cookie in the request means nobody to look up. Answer "not
 * signed in" here, before the session middleware, and let the visitor leave as
 * they came. Someone carrying a session falls through to the controller.
 */
class AnonymousAccountState
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->cookies->has((string) config('session.cookie'))) {
            return $next($request);
        }

        return response()
            ->json(['signed_in' => false, 'pseudonym' => null])
            ->header('Cache-Control', 'no-store, private');
    }
}
