// SPDX-License-Identifier: Apache-2.0
import LegalPage from './LegalPage';

/**
 * Terms of use of odac.tune.audio, version 2026-12-01, published when the
 * contribution opened (decision of Bertrand on 2026-12-01, on Rémi's advice,
 * without a lawyer's review). They restate the rules the repository already
 * applies (docs/CONTRIBUTING.md, LICENSE.md) for a person who contributes from
 * the site.
 */
const TEXTS = {
    fr: {
        title: 'Conditions d’utilisation',
        version: 'Version du texte, en vigueur depuis le 1er décembre 2026 :',
        intro: 'Les règles de odac.tune.audio, pour qui lit la base et pour qui y contribue.',
        sections: [
            ['Le service',
                'odac.tune.audio présente la base ODAC, un registre ouvert des convertisseurs numérique-analogique et des lecteurs réseau, et permet d’y proposer des contributions. Il est édité par Mozaik Labs — Bertrand Clech, auto-entrepreneur, France, et hébergé par Contabo GmbH, Munich, Allemagne. Contact : {contact}.'],
            ['Lire et réutiliser',
                'La lecture est libre et sans compte. Les faits de la base sont sous licence CC BY-SA 4.0 ; les citations de sources restent à leurs auteurs et ne sont reprises qu’à titre de preuve ; le code est sous licence Apache 2.0.'],
            ['Contribuer',
                'Proposer depuis ce site demande un compte Mozaik Labs et l’acceptation, sur mozaiklabs.fr, du texte de consentement en vigueur. On peut aussi contribuer sans compte, par une pull request directe sur GitHub, selon le guide de contribution du dépôt.',
                'Vous vous engagez à ne proposer que des faits sourcés, à ne citer que les mots qui portent le fait (300 caractères au plus par extrait), à ne pas recopier en masse une base ou un catalogue d’autrui, à ne pas inventer d’identifiant USB, à ne publier aucune donnée personnelle d’un tiers, et à ne pas choisir un pseudonyme qui vous fasse passer pour quelqu’un d’autre ou pour le projet.'],
            ['Licence de vos contributions',
                'En envoyant une proposition, vous acceptez que les faits qu’elle contient soient publiés sous CC BY-SA 4.0 et vous déclarez avoir le droit de les soumettre. Elle est publiée sous votre pseudonyme, ou « anonymous » si vous n’en choisissez pas. Vous pouvez retirer votre consentement à tout moment sur {mozaik}/odac/consentement ; ce qui est déjà publié sous licence libre le reste.'],
            ['Publication et modération',
                'Chaque proposition est transmise au curateur, qui la relit. Une fois acceptée, et après la validation automatique du dépôt, elle est publiée dans la base ouverte ODAC sur GitHub, sous votre pseudonyme ou en anonyme. Elle peut être refusée sans justification. Une proposition contraire à ces conditions peut être supprimée.'],
            ['Responsabilité',
                'Les données sont fournies en l’état, sans garantie d’exactitude, d’exhaustivité ni d’adéquation à un usage. Vérifiez auprès du fabricant avant toute décision qui en dépend. Le service peut être interrompu ou modifié à tout moment.'],
            ['Modification, droit applicable',
                'Ces conditions sont datées et versionnées ; une nouvelle version s’applique aux contributions envoyées après sa publication. Elles sont régies par le droit français. Contact : {contact}.'],
        ],
    },
    en: {
        title: 'Terms of use',
        version: 'Text version, in force since 1 December 2026:',
        intro: 'The rules of odac.tune.audio, for those who read the database and those who contribute to it.',
        sections: [
            ['The service',
                'odac.tune.audio presents the ODAC database, an open registry of digital-to-analogue converters and network players, and lets people propose contributions. It is published by Mozaik Labs — Bertrand Clech, sole proprietor, France, and hosted by Contabo GmbH, Munich, Germany. Contact: {contact}.'],
            ['Reading and reuse',
                'Reading is free and needs no account. The facts are licensed CC BY-SA 4.0; quoted source text stays with its authors and is reproduced as evidence only; the code is licensed Apache 2.0.'],
            ['Contributing',
                'Proposing from this site requires a Mozaik Labs account and accepting, on mozaiklabs.fr, the current consent text. You can also contribute without an account, with a pull request on GitHub, following the repository’s contribution guide.',
                'You undertake to propose sourced facts only, to quote only the words carrying the fact (300 characters at most per excerpt), not to copy someone else’s database or catalogue in bulk, not to invent a USB identity, to publish no personal data about anyone else, and not to choose a pseudonym that passes you off as someone else or as the project.'],
            ['Licence of your contributions',
                'By sending a proposal you agree that the facts it holds are published under CC BY-SA 4.0 and state that you have the right to submit them. It is published under your pseudonym, or “anonymous” if you choose none. You may withdraw your consent at any time at {mozaik}/odac/consentement; what is already published under the free licence stays published.'],
            ['Publication and moderation',
                'Each proposal is passed to the curator, who reviews it. Once accepted, and after the repository’s automatic validation, it is published in the open ODAC database on GitHub, under your pseudonym or anonymously. It may be refused without justification. A proposal that breaches these terms may be deleted.'],
            ['Liability',
                'The data is provided as is, with no warranty of accuracy, completeness or fitness for a purpose. Check with the manufacturer before any decision that depends on it. The service may be interrupted or changed at any time.'],
            ['Changes, governing law',
                'These terms are dated and versioned; a new version applies to contributions sent after it is published. They are governed by French law. Contact: {contact}.'],
        ],
    },
};

export default function Terms({ legal }) {
    return <LegalPage texts={TEXTS} legal={legal} />;
}
