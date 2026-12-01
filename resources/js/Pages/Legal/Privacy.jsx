// SPDX-License-Identifier: Apache-2.0
import LegalPage from './LegalPage';

/**
 * Privacy notice of odac.tune.audio, version 2026-12-01, published when the
 * contribution opened (decision of Bertrand on 2026-12-01, on Rémi's advice,
 * without a lawyer's review). It describes what the code does, no more: if the
 * code changes what it collects or how long it keeps it, this text and
 * `config('odac.legal.version')` change in the same pull request.
 */
const TEXTS = {
    fr: {
        title: 'Confidentialité',
        version: 'Version du texte, en vigueur depuis le 1er décembre 2026 :',
        intro: 'Ce que odac.tune.audio sait de vous, pourquoi, combien de temps, et à qui il le transmet.',
        sections: [
            ['Qui est responsable',
                'Le site odac.tune.audio est édité par Mozaik Labs — Bertrand Clech, auto-entrepreneur, France, responsable des traitements décrits ici. Contact : {contact}.'],
            ['Lire la base',
                'Les pages de lecture ne déposent aucun cookie et ne mesurent pas l’audience. Les journaux techniques du serveur (adresse IP, date, page demandée) servent à la sécurité et au diagnostic ; ils sont effacés au plus tard 12 mois après leur création.'],
            ['Se connecter pour proposer',
                'Les seules pages qui posent un cookie sont celles de la contribution (/proposer et la connexion) : un cookie de session, strictement nécessaire, qui disparaît à la déconnexion ou après 2 heures d’inactivité.',
                'La connexion passe par votre compte Mozaik Labs. Ce site en reçoit un identifiant propre à ODAC, qui n’est ni votre numéro de compte, ni votre nom, ni votre adresse e-mail, et l’indication que vous avez accepté le texte de consentement en vigueur.',
                'Ce consentement est recueilli et conservé par mozaiklabs.fr ({mozaik}), dont la politique de confidentialité s’applique à votre compte.'],
            ['Ce que nous gardons d’une proposition',
                'Son contenu, la date, l’identifiant ODAC reçu de mozaiklabs.fr, le pseudonyme si vous en avez choisi un, et la version du consentement accepté. Ces données sont effacées automatiquement de ce site 12 mois après l’envoi de la proposition ; ce qui a été publié sur GitHub suit les règles ci-dessous.'],
            ['Ce qui est publié',
                'Votre proposition est transmise au curateur, qui la relit. Une fois acceptée, elle est publiée dans la base ouverte ODAC sur GitHub (dépôt public ODAC-Project/ODAC), sous votre pseudonyme, ou en anonyme (« anonymous ») si vous n’en avez pas choisi. L’identifiant reçu de mozaiklabs.fr n’est jamais publié.',
                'Une contribution publiée l’est sous licence CC BY-SA 4.0 et reste dans l’historique public du dépôt : retirer votre consentement ne la retire pas. Sur demande à {contact}, nous retirons votre pseudonyme d’une contribution dont vous êtes l’auteur, et nous supprimons une proposition qui n’a pas encore été publiée.'],
            ['Destinataires et transferts',
                'Hébergement : Contabo GmbH, Munich, Allemagne (serveur dans l’Union européenne). Publication : GitHub, Inc. (États-Unis), qui reçoit le contenu de la proposition et le pseudonyme. Courriel au curateur : Resend (États-Unis), qui achemine la proposition et le pseudonyme, jamais l’identifiant ODAC.',
                'Ces deux transferts hors de l’Union européenne sont encadrés par les garanties prévues dans les conditions de ces prestataires (cadre de protection des données UE–États-Unis ou clauses contractuelles types de la Commission européenne). La publication sur GitHub est l’objet même de la contribution : vous y consentez sur mozaiklabs.fr.'],
            ['Base légale',
                'Contribuer repose sur votre consentement, recueilli sur mozaiklabs.fr avant toute proposition : la conservation de la proposition, sa publication sur GitHub et le courriel au curateur en découlent. Le journal technique du serveur repose sur l’intérêt légitime d’assurer la sécurité et le bon fonctionnement du site.'],
            ['Retirer votre consentement',
                'Vous pouvez retirer votre consentement à tout moment, connecté à votre compte, sur la page {mozaik}/odac/consentement (bouton « Retirer mon consentement »), ou en écrivant à {contact}. Le retrait vaut pour l’avenir : au plus tard une heure après, ce site ne reçoit plus de proposition de votre part tant que vous n’avez pas accepté de nouveau ; ce qui est déjà publié sous licence libre le reste.'],
            ['Vos droits',
                'Vous pouvez demander l’accès à vos données, leur rectification, leur effacement, la limitation du traitement ou vous y opposer, en écrivant à {contact}. Nous répondons sous 30 jours. Vous pouvez aussi introduire une réclamation auprès de la CNIL (cnil.fr).'],
        ],
    },
    en: {
        title: 'Privacy',
        version: 'Text version, in force since 1 December 2026:',
        intro: 'What odac.tune.audio knows about you, why, for how long, and whom it passes it to.',
        sections: [
            ['Who is responsible',
                'odac.tune.audio is published by Mozaik Labs — Bertrand Clech, sole proprietor, France, the controller of the processing described here. Contact: {contact}.'],
            ['Reading the database',
                'Reading pages set no cookie and measure no audience. The server’s technical logs (IP address, date, page requested) serve security and diagnosis; they are deleted at the latest 12 months after they were created.'],
            ['Signing in to propose',
                'Only the contribution pages (/proposer and the sign-in) set a cookie: a strictly necessary session cookie, gone at sign-out or after 2 hours of inactivity.',
                'Sign-in uses your Mozaik Labs account. This site receives an identifier made for ODAC alone — not your account number, name or e-mail address — and whether you accepted the current consent text.',
                'That consent is collected and kept by mozaiklabs.fr ({mozaik}), whose privacy policy covers your account.'],
            ['What we keep of a proposal',
                'Its content, the date, the ODAC identifier received from mozaiklabs.fr, your pseudonym if you chose one, and the version of the consent accepted. This data is deleted automatically from this site 12 months after the proposal was sent; what was published on GitHub follows the rules below.'],
            ['What is published',
                'Your proposal is passed to the curator, who reviews it. Once accepted, it is published in the open ODAC database on GitHub (public repository ODAC-Project/ODAC), under your pseudonym, or anonymously (“anonymous”) if you chose none. The identifier received from mozaiklabs.fr is never published.',
                'A published contribution is licensed CC BY-SA 4.0 and stays in the repository’s public history: withdrawing your consent does not remove it. On request to {contact}, we remove your pseudonym from a contribution you wrote, and we delete a proposal not yet published.'],
            ['Recipients and transfers',
                'Hosting: Contabo GmbH, Munich, Germany (server in the European Union). Publication: GitHub, Inc. (United States), which receives the content of the proposal and the pseudonym. Mail to the curator: Resend (United States), which delivers the proposal and the pseudonym, never the ODAC identifier.',
                'These two transfers outside the European Union are covered by the safeguards set out in these providers’ terms (EU–US Data Privacy Framework or the European Commission’s standard contractual clauses). Publication on GitHub is the very purpose of a contribution: you consent to it on mozaiklabs.fr.'],
            ['Legal basis',
                'Contributing relies on your consent, collected on mozaiklabs.fr before any proposal: keeping the proposal, publishing it on GitHub and the mail to the curator follow from it. The server’s technical log relies on the legitimate interest of keeping the site secure and working.'],
            ['Withdrawing your consent',
                'You may withdraw your consent at any time, signed in to your account, at {mozaik}/odac/consentement (button “Withdraw my consent”), or by writing to {contact}. Withdrawal applies to the future: within an hour at most, this site accepts no proposal from you until you agree again; what is already published under the free licence stays published.'],
            ['Your rights',
                'You may ask for access, rectification, erasure, restriction or object, by writing to {contact}. We answer within 30 days. You may also lodge a complaint with the CNIL (cnil.fr).'],
        ],
    },
};

export default function Privacy({ legal }) {
    return <LegalPage texts={TEXTS} legal={legal} />;
}
