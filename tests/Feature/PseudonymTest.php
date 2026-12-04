<?php

// SPDX-License-Identifier: Apache-2.0

use App\Http\Middleware\AnonymousAccountState;
use App\Models\OdacProposal;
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

    // Et la page le pose vraiment dans le champ.
    expect(file_get_contents(resource_path('js/Pages/Propose.jsx')))
        ->toContain('pseudonym: user?.pseudonym ?? ""');
});

it('hands the page no pseudonym, and no identifier, to a stranger', function () {
    $this->get('/proposer')
        ->assertInertia(fn (Assert $page) => $page->where('user', null)->etc());
});

it('reads the contributor through an index', function () {
    // La pastille pose cette question une fois par session, sur une table qui
    // ne faisait que grossir sans jamais etre lue par auteur.
    $plan = collect(DB::select('EXPLAIN QUERY PLAN SELECT author_pseudonym FROM odac_proposals WHERE author_id = ? AND author_pseudonym IS NOT NULL ORDER BY id DESC LIMIT 1', ['odac_0123456789abcdef']))
        ->pluck('detail')
        ->implode(' ');

    expect($plan)->toContain('USING INDEX')->and($plan)->not->toContain('SCAN odac_proposals');
});
