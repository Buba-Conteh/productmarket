import { ChevronDown } from 'lucide-react';
import type { FaqItem } from '@/lib/welcome-faq';

type Props = {
    items: FaqItem[];
};

/**
 * Landing page questions and answers. Each one opens on click and works
 * without JavaScript; link to the section with `/#faq`.
 */
export function WelcomeFaq({ items }: Props) {
    return (
        <section
            id="faq"
            className="scroll-mt-16 bg-gray-50 py-24 dark:bg-gray-900"
        >
            <div className="mx-auto max-w-3xl px-4 sm:px-6">
                <div className="mb-14 text-center">
                    <p className="mb-3 text-sm font-semibold tracking-widest text-orange-500 uppercase">
                        FAQ
                    </p>
                    <h2 className="text-3xl font-bold tracking-tight sm:text-4xl">
                        Questions, answered
                    </h2>
                </div>

                <div className="space-y-3">
                    {items.map(({ question, answer, points, note }) => (
                        <details
                            key={question}
                            className="group rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-950"
                        >
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-4 rounded-xl px-5 py-4 font-semibold focus-visible:ring-2 focus-visible:ring-orange-500 focus-visible:outline-none [&::-webkit-details-marker]:hidden">
                                {question}
                                <ChevronDown className="size-4 shrink-0 text-gray-400 transition-transform group-open:rotate-180" />
                            </summary>
                            <div className="space-y-3 px-5 pb-5 text-sm leading-relaxed text-gray-600 dark:text-gray-400">
                                <p>{answer}</p>
                                {points && (
                                    <ul className="list-disc space-y-2 pl-5">
                                        {points.map(({ label, text }) => (
                                            <li key={label}>
                                                <span className="font-semibold text-gray-900 dark:text-gray-50">
                                                    {label}:
                                                </span>{' '}
                                                {text}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {note && <p>{note}</p>}
                            </div>
                        </details>
                    ))}
                </div>
            </div>
        </section>
    );
}
