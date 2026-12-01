// SPDX-License-Identifier: Apache-2.0
import LegalPage from './LegalPage';

/**
 * DRAFT terms of use of odac.tune.audio, written on 2026-12-01 for the lawyer
 * to correct. They restate the rules the repository already applies
 * (docs/CONTRIBUTING.md, LICENSE.md) for a person who contributes from the site.
 */
const TEXTS = {
    fr: {
        title: 'Conditions d’utilisation',
        draft: 'BROUILLON — À VALIDER par un juriste. Ce texte n’a encore aucune valeur et ne doit pas être cité. Les mentions entre crochets restent à compléter.',
        unspecified: '[à préciser]',
        version: 'Version du texte :',
        intro: 'Les règles de odac.tune.audio, pour qui lit la base et pour qui y contribue.',
        sections: [
            ['Le service',
                'odac.tune.audio présente la base ODAC, un registre ouvert des convertisseurs numérique-analogique et des lecteurs réseau, et permet d’y proposer des contributions. Il est édité par Mozaik Labs [mentions légales à préciser].'],
            ['Lire et réutiliser',
                'La lecture est libre et sans compte. Les faits de la base sont sous licence CC BY-SA 4.0 ; les citations de sources restent à leurs auteurs et ne sont reprises qu’à titre de preuve ; le code est sous licence Apache 2.0.'],
            ['Contribuer',
                'Proposer depuis ce site demande un compte Mozaik Labs et l’acceptation, sur mozaiklabs.fr, du texte de consentement en vigueur. On peut aussi contribuer sans compte, par une pull request directe sur GitHub, selon le guide de contribution du dépôt.',
                'Vous vous engagez à ne proposer que des faits sourcés, à ne citer que les mots qui portent le fait (300 caractères au plus par extrait), à ne pas recopier en masse une base ou un catalogue d’autrui, à ne pas inventer d’identifiant USB, à ne publier aucune donnée personnelle d’un tiers, et à ne pas choisir un pseudonyme qui vous fasse passer pour quelqu’un d’autre ou pour le projet.'],
            ['Licence de vos contributions',
                'En envoyant une proposition, vous acceptez que les faits qu’elle contient soient publiés sous CC BY-SA 4.0 et vous déclarez avoir le droit de les soumettre. Elle est publiée sous votre pseudonyme, ou « anonymous » si vous n’en choisissez pas.'],
            ['Publication et modération',
                'Chaque proposition devient une pull request publique du dépôt ODAC, ouverte par le compte robot d’ODAC. Elle n’entre dans la base qu’après la relecture d’un curateur et la validation automatique du dépôt ; elle peut être refusée.'],
            ['Responsabilité',
                'Les données sont fournies en l’état, sans garantie d’exactitude ni d’adéquation à un usage. [Limitation de responsabilité à préciser.]'],
            ['Modification, droit applicable',
                'Ces conditions sont datées et versionnées ; une nouvelle version s’applique aux contributions envoyées après sa publication. Droit applicable et juridiction : [à préciser]. Contact : {contact}.'],
        ],
    },
    en: {
        title: 'Terms of use',
        draft: 'DRAFT — TO BE VALIDATED by a lawyer. This text has no standing yet and must not be quoted. Items in brackets are still to be filled in.',
        unspecified: '[to be specified]',
        version: 'Text version:',
        intro: 'The rules of odac.tune.audio, for those who read the database and those who contribute to it.',
        sections: [
            ['The service',
                'odac.tune.audio presents the ODAC database, an open registry of digital-to-analogue converters and network players, and lets people propose contributions. It is published by Mozaik Labs [legal notice to be specified].'],
            ['Reading and reuse',
                'Reading is free and needs no account. The facts are licensed CC BY-SA 4.0; quoted source text stays with its authors and is reproduced as evidence only; the code is licensed Apache 2.0.'],
            ['Contributing',
                'Proposing from this site requires a Mozaik Labs account and accepting, on mozaiklabs.fr, the current consent text. You can also contribute without an account, with a pull request on GitHub, following the repository’s contribution guide.',
                'You undertake to propose sourced facts only, to quote only the words carrying the fact (300 characters at most per excerpt), not to copy someone else’s database or catalogue in bulk, not to invent a USB identity, to publish no personal data about anyone else, and not to choose a pseudonym that passes you off as someone else or as the project.'],
            ['Licence of your contributions',
                'By sending a proposal you agree that the facts it holds are published under CC BY-SA 4.0 and state that you have the right to submit them. It is published under your pseudonym, or “anonymous” if you choose none.'],
            ['Publication and moderation',
                'Each proposal becomes a public pull request on the ODAC repository, opened by the ODAC robot account. It enters the database only after a curator’s review and the repository’s automatic validation; it may be refused.'],
            ['Liability',
                'The data is provided as is, with no warranty of accuracy or fitness for a purpose. [Limitation of liability to be specified.]'],
            ['Changes, governing law',
                'These terms are dated and versioned; a new version applies to contributions sent after it is published. Governing law and jurisdiction: [to be specified]. Contact: {contact}.'],
        ],
    },
};

export default function Terms({ legal }) {
    return <LegalPage texts={TEXTS} legal={legal} />;
}
