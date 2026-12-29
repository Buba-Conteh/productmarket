export type FaqItem = {
    question: string;
    answer: string;
    /** Extra detail per campaign type, shown as a list under the answer. */
    points?: { label: string; text: string }[];
    note?: string;
};

/**
 * Landing page questions, used for both the visible section and the search
 * engine data so the two always say the same.
 *
 * `rippleEarningDays` is null while closed Ripple campaigns are not refunded
 * automatically; the brand then ends the campaign to get its budget back.
 */
export function welcomeFaqItems(rippleEarningDays: number | null): FaqItem[] {
    return [
        {
            question: 'What is Trendko?',
            answer: 'Trendko is a viral content marketing platform that connects brands with creators through verified campaigns (Contest, Ripple, and Pitch). We pull real view counts from platform APIs instead of relying on creator self-reporting.',
        },
        {
            question: 'How do I earn money as a creator?',
            answer: 'Join campaigns that match your niche, create content, and post it on your social platforms. Win contest prizes, get paid for Pitch deals, or earn from verified views on Ripple campaigns. View counts are pulled every 6 hours from TikTok, Instagram, and YouTube APIs.',
        },
        {
            question: 'Is my payment protected?',
            answer: 'Yes. All campaign funds are held in Stripe escrow before going live. As a creator, you only receive payment after verification. Brands only pay for approved work, winning entries and verified views.',
        },
        {
            question: 'Are unused budgets refunded?',
            answer: "Yes. Your budget is held securely while your campaign runs. Whatever isn't paid or owed to creators is refunded to the card you paid with.",
            points: [
                {
                    label: 'Ripple',
                    text:
                        rippleEarningDays !== null
                            ? `When your campaign closes, live posts keep earning for ${rippleEarningDays} more days. We then refund what's left automatically.`
                            : 'Close your campaign, then click "End & refund" and we refund what\'s left.',
                },
                {
                    label: 'Pitch',
                    text: "End your campaign at any time and we refund everything except the bids you've already accepted.",
                },
                {
                    label: 'Contest',
                    text: "Any prize money that isn't awarded is refunded when the contest is completed.",
                },
            ],
            note: "Subscription fees are separate and aren't refunded, except where the law requires it.",
        },
    ];
}

/** schema.org FAQPage data for search engines. */
export function faqPageSchema(items: FaqItem[]): Record<string, unknown> {
    return {
        '@context': 'https://schema.org',
        '@type': 'FAQPage',
        mainEntity: items.map(({ question, answer, points = [], note }) => ({
            '@type': 'Question',
            name: question,
            acceptedAnswer: {
                '@type': 'Answer',
                text: [
                    answer,
                    ...points.map(({ label, text }) => `${label}: ${text}`),
                    note,
                ]
                    .filter(Boolean)
                    .join(' '),
            },
        })),
    };
}
