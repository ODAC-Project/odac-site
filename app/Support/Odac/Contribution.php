<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Support\Odac;

/**
 * Whether the contribution side is open. One answer for the routes (404 when
 * closed), the shared page props (no link to a closed page) and the tests.
 *
 * Open only when ALL hold: the switch is on, the legal texts are marked
 * validated in code, and a Mozaik Labs client is configured. The switch alone
 * is not enough on purpose: turning it on in an .env must not publish a form
 * whose consent text no lawyer has read.
 */
final class Contribution
{
    public static function open(): bool
    {
        return (bool) config('odac.proposals_open')
            && (bool) config('odac.legal.validated')
            && (string) config('odac.mozaik.client_id') !== '';
    }

    /** What a contribution published on GitHub is signed with when no pseudonym was chosen. */
    public const ANONYMOUS = 'anonymous';
}
