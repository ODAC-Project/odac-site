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

    /**
     * Add the scheme a person did not type, before the url rule looks.
     *
     * WHY THIS EXISTS. `odac.fr/fiche` is how everyone writes an address, and
     * both doors refused it: the browser, because the field was `type="url"`,
     * and then `url:http,https` on the way in. A contributor who has the right
     * page in front of them was told their source was invalid. The address is
     * not invalid - the scheme is implied, and we are the ones who need it
     * spelled out.
     *
     * IT ADDS, IT NEVER REWRITES. Something that already carries a scheme is
     * returned untouched, right or wrong, so `ftp://x` still gets refused by
     * the rule rather than quietly turned into something else. Something that
     * does not look like a host - a sentence, a bare word, a value that is not
     * even a string because a query arrived as an array - is returned as it is
     * and refused downstream. Guessing past that point would accept text the
     * person never meant as an address.
     */
    public static function normaliseSourceUrl(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }
        $v = trim($value);
        if ($v === '' || preg_match('~^[a-z][a-z0-9+.\-]*:~i', $v) === 1) {
            return $v;
        }

        return preg_match('~^[\w.\-]+\.[a-z]{2,}(?:[:/?#].*)?$~i', $v) === 1 ? 'https://'.$v : $v;
    }
}
