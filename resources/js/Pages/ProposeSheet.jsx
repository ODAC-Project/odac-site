// SPDX-License-Identifier: Apache-2.0
import { Link, useForm } from "@inertiajs/react";
import { useEffect, useRef, useState } from "react";
import Icon from "../Components/Icon";
import Layout from "../Components/Layout";
import { Card, CardTitle, PageHeader } from "../Components/ui";
import { useT } from "../i18n";

const CHAMP =
    "mt-1 w-full rounded-lg border border-ink-600 bg-ink-900 px-3 py-2 text-ink-100";

/**
 * A sheet filled in field by field, as against the free-text form next door.
 *
 * THE SOURCE COMES FIRST, and that is the whole design. ODAC refuses a value
 * whose source does not quote the words stating it, so a form that collects
 * figures and asks for the source afterwards collects figures the catalogue
 * then has to refuse. Here the quotation is a required field, above the facts,
 * and every figure the person types sits under the words they just pasted.
 *
 * Nothing else is required. One fact with its source is a contribution -
 * `docs/CONTRIBUTING.md`: "A contribution is one new file" - and a form that
 * demands a full sheet gets abandoned instead of filled.
 */
export default function ProposeSheet({
    device,
    fields,
    inputs,
    user,
    consent_missing: consentMissing,
    signin_failed: signinFailed,
    sent,
}) {
    const { t, field: libelle } = useT();
    const [apercu, setApercu] = useState(false);
    const aujourdhui = new Date().toISOString().slice(0, 10);
    const form = useForm({
        odac_id: device?.odac_id ?? "",
        device_name: "",
        source_url: "",
        source_quote: "",
        read_on: aujourdhui,
        source_names_subject: true,
        message: "",
        payload: {},
        // Pre-rempli comme dans Propose.jsx : la personne a deja choisi un nom,
        // le formulaire de fiche le reprend au lieu de le redemander. Vide =
        // publie en `anonymous` (decision du 25/11/2026).
        pseudonym: user?.pseudonym ?? "",
        licence: false,
    });
    const d = form.data;
    const retour =
        typeof window !== "undefined"
            ? window.location.pathname + window.location.search
            : "/proposer/fiche";

    const poser = (nom, valeur) =>
        form.setData("payload", { ...d.payload, [nom]: valeur });
    const poserEntree = (entree, cle, valeur) =>
        form.setData("payload", {
            ...d.payload,
            inputs: {
                ...(d.payload.inputs ?? {}),
                [entree]: { ...(d.payload.inputs?.[entree] ?? {}), [cle]: valeur },
            },
        });

    // Ce que la fiche porte deja, pour que personne n'ecrase sans le savoir.
    const deja = (nom) => {
        const v = device?.current?.[nom];
        if (v === undefined || v === null) return null;
        const texte =
            v === true ? t("propose_sheet.yes") : v === false ? t("propose_sheet.no") : String(v);
        return (
            <span className="ml-2 text-xs text-ink-400">
                {t("propose_sheet.existing")} <b className="text-ink-200">{texte}</b>
            </span>
        );
    };

    const rendre = (nom, champ) => {
        const v = d.payload[nom] ?? "";
        if (champ.type === "tristate") {
            return (
                <select value={v} onChange={(e) => poser(nom, e.target.value)} className={CHAMP}>
                    <option value="">{t("propose_sheet.leave")}</option>
                    <option value="yes">{t("propose_sheet.yes")}</option>
                    <option value="no">{t("propose_sheet.no")}</option>
                    <option value="unknown">{t("propose_sheet.unknown")}</option>
                </select>
            );
        }
        if (champ.type === "choice") {
            return (
                <select value={v} onChange={(e) => poser(nom, e.target.value)} className={CHAMP}>
                    <option value="">{t("propose_sheet.leave")}</option>
                    {champ.values.map((x) => (
                        <option key={x} value={x}>
                            {x === "unknown" ? t("propose_sheet.unknown") : String(x)}
                        </option>
                    ))}
                </select>
            );
        }
        return (
            <input
                type={champ.type === "text" ? "text" : "number"}
                step={champ.type === "number" ? "0.1" : "1"}
                value={v}
                onChange={(e) => poser(nom, e.target.value)}
                maxLength={champ.type === "text" ? 300 : undefined}
                className={CHAMP}
            />
        );
    };

    const niveaux = [2, 3].map((n) => [
        n,
        Object.entries(fields).filter(([, c]) => c.level === n),
    ]);

    // LE MEME TRAITEMENT QUE LE FORMULAIRE EN TEXTE, et il compte davantage
    // ici : c'est la page ou l'on tape le plus - une source, sa citation, une
    // date, puis jusqu'a douze champs et les plafonds par entree. Perdre cela
    // en allant se connecter coute un quart d'heure a quelqu'un qui venait
    // rendre service.
    // Comme pour le formulaire en texte : un brouillon appartient a la page ou
    // il a ete ecrit. Restaurer a l'aveugle ecrasait `odac_id`, qui vient de
    // l'adresse, et une fiche ouverte pour l'appareil B aurait vise A.
    const BROUILLON = "odac:propose-fiche";
    const cible = device?.odac_id ?? "";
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
        if (vientDePartir.current) {
            vientDePartir.current = false;

            return;
        }
        try {
            const { licence, ...garde } = form.data;
            window.sessionStorage.setItem(BROUILLON, JSON.stringify({ ...garde, _cible: cible }));
        } catch (e) {
            // Stockage refuse : on ecrit sans filet, comme avant.
        }
    }, [form.data]);

    // La confirmation est rendue tout en haut et le bouton d'envoi est tout en
    // bas : avec `preserveScroll`, elle s'affichait hors de l'ecran.
    const sentRef = useRef(null);
    useEffect(() => {
        if (sent) sentRef.current?.scrollIntoView({ behavior: "smooth", block: "center" });
    }, [sent]);

    const envoyer = (e) => {
        e.preventDefault();
        // La case de licence est controlee ici : un refus que la page sait
        // prononcer ne doit pas coûter un aller-retour qui vide le formulaire.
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
        if (!d.licence) {
            form.setError("licence", "required");
            const case_ = document.getElementById("odac-licence-fiche");
            case_?.scrollIntoView({ behavior: "smooth", block: "center" });
            case_?.focus({ preventScroll: true });
            return;
        }
        form.clearErrors("licence");
        form.post("/proposer/fiche", {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                vientDePartir.current = true;
                try {
                    window.sessionStorage.removeItem(BROUILLON);
                } catch (e) {
                    // rien a faire : le brouillon mourra avec l'onglet
                }
            },
        });
    };

    return (
        <Layout title={t("propose_sheet.title")}>
            <PageHeader
                title={t("propose_sheet.title")}
                intro={t("propose_sheet.intro")}
            />

            {sent && (
                <p
                    ref={sentRef}
                    className="mb-4 flex items-start gap-2 rounded-xl bg-accent-400/10 p-4 text-sm text-accent-200 ring-1 ring-inset ring-accent-400/30"
                    role="status"
                >
                    <Icon name="check" className="mt-0.5 h-4 w-4 shrink-0" />
                    {t("propose_sheet.sent")}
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
                    <form onSubmit={envoyer} className="space-y-6">
                        <fieldset>
                            <legend className="text-sm font-semibold text-ink-100">
                                {t("propose_sheet.which")}
                            </legend>
                            {device ? (
                                <p className="mt-2 text-sm text-ink-300">
                                    <b className="text-ink-100">
                                        {device.brand} {device.model}
                                    </b>{" "}
                                    <code className="text-xs text-ink-400">
                                        {device.odac_id}
                                    </code>
                                </p>
                            ) : (
                                <label className="mt-2 block text-sm">
                                    <span className="text-ink-300">
                                        {t("propose_sheet.device_name")}
                                    </span>
                                    <input
                                        value={d.device_name}
                                        onChange={(e) =>
                                            form.setData("device_name", e.target.value)
                                        }
                                        placeholder={t("propose.device_name_ph")}
                                        maxLength={191}
                                        className={CHAMP}
                                    />
                                    {form.errors.device_name && (
                                        <span className="mt-1 block text-xs text-rose-300">
                                            {t("propose.required")}
                                        </span>
                                    )}
                                </label>
                            )}
                        </fieldset>

                        {/* La source, avant les chiffres. */}
                        <fieldset className="rounded-xl bg-ink-850 p-4 ring-1 ring-inset ring-accent-400/20">
                            <legend className="px-1 text-sm font-semibold text-accent-200">
                                {t("propose_sheet.source_title")}
                            </legend>
                            <p className="text-xs text-ink-400">
                                {t("propose_sheet.source_why")}
                            </p>
                            <label className="mt-3 block text-sm">
                                <span className="text-ink-300">
                                    {t("propose_sheet.source_url")}
                                </span>
                                <input
                                    type="url"
                                    value={d.source_url}
                                    onChange={(e) => form.setData("source_url", e.target.value)}
                                    placeholder="https://"
                                    className={CHAMP}
                                />
                                {form.errors.source_url && (
                                    <span className="mt-1 block text-xs text-rose-300">
                                        {form.errors.source_url}
                                    </span>
                                )}
                            </label>
                            <label className="mt-3 block text-sm">
                                <span className="text-ink-300">
                                    {t("propose_sheet.source_quote")}
                                </span>
                                <textarea
                                    rows={2}
                                    value={d.source_quote}
                                    onChange={(e) => form.setData("source_quote", e.target.value)}
                                    placeholder={t("propose_sheet.source_quote_ph")}
                                    maxLength={300}
                                    className={CHAMP}
                                />
                                {form.errors.source_quote && (
                                    <span className="mt-1 block text-xs text-rose-300">
                                        {form.errors.source_quote}
                                    </span>
                                )}
                            </label>
                            <label className="mt-3 block text-sm sm:w-56">
                                <span className="text-ink-300">
                                    {t("propose_sheet.read_on")}
                                </span>
                                <input
                                    type="date"
                                    max={aujourdhui}
                                    value={d.read_on}
                                    onChange={(e) => form.setData("read_on", e.target.value)}
                                    className={CHAMP}
                                />
                            </label>
                            <label className="mt-3 flex items-start gap-2 text-sm text-ink-300">
                                <input
                                    type="checkbox"
                                    checked={d.source_names_subject}
                                    onChange={(e) =>
                                        form.setData("source_names_subject", e.target.checked)
                                    }
                                    className="mt-1"
                                />
                                <span>
                                    {t("propose_sheet.names_subject")}
                                    <span className="mt-1 block text-xs text-ink-400">
                                        {t("propose_sheet.names_subject_why")}
                                    </span>
                                </span>
                            </label>
                        </fieldset>

                        <fieldset>
                            <legend className="text-sm font-semibold text-ink-100">
                                {t("propose_sheet.facts_title")}
                            </legend>
                            {/* OPRA n'a aucun chemin de modification : on
                                n'edite jamais une valeur, on ajoute un profil
                                avec sa source. C'est aussi la regle d'ODAC -
                                « une contribution est un fichier neuf » - et
                                l'ecran doit le dire, sinon un contributeur
                                croit ecraser ce qui est la. */}
                            <p className="mt-2 text-xs text-ink-400">
                                {t("propose_sheet.adds_claim")}
                            </p>
                            {form.errors.payload && (
                                <p className="mt-2 text-xs text-rose-300">
                                    {t("propose_sheet.nothing")}
                                </p>
                            )}
                            {niveaux.map(([n, liste]) => (
                                <div key={n} className="mt-4">
                                    <p className="text-xs font-semibold tracking-wide text-ink-200 uppercase">
                                        {t("propose_sheet.level_title", { n })}
                                    </p>
                                    <p className="text-xs text-ink-400">
                                        {t(`propose_sheet.level_${n}_gives`)}
                                    </p>
                                    <div className="mt-2 grid gap-3 sm:grid-cols-2">
                                        {liste.map(([nom, champ]) => (
                                            <label key={nom} className="block text-sm">
                                                <span className="text-ink-300">
                                                    {libelle(nom) || nom}
                                                </span>
                                                {deja(nom)}
                                                {rendre(nom, champ)}
                                            </label>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </fieldset>

                        <fieldset>
                            <legend className="text-sm font-semibold text-ink-100">
                                {t("propose_sheet.inputs_title")}
                            </legend>
                            <p className="mt-1 text-xs text-ink-400">
                                {t("propose_sheet.inputs_why")}
                            </p>
                            <div className="mt-2 grid gap-2 sm:grid-cols-2">
                                {inputs.map((entree) => (
                                    <div
                                        key={entree}
                                        className="rounded-lg border border-ink-700 p-2"
                                    >
                                        <p className="text-xs font-semibold text-ink-200">
                                            {libelle(entree) || entree}
                                        </p>
                                        <div className="mt-1 flex gap-2">
                                            <select
                                                aria-label={`${entree} PCM`}
                                                value={d.payload.inputs?.[entree]?.pcm_max_hz ?? ""}
                                                onChange={(e) =>
                                                    poserEntree(entree, "pcm_max_hz", e.target.value)
                                                }
                                                className="w-full rounded-md border border-ink-600 bg-ink-900 px-2 py-1 text-xs text-ink-100"
                                            >
                                                <option value="">PCM —</option>
                                                {fields.pcm_max_hz.values.map((x) => (
                                                    <option key={x} value={x}>
                                                        {x}
                                                    </option>
                                                ))}
                                            </select>
                                            <select
                                                aria-label={`${entree} DSD`}
                                                value={d.payload.inputs?.[entree]?.dsd_max ?? ""}
                                                onChange={(e) =>
                                                    poserEntree(entree, "dsd_max", e.target.value)
                                                }
                                                className="w-full rounded-md border border-ink-600 bg-ink-900 px-2 py-1 text-xs text-ink-100"
                                            >
                                                <option value="">DSD —</option>
                                                {fields.dsd_max.values.map((x) => (
                                                    <option key={x} value={x}>
                                                        {x === "unknown" ? "?" : x}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </fieldset>

                        <label className="block text-sm">
                            <span className="text-ink-300">{t("propose_sheet.note")}</span>
                            <textarea
                                rows={3}
                                value={d.message}
                                onChange={(e) => form.setData("message", e.target.value)}
                                maxLength={5000}
                                className={CHAMP}
                            />
                        </label>

                        {/* L'equivalent du « Generate JSON » d'OPRA : montrer
                            au contributeur ce qui partira en son nom AVANT
                            qu'il envoie. Bon marche, et c'est la seule facon de
                            verifier que rien d'autre ne sort. */}
                        <div>
                            <button
                                type="button"
                                onClick={() => setApercu(!apercu)}
                                className="text-sm text-accent-300 underline-offset-2 hover:underline"
                            >
                                {apercu
                                    ? t("propose_sheet.preview_hide")
                                    : t("propose_sheet.preview")}
                            </button>
                            {apercu && (
                                <>
                                    <pre className="mt-2 max-h-72 overflow-auto rounded-lg bg-ink-950 p-3 text-xs text-ink-200">
                                        {JSON.stringify(
                                            {
                                                device: device?.odac_id ?? d.device_name,
                                                submitted_by: d.pseudonym.trim() || "anonymous",
                                                source: {
                                                    url: d.source_url,
                                                    quote: d.source_quote,
                                                    read_on: d.read_on,
                                                    names_subject: d.source_names_subject,
                                                },
                                                facts: d.payload,
                                            },
                                            null,
                                            2,
                                        )}
                                    </pre>
                                    <p className="mt-1 text-xs text-ink-400">
                                        {t("propose_sheet.preview_why")}
                                    </p>
                                </>
                            )}
                        </div>

                        {user ? (
                            <>
                                <label className="block text-sm">
                                    <span className="text-ink-300">
                                        {t("propose.pseudonym")}
                                    </span>
                                    <input
                                        value={d.pseudonym}
                                        onChange={(e) =>
                                            form.setData("pseudonym", e.target.value)
                                        }
                                        maxLength={40}
                                        placeholder={t("propose.pseudonym_ph")}
                                        className={CHAMP}
                                    />
                                </label>
                                <label className="flex items-start gap-2 text-sm text-ink-300">
                                    <input
                                        type="checkbox"
                                        id="odac-licence-fiche"
                                        checked={d.licence}
                                        onChange={(e) =>
                                            form.setData("licence", e.target.checked)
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
                                        {t("propose_sheet.send")}
                                    </button>
                                    <span className="text-xs text-ink-400">
                                        {t("propose.signed_in")}
                                    </span>
                                </div>
                            </>
                        ) : (
                            <div className="rounded-lg bg-ink-800 p-4 text-sm">
                                <p className="text-ink-200">{t("propose.need_account")}</p>
                                <a
                                    href={`/connexion?return=${encodeURIComponent(retour)}`}
                                    className="mt-3 inline-flex items-center gap-2 rounded-lg bg-accent-400 px-4 py-2 font-semibold text-ink-950 hover:bg-accent-300"
                                >
                                    {t("propose.signin")}
                                </a>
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
                    </form>
                </Card>

                <div className="space-y-4">
                    <Card className="p-5">
                        <CardTitle>{t("propose.after_title")}</CardTitle>
                        <p className="mt-3 text-sm text-ink-300">
                            {t("propose_sheet.queue_note")}
                        </p>
                    </Card>
                    <Card className="p-5">
                        <p className="text-sm text-ink-300">
                            {t("propose_sheet.free_text")}
                        </p>
                        <Link
                            href={
                                device
                                    ? `/proposer?device=${encodeURIComponent(device.odac_id)}`
                                    : "/proposer"
                            }
                            className="mt-3 inline-block rounded-lg border border-ink-600 px-4 py-2 text-sm text-ink-200 hover:border-accent-400/60 hover:text-accent-300"
                        >
                            {t("propose.title")}
                        </Link>
                    </Card>
                </div>
            </div>
        </Layout>
    );
}
