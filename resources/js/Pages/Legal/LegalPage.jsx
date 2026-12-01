// SPDX-License-Identifier: Apache-2.0
import { usePage } from '@inertiajs/react';
import Layout from '../../Components/Layout';
import { Card, CardTitle, PageHeader } from '../../Components/ui';

/**
 * The frame of the two legal pages. While `legal.validated` is false (config
 * odac.legal, set in code), the page opens on a banner saying it is a draft
 * with no contractual value, and the server sends `X-Robots-Tag: noindex`.
 * A `[à préciser]` / `[to be specified]` in the text marks what the lawyer
 * or the publisher still has to fill in.
 */
export default function LegalPage({ texts, legal }) {
    const { locale } = usePage().props;
    const text = texts[locale] ?? texts.fr;
    const fill = (s) =>
        s
            .replaceAll('{contact}', legal.contact_url ?? text.unspecified)
            .replaceAll('{mozaik}', legal.mozaik_url);

    return (
        <Layout title={text.title}>
            {!legal.validated && (
                <p
                    className="mb-4 rounded-xl bg-amber-400/10 p-4 text-sm font-semibold text-amber-200 ring-1 ring-inset ring-amber-400/30"
                    role="note"
                >
                    {text.draft}
                </p>
            )}
            <PageHeader title={text.title} intro={fill(text.intro)} />
            <div className="space-y-4">
                {text.sections.map(([title, ...paragraphs]) => (
                    <Card key={title} className="p-5 sm:p-6">
                        <CardTitle>{title}</CardTitle>
                        {paragraphs.map((p) => (
                            <p key={p} className="mt-3 text-sm leading-relaxed text-ink-300">
                                {fill(p)}
                            </p>
                        ))}
                    </Card>
                ))}
            </div>
            <p className="mt-6 text-xs text-ink-500">
                {text.version} {legal.version}
            </p>
        </Layout>
    );
}
