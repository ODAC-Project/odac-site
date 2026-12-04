// SPDX-License-Identifier: Apache-2.0
import { usePage } from '@inertiajs/react';
import en from './en.json';
import fr from './fr.json';

export const DICTIONARIES = { fr, en };
export const COOKIE = 'odac_lang';

const INTL = { fr: 'fr-FR', en: 'en-GB' };

function lookup(dictionary, key) {
    return key.split('.').reduce((node, part) => (node && typeof node === 'object' ? node[part] : undefined), dictionary);
}

function interpolate(text, vars) {
    return text.replace(/\{(\w+)\}/g, (match, name) => (vars[name] !== undefined ? String(vars[name]) : match));
}

/**
 * A translator for one language. No silent fallback to another language: a
 * missing key shows the key itself (and a test keeps FR and EN in step).
 */
export function translator(locale) {
    const dictionary = DICTIONARIES[locale] ?? DICTIONARIES.en;
    const intl = INTL[locale] ?? INTL.en;
    const plural = new Intl.PluralRules(intl);

    const has = (key) => typeof lookup(dictionary, key) === 'string';

    const t = (key, vars = {}) => {
        let value = lookup(dictionary, key);
        if (value && typeof value === 'object' && 'other' in value) {
            const n = Number(vars.n ?? 0);
            value = value[plural.select(n)] ?? value.other;
            vars = { ...vars, n: n.toLocaleString(intl) };
        }
        return typeof value === 'string' ? interpolate(value, vars) : key;
    };

    const number = (n, options) => Number(n).toLocaleString(intl, options);

    const date = (iso) => {
        if (!iso || !/^\d{4}-\d{2}-\d{2}/.test(iso)) return iso;
        const [y, m, d] = iso.slice(0, 10).split('-').map(Number);
        return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString(intl, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
    };

    // A field code from the artifact is data: its label is translated, the
    // code itself never is.
    const field = (code) => {
        const parts = code.split('.');
        if (parts[0] === 'inputs' && parts.length === 3) {
            const iface = has(`interfaces.${parts[1]}`) ? t(`interfaces.${parts[1]}`) : parts[1];
            const inner = has(`fields.${parts[2]}`) ? t(`fields.${parts[2]}`) : parts[2];
            return `${iface} · ${inner}`;
        }
        // `usb.vid` -> `fields.usb_vid` (a dot would read as nesting).
        const key = `fields.${code.replace(/\./g, '_')}`;
        return has(key) ? t(key) : null;
    };

    return { t, has, number, date, field, locale };
}

export function useT() {
    const { locale } = usePage().props;
    return translator(locale);
}

/**
 * UN LIEN PORTE SA LANGUE, LE CLIC SUIVANT LA PERDAIT. Le serveur lit `?lang`
 * avant le cookie, donc un lien partage s'ouvre bien en anglais - mais il
 * n'ecrit rien, et les liens de la barre de navigation ne portent aucun
 * parametre : la page suivante retombait sur Accept-Language.
 *
 * Mesure du 03/12/2026, avec Accept-Language francais :
 *   /contribute?lang=en -> en, et AUCUN Set-Cookie
 *   puis /proposer      -> fr
 *
 * On ecrit donc la preference ici, depuis l'adresse deja affichee, ce qui
 * laisse le serveur sans cookie a poser et fait durer le choix.
 */
export function rememberLocaleFromUrl() {
    const asked = new URLSearchParams(window.location.search).get('lang');
    // `Object.hasOwn`, PAS `in` : `in` remonte au prototype, donc `toString`
    // et `constructor` passaient pour des langues. Le serveur filtre de toute
    // facon par `Locale::resolve`, mais autant ne pas ecrire un cookie absurde.
    if (!asked || !Object.hasOwn(DICTIONARIES, asked)) return;
    if (document.cookie.includes(`${COOKIE}=${asked}`)) return;
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${COOKIE}=${asked}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;
}

/** Switches language: remembered in the preference cookie, then reload. */
export function switchLocale(locale) {
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${COOKIE}=${locale}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;
    const url = new URL(window.location.href);
    // `set`, NOT `delete`, AND THAT IS THE WHOLE FIX. Setting the cookie and
    // then navigating to the SAME address asks the browser for a page it
    // already holds: public pages are served `max-age=300, public`, so for
    // five minutes it answers from its own cache without ever asking the
    // server, and the language does not change. Measured on 2026-12-01:
    // /contribute and /pourquoi are cached that way and the switch did
    // nothing there, while /proposer - `no-store, private` - worked. The
    // button looked broken on most of the site and fine on one page.
    //
    // A different address cannot be answered from the entry for the other
    // language. The server reads `?lang` before the cookie, so the page that
    // comes back is the right one, and the cookie set just above carries the
    // choice to every later visit that has no parameter.
    url.searchParams.set('lang', locale);
    window.location.assign(url.toString());
}
