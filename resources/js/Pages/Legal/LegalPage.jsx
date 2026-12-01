// SPDX-License-Identifier: Apache-2.0
import { usePage } from '@inertiajs/react';
import Layout from '../../Components/Layout';
import { Card, CardTitle, PageHeader } from '../../Components/ui';

/**
 * The frame of the two legal pages: title, sections, and the version of the
 * text (config odac.legal.version, set in code). While `legal.validated` is
 * false the server still sends `X-Robots-Tag: noindex`.
 */
export default function LegalPage({ texts, legal }) {
    const { locale } = usePage().props;
    const text = texts[locale] ?? texts.fr;
    const fill = (s) =>
        s
            .replaceAll('{contact}', legal.contact_url)
            .replaceAll('{mozaik}', legal.mozaik_url);

    return (
        <Layout title={text.title}>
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
