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
    | THE SWITCH of the contribution side: /proposer, /proposer/fiche and the
    | Mozaik Labs sign-in. OFF by default, and it stays off whatever the
    | environment says while `legal.validated` below is false. The texts
    | (/conditions, /confidentialite, and the consent text on mozaiklabs.fr)
    | were published in version 2026-12-01 when Bertrand opened the
    | contribution, on Rémi's advice, without a lawyer's review (decision of
    | 2026-12-01). While it is off those routes answer 404 and no page links
    | to them.
    */
    'proposals_open' => (bool) env('ODAC_PROPOSALS_OPEN', false),

    /*
    | The terms and privacy pages. `validated` is set in CODE, not in the
    | environment, on purpose: validating means changing the text, and the text
    | lives in this repository, so the same reviewed commit carries both.
    |
    | ONE VERSION PER TEXT, not one for all three. A single field used to date
    | /conditions, /confidentialite and the consent text at once. On 2026-12-04
    | only the privacy notice changed (it now discloses the `odac_lang`
    | preference cookie): bumping a shared field would have dated terms nobody
    | touched, and claimed a new consent text on mozaiklabs.fr, which is not
    | ours to version. Each date is the day that text took effect; change a
    | date with its own text, in the same reviewed commit.
    */
    'legal' => [
        'versions' => [
            'terms' => '2026-12-01',
            'privacy' => '2026-12-04',
        ],
        'validated' => true,
        // Where a person exercises their rights: the public contact address
        // of Mozaik Labs, the one its own privacy policy gives.
        'contact_url' => env('ODAC_LEGAL_CONTACT_URL') ?: 'contact@mozaiklabs.fr',
    ],

    /*
    | Sign-in with a Mozaik Labs account: OAuth 2.0 authorization code with
    | PKCE against mozaiklabs.fr, decision of 2026-11-25. This site is a PUBLIC
    | client (no secret to hold: PKCE proves it), registered on mozaiklabs.fr
    | under `client_id` with exactly one return address,
    | <APP_URL>/connexion/mozaiklabs/retour.
    |
    | What comes back is deliberately poor: GET /api/v1/odac/identity answers an
    | opaque identifier made for ODAC alone (not the account number, no name, no
    | address) and whether the person has accepted the current consent text.
    | The consent is collected AND kept on mozaiklabs.fr; this site only reads
    | the answer. The access token is used once and never stored.
    */
    'mozaik' => [
        'base_url' => rtrim((string) env('ODAC_MOZAIK_URL', 'https://mozaiklabs.fr'), '/'),
        'client_id' => env('ODAC_MOZAIK_CLIENT_ID', 'odac-site'),
    ],

    /*
    | Where proposals go: a PULL REQUEST on the BDD, opened by the ODAC robot
    | account, never by a person's account (decision of 2026-11-25: "the robot
    | always creates the PRs"). Each proposal is one new file under `path` on
    | its own branch; a curator turns it into a claim under database/.
    |
    | `github_token` is the robot's fine-grained token. Empty (the robot does
    | not exist yet): nothing is sent to GitHub, the proposal stays in the
    | site's queue (php artisan odac:proposals) and the curator gets the mail.
    |   - branches in the BDD itself: Contents read/write + Pull requests
    |     read/write on ODAC-Project/ODAC only;
    |   - or, with `github_head_repo` set to the robot's fork: Contents on the
    |     fork, Pull requests on the BDD. The robot then needs no write access
    |     to the BDD at all, hence no way to merge.
    */
    'proposals' => [
        'github_token' => env('ODAC_GITHUB_TOKEN', ''),
        'github_repo' => env('ODAC_GITHUB_REPO', 'ODAC-Project/ODAC'),
        'github_head_repo' => env('ODAC_GITHUB_HEAD_REPO', ''),
        'github_base' => env('ODAC_GITHUB_BASE', 'main'),
        'path' => 'proposals/site',

        // Proposals are deleted from this site this many months after they
        // were sent (OdacProposal::prunable, `model:prune` daily). Stated in
        // /confidentialite: change both together.
        'retention_months' => 12,

        /*
        | Notify the curator by mail, through Resend, as soon as a proposal is
        | stored. An empty key or an empty recipient switches the mail off and
        | the proposal simply stays in the queue: a missing secret must
        | degrade, never fail a contribution the person has already made.
        |
        | Sender and recipient come from the environment only: this repository
        | is public, no address is written in it. `notify_from` has to be on a
        | domain verified in the Resend account.
        */
        'resend_key' => env('ODAC_RESEND_KEY', ''),
        'notify_to' => env('ODAC_NOTIFY_TO', ''),
        'notify_from' => env('ODAC_NOTIFY_FROM', ''),
    ],
];
