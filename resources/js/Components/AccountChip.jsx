// SPDX-License-Identifier: Apache-2.0
import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { switchLocale, useT } from '../i18n';
import Icon from './Icon';

/**
 * The account, where people look for it: top right, on every page.
 *
 * WHAT IT REPLACES. Signing out was a link at the BOTTOM of the proposal page,
 * and nowhere else — so it existed only on the one page you had already
 * finished with, and only the two contribution pages even knew whether anyone
 * was signed in. The language switch sat at the bottom of the left column,
 * under the navigation, where nobody found it.
 *
 * Both now travel together at the top right, which is the arrangement every
 * site people already use puts them in.
 *
 * IT CARRIES NO IDENTITY. The pseudonym shown is the one last published under,
 * remembered in the session; the opaque identifier never reaches a page. With
 * no pseudonym chosen, the chip says `anonymous`, because that is the name the
 * contribution carries.
 */
export default function AccountChip({ compact = false }) {
    const { app, locale, locales } = usePage().props;
    const { t } = useT();
    const [open, setOpen] = useState(false);
    const [account, setAccount] = useState(null);
    const box = useRef(null);

    // ASKED FOR, NOT RENDERED IN THE PAGE. The reading pages have no session —
    // that is what keeps them in a shared cache — so the HTML cannot know who
    // is reading it. Putting the chip in that HTML would make every page
    // personal and hand one visitor's state to the next. It is fetched after
    // the page instead, and the cached HTML stays the same for everyone.
    useEffect(() => {
        // ON NE DEMANDE RIEN SANS SESSION, et c'est le point principal. Sans
        // cela, chaque lecteur anonyme d'un registre public declenchait une
        // requete qui lui posait un cookie de session - alors que
        // /confidentialite promet que les pages de lecture n'en deposent
        // aucun. Une page peut rester en cache partage et rompre cette
        // promesse quand meme.
        //
        // Le temoin est XSRF-TOKEN et PAS le cookie de session, qui est
        // HttpOnly et donc invisible d'ici. XSRF-TOKEN n'existe qu'avec une
        // session, et une session ne s'ouvre qu'en se connectant.
        //
        // Le temoin est XSRF-TOKEN et PAS le cookie de session, qui est
        // HttpOnly et donc invisible d'ici - l'y chercher aurait empeche
        // quelqu'un de connecte de se deconnecter le jour ou la contribution
        // ferme. XSRF-TOKEN n'existe qu'avec une session, et se lit.
        if (!document.cookie.includes('XSRF-TOKEN')) {
            setAccount({ signed_in: false, pseudonym: null });

            return undefined;
        }
        let vivant = true;
        fetch('/compte', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : null))
            .then((e) => vivant && e && setAccount(e))
            .catch(() => {
                // Pas d'etat : la pastille ne s'affiche pas. Mieux qu'une
                // pastille qui ment sur l'etat de la connexion.
            });
        return () => {
            vivant = false;
        };
    }, []);

    useEffect(() => {
        if (!open) return undefined;
        const outside = (e) => box.current && !box.current.contains(e.target) && setOpen(false);
        const escape = (e) => e.key === 'Escape' && setOpen(false);
        document.addEventListener('mousedown', outside);
        document.addEventListener('keydown', escape);
        return () => {
            document.removeEventListener('mousedown', outside);
            document.removeEventListener('keydown', escape);
        };
    }, [open]);

    // Nothing to sign in FOR while the contribution is closed. Someone already
    // signed in still gets their way out.
    // Rien tant qu'on ne sait pas : une pastille qui passe de « se connecter »
    // a un pseudonyme sous les yeux est pire que rien pendant un instant.
    if (!account) return null;
    if (!app.proposals_open && !account.signed_in) return null;

    const returnTo =
        typeof window !== 'undefined' ? window.location.pathname + window.location.search : '/';

    return (
        <div className="flex items-center gap-2">
            <div className="flex rounded-md bg-ink-800 p-0.5" role="group" aria-label={t('nav.language')}>
                {locales.map((code) => (
                    <button
                        key={code}
                        type="button"
                        lang={code}
                        aria-pressed={code === locale}
                        onClick={() => code !== locale && switchLocale(code)}
                        className={`rounded px-2 py-0.5 text-xs font-semibold uppercase ${
                            code === locale ? 'bg-accent-400 text-ink-950' : 'text-ink-300 hover:text-ink-100'
                        }`}
                    >
                        {code}
                    </button>
                ))}
            </div>

            {account?.signed_in ? (
                <div className="relative" ref={box}>
                    <button
                        type="button"
                        onClick={() => setOpen((o) => !o)}
                        aria-expanded={open}
                        aria-haspopup="menu"
                        aria-label={t('account.menu')}
                        className="flex max-w-[12rem] items-center gap-2 rounded-lg px-2 py-1.5 text-sm text-ink-200 hover:bg-ink-800 hover:text-ink-100"
                    >
                        <Icon name="account" className="h-[18px] w-[18px] shrink-0" />
                        {!compact && (
                            <span className="truncate">{account.pseudonym || t('account.anonymous')}</span>
                        )}
                    </button>
                    {open && (
                        <div
                            role="menu"
                            className="absolute right-0 z-50 mt-1 w-56 rounded-lg border border-ink-700 bg-ink-850 p-1 shadow-xl"
                        >
                            <p className="px-3 py-2 text-xs text-ink-400">
                                {t('account.signed_in_as')}{' '}
                                <span className="block truncate font-semibold text-ink-200">
                                    {account.pseudonym || t('account.anonymous')}
                                </span>
                            </p>
                            <button
                                type="button"
                                role="menuitem"
                                onClick={() => {
                                    setOpen(false);
                                    // D'ou l'on vient : /proposer rend 404
                                    // des que la contribution est fermee.
                                    router.post(
                                        '/deconnexion',
                                        { return: window.location.pathname + window.location.search },
                                        { headers: { 'X-CSRF-TOKEN': account.token } },
                                    );
                                }}
                                className="flex w-full items-center gap-2 rounded px-3 py-2 text-left text-sm text-ink-200 hover:bg-ink-800 hover:text-ink-100"
                            >
                                <Icon name="signout" className="h-[18px] w-[18px] shrink-0" />
                                {t('account.signout')}
                            </button>
                        </div>
                    )}
                </div>
            ) : (
                /* UNE BALISE a, PAS UN Link D'INERTIA, ET C'EST TOUTE LA CORRECTION.
                   `/connexion` repond une redirection 302 vers mozaiklabs.fr.
                   Un Link d'Inertia part en XHR et attend une reponse Inertia :
                   il ne peut pas suivre une redirection vers un autre domaine,
                   donc le clic ne faisait rien. Le bouton de /proposer, lui,
                   est une balise a depuis le debut - d'ou un site ou la connexion
                   marchait sur une page et nulle part ailleurs. */
                <a
                    href={`/connexion?return=${encodeURIComponent(returnTo)}`}
                    className="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm text-ink-200 hover:bg-ink-800 hover:text-ink-100"
                >
                    <Icon name="account" className="h-[18px] w-[18px] shrink-0" />
                    {!compact && t('account.signin')}
                </a>
            )}
        </div>
    );
}
