<?php

// SPDX-License-Identifier: Apache-2.0

namespace App\Support\Odac;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sign-in with a Mozaik Labs account: OAuth 2.0 authorization code + PKCE
 * (RFC 7636, S256) against the authorization server of mozaiklabs.fr.
 *
 * This site is a public client: it holds no secret, the code verifier kept in
 * the session proves that the code comes back to the browser that asked. The
 * access token is used once, to read the ODAC identity, and is not stored.
 *
 * Nothing here reads a name or an address: /api/v1/odac/identity answers an
 * identifier made for ODAC alone and the state of the consent, which is
 * collected and kept on mozaiklabs.fr.
 */
final class MozaikOAuth
{
    public static function baseUrl(): string
    {
        return rtrim((string) config('odac.mozaik.base_url'), '/');
    }

    public static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    public static function authorizeUrl(string $state, string $verifier, string $redirectUri): string
    {
        return self::baseUrl().'/oauth/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => (string) config('odac.mozaik.client_id'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'code_challenge' => self::challenge($verifier),
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * Where mozaiklabs.fr shows the consent text and records the answer.
     *
     * `lang` TRAVELS WITH THE RETURN ADDRESS. Without it the consent page falls
     * back to its own locale, so someone reading odac.tune.audio in English -
     * by the FR/EN button, by the `odac_lang` cookie, or by Accept-Language -
     * was handed a consent text in the other language and asked to agree to it.
     * Agreeing to a text one cannot read is not consent. The texts exist on
     * both sides (`lang/fr/odac.php` and `lang/en/odac.php`); only the choice
     * was being dropped on the way over.
     *
     * It is a REQUEST, not a guarantee: mozaiklabs.fr has to honour `?lang`.
     * Sending it costs nothing if it does not, and the day it does, nothing
     * here needs to change.
     */
    public static function consentUrl(string $return): string
    {
        return self::baseUrl().'/odac/consentement?'.http_build_query([
            'return' => $return,
            'lang' => app()->getLocale(),
        ]);
    }

    /** The code for an access token. Null on any refusal: the caller says "try again". */
    public static function exchange(string $code, string $verifier, string $redirectUri): ?string
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(10)->post(self::baseUrl().'/oauth/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
                'client_id' => (string) config('odac.mozaik.client_id'),
                'code_verifier' => $verifier,
            ]);
        } catch (Throwable $e) {
            Log::warning('odac: mozaiklabs token endpoint unreachable', ['error' => $e::class]);

            return null;
        }
        $token = $response->successful() ? $response->json('access_token') : null;
        if (! is_string($token) || $token === '') {
            Log::warning('odac: mozaiklabs refused the code', ['status' => $response->status()]);

            return null;
        }

        return $token;
    }

    /**
     * @return array{sub: string, consent_current: bool, consent_version: ?string}|null
     */
    public static function identity(string $accessToken): ?array
    {
        try {
            $response = Http::withToken($accessToken)->acceptJson()->timeout(10)
                ->get(self::baseUrl().'/api/v1/odac/identity');
        } catch (Throwable $e) {
            Log::warning('odac: mozaiklabs identity unreachable', ['error' => $e::class]);

            return null;
        }
        $sub = $response->successful() ? $response->json('sub') : null;
        if (! is_string($sub) || ! preg_match('/^[A-Za-z0-9_-]{16,128}$/', $sub)) {
            Log::warning('odac: no usable identity from mozaiklabs', ['status' => $response->status()]);

            return null;
        }
        $version = $response->json('consent.version');

        return [
            'sub' => $sub,
            'consent_current' => $response->json('consent.current') === true,
            'consent_version' => is_string($version) ? mb_substr($version, 0, 64) : null,
        ];
    }
}
