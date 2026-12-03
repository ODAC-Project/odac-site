<?php

// SPDX-License-Identifier: Apache-2.0

// LE DEFAUT QUE CES BANCS GARDENT.
//
// La page /contribute a annonce, en ligne et dans les deux langues, « Soon: a
// form ... It is not open yet: until then, GitHub is the only way in », alors
// que /proposer et /proposer/fiche repondaient 200 en production, que
// odac.proposals_open valait true, et que le robot avait ouvert une pull
// request six secondes apres un envoi. Le formulaire etait bien atteignable
// depuis la barre de navigation : c'est le TEXTE de cette page qui disait le
// contraire, et c'est cette page que l'on cite quand on presente le projet.
//
// Un texte fige au present ne vieillit pas tout seul. D'ou deux bancs qui ne
// regardent pas la meme chose : l'un les mots, l'autre le drapeau dont ils
// dependent.

function odac_textes(string $locale): array
{
    return json_decode(
        (string) file_get_contents(base_path("resources/js/i18n/{$locale}.json")),
        true, 64, JSON_THROW_ON_ERROR
    );
}

it('ne dit plus nulle part que le formulaire est a venir', function (string $locale) {
    $contribute = odac_textes($locale)['contribute'];

    // Les mots exacts qui etaient faux en ligne le 3 decembre 2026.
    $morts = [
        'not open yet', 'only way in', 'Soon: a form',
        'pas encore ouvert', 'reste la seule', 'Bientot', 'Bientôt',
    ];
    // UN SEUL MOT PAR APPEL, ET AUCUN MESSAGE. `not->toContain($a, $b)` nie la
    // CONJONCTION : il passe des que l'un des deux manque. Ecrit avec un
    // message en second argument - que Pest lit comme un second mot a
    // chercher - ce banc etait vert sur un dictionnaire qui disait encore
    // « It is not open yet ». Mesure avant d'y toucher : 2 cas verts sur un
    // texte faux.
    foreach ($contribute as $cle => $valeur) {
        foreach ($morts as $mort) {
            expect(str_contains((string) $valeur, $mort))
                ->toBeFalse("contribute.{$cle} ({$locale}) contient encore « {$mort} »");
        }
    }
})->with(['fr', 'en']);

it('decrit le formulaire et invite a l ouvrir, dans les deux langues', function (string $locale) {
    $contribute = odac_textes($locale)['contribute'];

    foreach (['form', 'form_text', 'form_cta', 'form_closed'] as $cle) {
        expect($contribute)->toHaveKey($cle)
            ->and(trim((string) $contribute[$cle]))->not->toBe('');
    }
    // Le texte doit nommer la voie sans Git : c'est sa seule raison d'etre.
    expect(strtolower($contribute['form_text']))->toContain('git');
})->with(['fr', 'en']);

it('relie le formulaire depuis la page, et seulement tant qu il est ouvert', function () {
    $src = (string) file_get_contents(resource_path('js/Pages/Contribute.jsx'));

    expect($src)->toContain('/proposer')
        // LE POINT DU BANC : le lien est sous le drapeau. Le jour ou la
        // contribution ferme, /proposer rend 404 et la page doit redire que
        // GitHub est la seule voie, sans qu'on y retouche.
        ->and($src)->toContain('app.proposals_open')
        ->and($src)->toContain('contribute.form_closed')
        // Et l'ancienne carte a bien disparu, pas seulement son texte.
        ->and($src)->not->toContain('contribute.soon');
});

it('sert la page et le formulaire tant que la contribution est ouverte', function () {
    config(['odac.proposals_open' => true, 'odac.legal.validated' => true]);

    $this->get('/contribute')->assertSuccessful();
    $this->get('/proposer')->assertSuccessful();
});

it('ferme le formulaire quand la contribution est fermee', function () {
    config(['odac.proposals_open' => false]);

    $this->get('/contribute')->assertSuccessful();
    $this->get('/proposer')->assertNotFound();
});
