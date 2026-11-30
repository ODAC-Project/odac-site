<?php

// SPDX-License-Identifier: Apache-2.0

return [

    /*
    | Where the CI publishes `latest.json` (the artifact sits next to it, its
    | name in the pointer resolves relative to it). The URL or path of
    | latest.json itself, or of the folder holding it.
    */
    'source' => env('ODAC_SOURCE', 'https://raw.githubusercontent.com/ODAC-Project/ODAC/main/dist/latest.json'),

    /*
    | Local directory (under storage/app) that keeps EVERY ingested artifact.
    | Artifacts are content-addressed: old ones are never deleted, a client
    | holding an old URL must still get the same bytes behind it.
    */
    'artifacts_dir' => 'odac/artifacts',

    /*
    | How the fingerprint in the artifact name is derived from its bytes.
    | `sha256-16`: the first 16 hex characters of the SHA-256 of the file,
    | as tools/build.py computes it (`sha256(body).hexdigest()[:16]`).
    */
    'fingerprint' => env('ODAC_FINGERPRINT', 'sha256-16'),

    // Refuse anything larger (the artifact is ~5.5 MB raw on 2026-11-26).
    'max_artifact_bytes' => (int) env('ODAC_MAX_ARTIFACT_BYTES', 64 * 1024 * 1024),

    'http_timeout' => (int) env('ODAC_HTTP_TIMEOUT', 30),

    /*
    | Exact Cache-Control values, right from day one (a CDN may come later on
    | the same host name, and it will obey these).
    |  - the pointer is the only mutable file: short cache, then revalidate
    |    with If-None-Match (a 304 costs one indexed read);
    |  - an artifact URL carries its fingerprint, so its bytes never change.
    */
    'cache' => [
        'pointer' => 'public, max-age=300, must-revalidate',
        'artifact' => 'public, max-age=31536000, immutable',
        'pages' => 'public, max-age=300',
        'missing' => 'no-store',
    ],

    /*
    | Reverse proxies allowed to set X-Forwarded-*: an explicit, NAMED list
    | (comma separated IPs or CIDR). Empty means nginx is the first hop and
    | REMOTE_ADDR is the client. `*` is refused at boot: it would let any
    | client choose its own IP through X-Forwarded-For.
    */
    'trusted_proxies' => env('ODAC_TRUSTED_PROXIES', ''),

    'per_page' => 48,

    // Where the "contribuer" button leads (v1: the contribution flow lives on
    // mozaiklabs.fr). Empty: the button is not shown.
    'contribute_url' => env('ODAC_CONTRIBUTE_URL', ''),

    /*
    | Sign-in with a Mozaik Labs account, for free-text proposals. mozaiklabs.fr
    | signs a short-lived token with the shared secret (see MozaikToken). An
    | empty secret switches the sign-in off: the proposal page then offers
    | GitHub only.
    */
    'mozaik' => [
        'connect_url' => env('ODAC_MOZAIK_CONNECT_URL', 'https://mozaiklabs.fr/odac/connect'),
        'secret' => env('ODAC_MOZAIK_SECRET', ''),
    ],

    /*
    | Where proposals go. With a token (fine-grained, Issues: read and write on
    | the BDD only), each proposal becomes an issue there; without one they stay
    | in the database for a curator (php artisan odac:proposals).
    */
    'proposals' => [
        'github_token' => env('ODAC_GITHUB_TOKEN', ''),
        'github_repo' => env('ODAC_GITHUB_REPO', 'ODAC-Project/ODAC'),

        /*
        | Notify the curator by mail, through Resend, as soon as a proposal is
        | stored. Until 2026-12-01 nothing was sent at all: a proposal waited in
        | the database for someone to run `php artisan odac:proposals`, so the
        | one person who could act on it had no way of knowing it existed.
        |
        | An empty key switches the mail off and the proposal simply stays in the
        | queue - the same shape as the GitHub token above, and for the same
        | reason: a missing secret must degrade, never fail a contribution the
        | person has already made.
        |
        | `notify_from` has to be a domain verified in the Resend account, or the
        | API refuses the send. It is never the contributor's address: a
        | contributor is a chosen pseudonym here and we do not hold their mail.
        */
        'resend_key' => env('ODAC_RESEND_KEY', ''),
        'notify_to' => env('ODAC_NOTIFY_TO', 'remi@tune.audio'),
        'notify_from' => env('ODAC_NOTIFY_FROM', 'ODAC <odac@tune.audio>'),
    ],
];
