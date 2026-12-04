<?php

// SPDX-License-Identifier: Apache-2.0

use App\Http\Middleware\AnonymousAccountState;
use App\Models\OdacProposal;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'odac.proposals_open' => true,
        'odac.legal.validated' => true,
        'odac.mozaik.client_id' => 'odac-site',
    ]);
});

/** Une proposition deja envoyee par cette personne, sous ce nom. */
function proposition(string $sub, ?string $pseudonyme): OdacProposal
{
    return OdacProposal::create([
        'kind' => 'new_device',
        'device_name' => 'Essai',
        'message' => 'Un message assez long pour passer la regle.',
        'author_id' => $sub,
        'author_pseudonym' => $pseudonyme,
        'licence_agreed_at' => now(),
    ]);
}

it('names the pseudonym again in a session that never sent anything', function () {
    // LE CAS SIGNALE LE 03/12 : on se connecte le lendemain, on n'a encore
    // rien envoye ce jour-la, et la pastille disait « anonymous » alors que
    // les contributions portaient un nom. Le pseudonyme n'etait mis en session
    // qu'a l'envoi d'une proposition, et mourait avec elle.
    proposition('odac_0123456789abcdef', 'bancs-et-mesures');

    $this->withSession(['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'at' => time()]])
        ->withoutMiddleware(AnonymousAccountState::class)
        ->getJson('/compte')
        ->assertSuccessful()
        ->assertJson(['signed_in' => true, 'pseudonym' => 'bancs-et-mesures']);
});

it('keeps the latest of several, not the first', function () {
    proposition('odac_0123456789abcdef', 'premier-nom');
    proposition('odac_0123456789abcdef', 'nom-actuel');

    $this->withSession(['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'at' => time()]])
        ->withoutMiddleware(AnonymousAccountState::class)
        ->getJson('/compte')
        ->assertJson(['pseudonym' => 'nom-actuel']);
});

it('ignores a later contribution sent anonymously', function () {
    // Publier une fois en anonyme n'efface pas le nom choisi avant : sinon un
    // envoi sans pseudonyme reinitialiserait la pastille.
    proposition('odac_0123456789abcdef', 'nom-choisi');
    proposition('odac_0123456789abcdef', null);

    $this->withSession(['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'at' => time()]])
        ->withoutMiddleware(AnonymousAccountState::class)
        ->getJson('/compte')
        ->assertJson(['pseudonym' => 'nom-choisi']);
});

it('never lends one contributor the pseudonym of another', function () {
    proposition('odac_aaaaaaaaaaaaaaaa', 'quelqu-un-dautre');

    $this->withSession(['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'at' => time()]])
        ->withoutMiddleware(AnonymousAccountState::class)
        ->getJson('/compte')
        ->assertJson(['pseudonym' => null]);
});

it('says nothing about a pseudonym to someone who is not signed in', function () {
    proposition('odac_0123456789abcdef', 'bancs-et-mesures');

    $this->getJson('/compte')->assertJson(['signed_in' => false, 'pseudonym' => null]);
});

it('fills the form with the pseudonym already chosen', function () {
    proposition('odac_0123456789abcdef', 'bancs-et-mesures');

    $this->withSession(['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'at' => time()]])
        ->get('/proposer')
        ->assertInertia(fn (Assert $page) => $page
            ->where('user.signed_in', true)
            ->where('user.pseudonym', 'bancs-et-mesures')
            ->etc());

    $this->withSession(['mozaik_user' => ['sub' => 'odac_0123456789abcdef', 'at' => time()]])
        ->get('/proposer/fiche')
        ->assertInertia(fn (Assert $page) => $page
            ->where('user.pseudonym', 'bancs-et-mesures')
            ->etc());

    // Et LES DEUX pages le posent vraiment dans le champ. La fiche demarrait a
    // la chaine vide, donc elle redemandait un nom deja choisi : une page le
    // reprenait, l'autre non.
    foreach (['Propose', 'ProposeSheet'] as $page) {
        expect(file_get_contents(resource_path("js/Pages/{$page}.jsx")))
            ->toContain('pseudonym: user?.pseudonym ?? ""');
    }
});

it('hands the page no pseudonym, and no identifier, to a stranger', function () {
    $this->get('/proposer')
        ->assertInertia(fn (Assert $page) => $page->where('user', null)->etc());
});

it('reads the contributor through an index', function () {
    // La pastille pose cette question une fois par session, sur une table qui
    // ne faisait que grossir sans jamais etre lue par auteur.
    //
    // `EXPLAIN QUERY PLAN` est de la grammaire SQLite : ce banc tombera le jour
    // ou les tests tourneront sur autre chose, et il faudra le reecrire plutot
    // que le supprimer - c'est lui qui dit que l'index sert vraiment.
    $plan = collect(DB::select('EXPLAIN QUERY PLAN SELECT author_pseudonym FROM odac_proposals WHERE author_id = ? AND author_pseudonym IS NOT NULL ORDER BY id DESC LIMIT 1', ['odac_0123456789abcdef']))
        ->pluck('detail')
        ->implode(' ');

    expect($plan)->toContain('USING INDEX')->and($plan)->not->toContain('SCAN odac_proposals');
});

// ── Le poste partage ─────────────────────────────────────────────────────

it('empties the whole session at sign-out, the pseudonym included', function () {
    // SIGNALE A LA RELECTURE DE LA #14. `logout()` n'oubliait que
    // `mozaik_user`, et `regenerate()` garde les donnees : `odac_pseudonym`
    // restait derriere. C'est aussi la promesse de /confidentialite, ou la
    // session « disparait a la deconnexion ».
    $this->withSession([
        'mozaik_user' => ['sub' => 'odac_aaaaaaaaaaaaaaaa', 'at' => time()],
        'odac_pseudonym' => 'le-nom-de-A',
    ])->withoutMiddleware(ValidateCsrfToken::class)
        ->post('/deconnexion')
        ->assertRedirect();

    expect(session('odac_pseudonym'))->toBeNull()
        ->and(session('mozaik_user'))->toBeNull();
});

it('lends a new sign-in no pseudonym left behind by the person before', function () {
    // A a un nom et a contribue ; B n'a jamais rien envoye. Sur un poste
    // partage, la pastille de B affichait le nom de A - tandis que le
    // formulaire, qui relit la base, montrait le bon : deux ecrans qui se
    // contredisaient.
    proposition('odac_aaaaaaaaaaaaaaaa', 'le-nom-de-A');
    Http::fake([
        'mozaiklabs.fr/oauth/token' => Http::response(['access_token' => 'jeton', 'token_type' => 'Bearer'], 200),
        'mozaiklabs.fr/api/v1/odac/identity' => Http::response(
            ['sub' => 'odac_bbbbbbbbbbbbbbbb', 'consent' => ['current' => true, 'version' => 'v-test']], 200),
    ]);

    // Le navigateur porte encore le nom de A, comme quand personne n'a ferme
    // sa session avant de laisser la place.
    $depart = $this->withSession(['odac_pseudonym' => 'le-nom-de-A'])
        ->get('/connexion/mozaiklabs?return='.urlencode('/proposer'));
    $depart->assertRedirect();
    parse_str((string) parse_url((string) $depart->headers->get('Location'), PHP_URL_QUERY), $q);

    // B se connecte pour de vrai, par le retour OAuth.
    $this->get('/connexion/mozaiklabs/retour?code=le-code&state='.$q['state'])
        ->assertRedirect('/proposer');
    expect(session('mozaik_user')['sub'])->toBe('odac_bbbbbbbbbbbbbbbb');

    // Et sa pastille ne doit rien emprunter a A.
    $this->withoutMiddleware(AnonymousAccountState::class)
        ->getJson('/compte')
        ->assertJson(['signed_in' => true, 'pseudonym' => null]);
});
