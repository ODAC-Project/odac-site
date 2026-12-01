// SPDX-License-Identifier: Apache-2.0
import LegalPage from './LegalPage';

/**
 * DRAFT privacy notice of odac.tune.audio, written on 2026-12-01 for the
 * lawyer to correct. It describes what the code does, no more: if the code
 * changes what it collects, this text changes in the same pull request.
 */
const TEXTS = {
    fr: {
        title: 'Confidentialité',
        draft: 'BROUILLON — À VALIDER par un juriste. Ce texte n’a encore aucune valeur et ne doit pas être cité. Les mentions entre crochets restent à compléter.',
        unspecified: '[à préciser]',
        version: 'Version du texte :',
        intro: 'Ce que odac.tune.audio sait de vous, pourquoi, combien de temps, et à qui il le transmet.',
        sections: [
            ['Qui est responsable',
                'Le site odac.tune.audio est édité par Mozaik Labs [raison sociale, adresse et numéro d’immatriculation à préciser], qui est responsable des traitements décrits ici.'],
            ['Lire la base',
                'Les pages de lecture ne déposent aucun cookie et ne mesurent pas l’audience. Comme tout serveur web, le nôtre tient un journal technique de chaque requête (adresse IP, date, page demandée, navigateur), pour la sécurité et le bon fonctionnement du site. Durée de conservation : [à préciser].'],
            ['Se connecter pour proposer',
                'Les seules pages qui posent un cookie sont celles de la contribution (/proposer et la connexion) : un cookie de session, strictement nécessaire, qui disparaît à la déconnexion ou à son expiration [durée à préciser].',
                'La connexion passe par votre compte Mozaik Labs. Ce site en reçoit un identifiant propre à ODAC, qui n’est ni votre numéro de compte, ni votre nom, ni votre adresse e-mail, et l’indication que vous avez accepté le texte de consentement en vigueur.',
                'Ce consentement est recueilli et conservé par mozaiklabs.fr ({mozaik}), dont la politique de confidentialité s’applique à votre compte.'],
            ['Ce que nous gardons d’une proposition',
                'Son contenu, la date, l’identifiant ODAC reçu de mozaiklabs.fr, le pseudonyme si vous en avez choisi un, et la version du consentement accepté. Durée de conservation : [à préciser].'],
            ['Ce qui est publié',
                'Le contenu de votre proposition et votre pseudonyme, ou « anonymous » si vous n’en avez pas choisi, dans une pull request publique du dépôt ODAC-Project/ODAC sur GitHub, ouverte par le compte robot d’ODAC. L’identifiant reçu de mozaiklabs.fr n’est jamais publié.',
                'Une contribution intégrée à la base est publiée sous licence CC BY-SA 4.0 et reste dans l’historique public du dépôt [portée du retrait à préciser].'],
            ['Destinataires',
                'L’hébergeur du site [à préciser] ; GitHub, Inc. (États-Unis), pour la publication ; Resend (États-Unis), qui achemine au curateur un courriel contenant la proposition et le pseudonyme, jamais l’identifiant. Garanties encadrant ces transferts hors de l’Union européenne : [à préciser].'],
            ['Base légale',
                '[À déterminer par le juriste, traitement par traitement : consentement, exécution des conditions d’utilisation ou intérêt légitime.]'],
            ['Vos droits',
                'Vous pouvez demander l’accès à vos données, leur rectification, leur effacement, la limitation du traitement ou vous y opposer, et retirer votre consentement sur mozaiklabs.fr. Contact : {contact}. Vous pouvez aussi saisir la CNIL.'],
        ],
    },
    en: {
        title: 'Privacy',
        draft: 'DRAFT — TO BE VALIDATED by a lawyer. This text has no standing yet and must not be quoted. Items in brackets are still to be filled in.',
        unspecified: '[to be specified]',
        version: 'Text version:',
        intro: 'What odac.tune.audio knows about you, why, for how long, and whom it passes it to.',
        sections: [
            ['Who is responsible',
                'odac.tune.audio is published by Mozaik Labs [company name, address and registration number to be specified], the controller of the processing described here.'],
            ['Reading the database',
                'Reading pages set no cookie and measure no audience. Like any web server, ours keeps a technical log of each request (IP address, date, page, browser) for security and operation. Retention: [to be specified].'],
            ['Signing in to propose',
                'Only the contribution pages (/proposer and the sign-in) set a cookie: a strictly necessary session cookie, gone at sign-out or expiry [duration to be specified].',
                'Sign-in uses your Mozaik Labs account. This site receives an identifier made for ODAC alone — not your account number, name or e-mail address — and whether you accepted the current consent text.',
                'That consent is collected and kept by mozaiklabs.fr ({mozaik}), whose privacy policy covers your account.'],
            ['What we keep of a proposal',
                'Its content, the date, the ODAC identifier received from mozaiklabs.fr, your pseudonym if you chose one, and the version of the consent accepted. Retention: [to be specified].'],
            ['What is published',
                'The content of your proposal and your pseudonym, or “anonymous” if you chose none, in a public pull request on ODAC-Project/ODAC on GitHub, opened by the ODAC robot account. The identifier received from mozaiklabs.fr is never published.',
                'A contribution merged into the database is published under CC BY-SA 4.0 and stays in the repository’s public history [scope of withdrawal to be specified].'],
            ['Recipients',
                'The site’s host [to be specified]; GitHub, Inc. (United States), for publication; Resend (United States), which delivers to the curator a mail holding the proposal and the pseudonym, never the identifier. Safeguards for these transfers outside the European Union: [to be specified].'],
            ['Legal basis',
                '[For the lawyer to settle, processing by processing: consent, performance of the terms of use, or legitimate interest.]'],
            ['Your rights',
                'You may ask for access, rectification, erasure, restriction or object, and withdraw your consent on mozaiklabs.fr. Contact: {contact}. You may also complain to the CNIL.'],
        ],
    },
};

export default function Privacy({ legal }) {
    return <LegalPage texts={TEXTS} legal={legal} />;
}
