<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Http\Middleware;

use App\Support\Odac\Contribution;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The contribution routes answer 404 while the contribution side is closed. */
class EnsureProposalsOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Contribution::open(), 404);

        return $next($request);
    }
}
