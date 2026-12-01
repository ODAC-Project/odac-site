<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Support\Odac;

/**
 * Read a query parameter as text, whatever shape it arrives in.
 *
 * WHY THIS EXISTS, measured on the live site 2026-12-01:
 *
 *     GET /devices          -> 200
 *     GET /devices?q=test   -> 200
 *     GET /devices?q[]=1    -> 500
 *     GET /devices?q%5B%5D=1 -> 500
 *
 * A query parameter written with brackets arrives as an ARRAY, and `(string)`
 * on an array raises "Array to string conversion". Laravel turns PHP warnings
 * into ErrorException, so the warning becomes a 500 and the page is gone.
 *
 * The encoded form going through the same door is what makes this more than a
 * curiosity: `%5B%5D` is what a crawler produces on its own from a malformed
 * link, so the page can be knocked over with no intent at all, repeatedly, and
 * each hit writes a stack trace to the log.
 *
 * A parameter that is not a scalar is not a refusal to report: nobody typed it
 * on purpose and there is nothing to tell them. It is simply ABSENT, which is
 * what `/devices` with no query already means.
 */
final class Query
{
    public static function string(mixed $value, string $default = ''): string
    {
        // Deliberately not is_scalar: a bool would become "1"/"" and a float
        // would carry its own formatting. Only what was really typed.
        return is_string($value) || is_int($value) ? (string) $value : $default;
    }
}
