// SPDX-License-Identifier: Apache-2.0
import { Link, useForm, usePage } from "@inertiajs/react";
import { useEffect, useRef } from "react";
import Icon from "../Components/Icon";
import Layout from "../Components/Layout";
import { Card, CardTitle, PageHeader } from "../Components/ui";
import { useT } from "../i18n";

const KINDS = ["new_device", "change", "comment"];

export default function Propose({
    kind: initialKind,
    device,
    field,
    user,
    signin_failed: signinFailed,
    consent_missing: consentMissing,
    sent,
}) {
    const { app } = usePage().props;
    const { t, field: fieldLabel } = useT();
    const form = useForm({
        kind: initialKind,
        odac_id: device?.odac_id ?? "",
        field: field ?? "",
        device_name: "",
        message: "",
        source_url: "",
        // Empty = published as `anonymous` (decision of 2026-11-25).
        // Deja choisi : on le remet, pour ne pas le retaper ni le varier.
        pseudonym: user?.pseudonym ?? "",
        licence: false,
    });
    const d = form.data;
    const needsDevice = d.kind !== "new_device" && !device;
    const returnTo =
        typeof window !== "undefined"
            ? window.location.pathname + window.location.search
            : "/proposer";
    // Without an account: a pull request of one's own, as anyone can open
    // one (docs/CONTRIBUTING.md). Never an issue: proposals arrive as PRs.
    const contributing = `${app.github_url}/blob/main/docs/CONTRIBUTING.md`;

    // LE MESSAGE DE CONFIRMATION EXISTAIT, PERSONNE NE LE VOYAIT. Il est rendu
    // tout en haut, sous le titre ; le bouton d'envoi est deux cents lignes
    // plus bas. Avec `preserveScroll`, qui est la pour ne pas perdre sa place
    // quand une erreur revient, on reste exactement sur le bouton : le message
    // s'affiche hors de l'ecran pendant que le formulaire se vide sous les
    // yeux. Ce qu'on voit alors, c'est « rien ne s'est passe et j'ai perdu ce
    // que j'avais ecrit ».
    //
    // Sur `sent` plutot que dans `onSuccess` : le message n'existe dans le DOM
    // qu'une fois les nouvelles proprietes rendues, et `onSuccess` part avant.
    // CE QUI A ETE TAPE SURVIT A LA CONNEXION. Se connecter quitte le site
    // pour l'autorisation : la page est detruite, et avec elle tout ce que la
    // personne avait ecrit. Elle revient devant un formulaire vide, apres avoir
    // fait exactement ce qu'on lui demandait de faire. Rien dans Inertia ne
    // peut sauver cela, parce que ce n'est pas une navigation d'Inertia.
    //
    // `sessionStorage` et pas `localStorage` : un brouillon appartient a
    // l'onglet et a la session, pas a la machine. Et la case de licence n'est
    // PAS gardee - un consentement se redonne en conscience, il ne se restaure
    // pas d'un stockage.
    // UN BROUILLON APPARTIENT A LA PAGE OU IL A ETE ECRIT. Restaurer a
    // l'aveugle ecrasait `odac_id`, `kind` et `field`, qui viennent de
    // l'adresse : une proposition ouverte pour l'appareil B, dans l'onglet ou
    // trainait un brouillon pour A, serait partie viser A. La personne aurait
    // vu le bon appareil en haut de page et envoye une correction sur un
    // autre.
    //
    // On retient donc DE QUELLE PAGE vient le brouillon - la cible telle que
    // l'adresse la donnait au chargement - et on ne restaure que si c'est la
    // meme. Ce qui laisse intacts les choix faits par la personne elle-meme,
    // que comparer les donnees aurait jetes.
    const BROUILLON = "odac:propose";
    const cible = `${device?.odac_id ?? ""}|${initialKind}|${field ?? ""}`;
    const vientDePartir = useRef(false);
    useEffect(() => {
        try {
            const brut = window.sessionStorage.getItem(BROUILLON);
            if (!brut) return;
            const { _cible, ...contenu } = JSON.parse(brut);
            if (_cible !== cible) return;
            form.setData((d) => ({ ...d, ...contenu }));
        } catch (e) {
            // Un brouillon illisible n'est pas un brouillon.
        }
    }, []);
    useEffect(() => {
        // Apres un envoi, `form.reset` rechange les donnees : sans ce drapeau
        // l'effet reecrivait le brouillon juste efface, et un residu survivait
        // a l'envoi.
        if (vientDePartir.current) {
            vientDePartir.current = false;

            return;
        }
        try {
            const { licence, ...garde } = form.data;
            window.sessionStorage.setItem(BROUILLON, JSON.stringify({ ...garde, _cible: cible }));
        } catch (e) {
            // Stockage refuse (navigation privee, quota) : on ecrit sans filet,
            // ce qui est l'etat d'avant. Jamais une erreur a l'ecran pour ca.
        }
    }, [form.data]);

    const sentRef = useRef(null);
    useEffect(() => {
        if (sent) sentRef.current?.scrollIntoView({ behavior: "smooth", block: "center" });
    }, [sent]);

    const submit = (e) => {
        e.preventDefault();
        // THE LICENCE BOX IS CHECKED HERE, BEFORE ANYTHING LEAVES. Measured on
        // 2026-12-01 in Chrome, signed in, three fields filled, box unticked:
        // POST /proposer answered 302, the browser followed it to GET
        // /proposer, and the three fields came back EMPTY. No proposal was
        // created - `'licence' => ['accepted']` refuses before the create - so
        // the person lost what they had written and had nothing to show for it.
        // A refusal the page can pronounce itself must never cost a round trip.
        // ET LA PERSONNE DOIT LE VOIR. Mesure du 02/12 : un envoi a ete tente,
        // rien n'est arrive en base et le journal du serveur n'a enregistre
        // AUCUNE erreur - parce que la requete n'est jamais partie. Ce refus
        // est prononce ici, et son seul signe etait une ligne de douze pixels
        // sous une case a cocher, loin du bouton qu'on venait de presser. Vu
        // de la personne : « j'ai clique et il ne s'est rien passe ».
        //
        // Un refus qu'on ne voit pas est une panne. La case est donc amenee
        // sous les yeux et prend le focus, pour que ce qui manque se designe
        // lui-meme.
        // LE MEME REFUS EXISTAIT POUR L'APPAREIL, ET IL ETAIT PIRE. Mesure du
        // 02/12, en ligne : sur /proposer, « Une correction » et « Un
        // commentaire » exigent un appareil (ProposalController refuse
        // `kind !== 'new_device'` sans odac_id), et le bouton d'envoi etait
        // simplement desactive. On remplit les trois champs, on arrive en bas,
        // et il n'y a rien a presser. Pas de message, pas de refus, pas de
        // trace : un cul-de-sac que seul le code expliquait.
        //
        // Et `form.errors.odac_id`, que le serveur renvoie bien, n'etait rendu
        // nulle part : meme en laissant partir la requete, le refus restait
        // muet. Le bouton redevient donc cliquable, et c'est le clic qui
        // prononce le refus, a l'endroit ou quelque chose manque.
        if (needsDevice) {
            form.setError("odac_id", "required");
            const note = document.getElementById("odac-pick-device");
            note?.scrollIntoView({ behavior: "smooth", block: "center" });
            note?.focus({ preventScroll: true });
            return;
        }
        form.clearErrors("odac_id");
        if (!d.licence) {
            form.setError("licence", "required");
            const case_ = document.getElementById("odac-licence");
            case_?.scrollIntoView({ behavior: "smooth", block: "center" });
            case_?.focus({ preventScroll: true });
            return;
        }
        form.clearErrors("licence");
        form.post("/proposer", {
            preserveScroll: true,
            // And for every OTHER server-side refusal, which this page cannot
            // anticipate: without it the validation redirect remounts the
            // component and `useForm` starts from its initial values again.
            preserveState: true,
            onSuccess: () => {
                vientDePartir.current = true;
                form.reset("message", "source_url", "device_name", "licence");
                try {
                    window.sessionStorage.removeItem(BROUILLON);
                } catch (e) {
                    // rien a faire : le brouillon mourra avec l'onglet
                }
            },
        });
    };

    return (
        <Layout title={t("propose.title")}>
            <PageHeader title={t("propose.title")} intro={t("propose.intro")} />

            {sent && (
                <p
                    ref={sentRef}
                    className="mb-4 flex items-start gap-2 rounded-xl bg-accent-400/10 p-4 text-sm text-accent-200 ring-1 ring-inset ring-accent-400/30"
                    role="status"
                >
                    <Icon name="check" className="mt-0.5 h-4 w-4 shrink-0" />
                    {t("propose.sent")}
                </p>
            )}
            {consentMissing && (
                <p
                    className="mb-4 rounded-xl bg-amber-400/10 p-4 text-sm text-amber-200 ring-1 ring-inset ring-amber-400/30"
                    role="alert"
                >
                    {t("propose.consent_missing")}
                </p>
            )}
            {signinFailed && (
                <p
                    className="mb-4 rounded-xl bg-rose-400/10 p-4 text-sm text-rose-200 ring-1 ring-inset ring-rose-400/30"
                    role="alert"
                >
                    {t("propose.signin_failed")}
                </p>
            )}

            <div className="grid gap-4 lg:grid-cols-[3fr_2fr]">
                <Card className="p-5 sm:p-6">
                    <form onSubmit={submit} className="space-y-5">
                        <fieldset>
                            <legend className="text-sm font-semibold text-ink-100">
                                {t("propose.what")}
                            </legend>
                            <div className="mt-2 grid gap-2 sm:grid-cols-3">
                                {KINDS.map((k) => (
                                    <label
                                        key={k}
                                        className={`cursor-pointer rounded-lg border p-3 text-sm ${d.kind === k ? "border-accent-400 bg-accent-400/10 text-ink-100" : "border-ink-700 text-ink-300 hover:border-ink-500"}`}
                                    >
                                        <input
                                            type="radio"
                                            name="kind"
                                            value={k}
                                            checked={d.kind === k}
                                            onChange={() =>
                                                form.setData("kind", k)
                                            }
                                            className="sr-only"
                                        />
                                        <span className="block font-semibold">
                                            {t(`propose.kinds.${k}`)}
                                        </span>
                                        <span className="mt-0.5 block text-xs text-ink-400">
                                            {t(`propose.kinds_hint.${k}`)}
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>

                        {d.kind === "new_device" ? (
                            <label className="block text-sm">
                                <span className="font-semibold text-ink-100">
                                    {t("propose.device_name")}
                                </span>
                                <input
                                    value={d.device_name}
                                    onChange={(e) =>
                                        form.setData(
                                            "device_name",
                                            e.target.value,
                                        )
                                    }
                                    placeholder={t("propose.device_name_ph")}
                                    className="mt-1 w-full rounded-lg border border-ink-600 bg-ink-900 px-3 py-2 text-ink-100"
                                />
                                {form.errors.device_name && (
                                    <span className="mt-1 block text-xs text-rose-300">
                                        {t("propose.required")}
                                    </span>
                                )}
                            </label>
                        ) : device ? (
                            <p className="rounded-lg bg-ink-800 px-3 py-2 text-sm text-ink-200">
                                {t("propose.about")}{" "}
                                <Link
                                    href={`/${device.odac_id}`}
                                    className="font-semibold text-accent-300 underline"
                                >
                                    {device.brand} {device.model}
                                </Link>
                                {d.field && (
                                    <>
                                        {" · "}
                                        {fieldLabel(d.field) || d.field}{" "}
                                        <code className="text-xs text-ink-400">
                                            {d.field}
                                        </code>
                                        <button
                                            type="button"
                                            className="ml-2 text-xs text-ink-400 underline"
                                            onClick={() =>
                                                form.setData("field", "")
                                            }
                                        >
                                            {t("propose.any_field")}
                                        </button>
                                    </>
                                )}
                            </p>
                        ) : (
                            <p
                                id="odac-pick-device"
                                tabIndex={-1}
                                className={`rounded-lg border border-dashed px-3 py-2 text-sm ${
                                    form.errors.odac_id
                                        ? "border-rose-400 text-rose-200"
                                        : "border-ink-600 text-ink-300"
                                }`}
                            >
                                {t("propose.pick_device")}{" "}
                                <Link
                                    href="/devices"
                                    className="text-accent-300 underline"
                                >
                                    {t("nav.devices")}
                                </Link>
                                {form.errors.odac_id && (
                                    <span className="mt-1 block text-xs text-rose-300">
                                        {t("propose.device_needed")}
                                    </span>
                                )}
                            </p>
                        )}

                        <label className="block text-sm">
                            <span className="font-semibold text-ink-100">
                                {t("propose.message")}
                            </span>
                            <span className="block text-xs text-ink-400">
                                {t(`propose.message_hint.${d.kind}`)}
                            </span>
                            <textarea
                                value={d.message}
                                onChange={(e) =>
                                    form.setData("message", e.target.value)
                                }
                                rows={6}
                                className="mt-1 w-full rounded-lg border border-ink-600 bg-ink-900 px-3 py-2 text-ink-100"
                            />
                            {form.errors.message && (
                                <span className="mt-1 block text-xs text-rose-300">
                                    {t("propose.message_short")}
                                </span>
                            )}
                        </label>

                        <label className="block text-sm">
                            <span className="font-semibold text-ink-100">
                                {t("propose.source")}
                            </span>
                            <span className="block text-xs text-ink-400">
                                {t("propose.source_hint")}
                            </span>
                            {/* `type="text"`, not `type="url"`: the browser
                                refuses `exemple.com/fiche` on its own, before
                                anything reaches us, and the person is told
                                nothing useful. The scheme is added for them on
                                the way in (ProposalController). `inputMode`
                                keeps the right keyboard on a phone. */}
                            <input
                                type="text"
                                inputMode="url"
                                value={d.source_url}
                                onChange={(e) =>
                                    form.setData("source_url", e.target.value)
                                }
                                placeholder="https://"
                                className="mt-1 w-full rounded-lg border border-ink-600 bg-ink-900 px-3 py-2 text-ink-100"
                            />
                            {form.errors.source_url && (
                                <span className="mt-1 block text-xs text-rose-300">
                                    {t("propose.bad_url")}
                                </span>
                            )}
                        </label>

                        {user ? (
                            <>
                                <label className="block text-sm">
                                    <span className="font-semibold text-ink-100">
                                        {t("propose.pseudonym")}
                                    </span>
                                    <span className="block text-xs text-ink-400">
                                        {t("propose.pseudonym_hint")}
                                    </span>
                                    <input
                                        value={d.pseudonym}
                                        onChange={(e) =>
                                            form.setData(
                                                "pseudonym",
                                                e.target.value,
                                            )
                                        }
                                        maxLength={40}
                                        placeholder={t("propose.pseudonym_ph")}
                                        className="mt-1 w-full rounded-lg border border-ink-600 bg-ink-900 px-3 py-2 text-ink-100"
                                    />
                                </label>
                                <label className="flex items-start gap-2 text-sm text-ink-300">
                                    <input
                                        type="checkbox"
                                        id="odac-licence"
                                        checked={d.licence}
                                        onChange={(e) =>
                                            form.setData(
                                                "licence",
                                                e.target.checked,
                                            )
                                        }
                                        className="mt-1"
                                    />
                                    <span>{t("propose.licence")}</span>
                                </label>
                                {form.errors.licence && (
                                    <span className="block text-xs text-rose-300">
                                        {t("propose.licence_needed")}
                                    </span>
                                )}
                                <div className="flex flex-wrap items-center gap-3">
                                    <button
                                        type="submit"
                                        disabled={form.processing}
                                        className="rounded-lg bg-accent-400 px-4 py-2 text-sm font-semibold text-ink-950 hover:bg-accent-300 disabled:opacity-50"
                                    >
                                        {t("propose.send")}
                                    </button>
                                    <span className="text-xs text-ink-400">
                                        {t("propose.signed_in")}
                                    </span>
                                </div>
                            </>
                        ) : (
                            <div className="rounded-lg bg-ink-800 p-4 text-sm">
                                <p className="text-ink-200">
                                    {t("propose.need_account")}
                                </p>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    <a
                                        href={`/connexion?return=${encodeURIComponent(returnTo)}`}
                                        className="inline-flex items-center gap-2 rounded-lg bg-accent-400 px-4 py-2 font-semibold text-ink-950 hover:bg-accent-300"
                                    >
                                        {t("propose.signin")}
                                    </a>
                                </div>
                                <p className="mt-2 text-xs text-ink-400">
                                    {t("propose.legal_links_before")}{" "}
                                    <Link href="/conditions" className="underline">
                                        {t("footer.terms")}
                                    </Link>
                                    {" · "}
                                    <Link href="/confidentialite" className="underline">
                                        {t("footer.privacy")}
                                    </Link>
                                </p>
                            </div>
                        )}

                        {/* OUT OF THE TERNARY, on purpose. This link lived in
                            the `not signed in` branch only, so the moment
                            someone signed in the GitHub way stopped being
                            offered - exactly when they are most likely to want
                            it for a change too large for this form. Opening a
                            pull request oneself needs no account here and is
                            the path docs/CONTRIBUTING.md describes. */}
                        <p className="border-t border-ink-700/60 pt-3 text-xs text-ink-400">
                            <a
                                href={contributing}
                                rel="noopener"
                                target="_blank"
                                className="inline-flex items-center gap-1.5 underline hover:text-accent-300"
                            >
                                <Icon name="github" className="h-3.5 w-3.5" />
                                {t("propose.via_pr")}
                            </a>
                        </p>
                    </form>
                </Card>

                <div className="space-y-4">
                    <Card className="p-5">
                        <CardTitle>{t("propose.after_title")}</CardTitle>
                        <ol className="mt-3 list-decimal space-y-2 pl-5 text-sm text-ink-300">
                            {[1, 2, 3].map((n) => (
                                <li key={n}>{t(`propose.after_${n}`)}</li>
                            ))}
                        </ol>
                    </Card>
                    <Card className="p-5">
                        <CardTitle>{t("propose.good_title")}</CardTitle>
                        <ul className="mt-3 space-y-2 text-sm text-ink-300">
                            {[1, 2, 3].map((n) => (
                                <li key={n} className="flex gap-2">
                                    <Icon
                                        name="check"
                                        className="mt-0.5 h-4 w-4 shrink-0 text-accent-400"
                                    />
                                    {t(`propose.good_${n}`)}
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>
            </div>
        </Layout>
    );
}
