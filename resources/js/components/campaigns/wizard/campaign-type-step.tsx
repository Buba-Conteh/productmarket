import { Check, Megaphone, TrendingUp, Trophy } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { CampaignType } from '@/types';

type TypeOption = {
    key: CampaignType;
    name: string;
    tagline: string;
    description: string;
    bestFor: string;
    payoutModel: string;
    icon: React.ElementType;
};

const CAMPAIGN_TYPES: TypeOption[] = [
    {
        key: 'contest',
        name: 'Contest',
        tagline: 'Pick your favorite winning video',
        description:
            'Multiple creators submit videos competing for a fixed prize pool. Review every submission and award the winner.',
        bestFor: 'Product launches & high-craft hero ads',
        payoutModel: 'Fixed prize (+ optional runner-up)',
        icon: Trophy,
    },
    {
        key: 'ripple',
        name: 'Ripple',
        tagline: 'Pay for verified organic views',
        description:
            'Pay approved creators a small upfront fee plus automatic milestone payouts as Trendnko verifies real views.',
        bestFor: 'Viral reach & predictable CPM spend',
        payoutModel: 'Upfront fee + RPM milestones',
        icon: TrendingUp,
    },
    {
        key: 'pitch',
        name: 'Pitch',
        tagline: 'Review creator bids & hire directly',
        description:
            'List your product and budget range. Interested creators apply and pitch their concept and rate before posting.',
        bestFor: 'Bespoke creator partnerships & UGC',
        payoutModel: 'Creator-proposed bid per deal',
        icon: Megaphone,
    },
];

type Props = {
    value: CampaignType;
    onChange: (type: CampaignType) => void;
};

/** Step 0 of the campaign creation wizard: rich format comparison cards. */
export function CampaignTypeStep({ value, onChange }: Props) {
    return (
        <div className="space-y-4">
            <div className="space-y-1">
                <h2 className="text-lg font-semibold tracking-tight">
                    Choose your campaign format
                </h2>
                <p className="text-sm text-muted-foreground">
                    Pick how creators enter and get paid. Every campaign is
                    backed by escrow so creators trust your brief.
                </p>
            </div>

            <div className="grid gap-4 md:grid-cols-3">
                {CAMPAIGN_TYPES.map((option) => {
                    const Icon = option.icon;
                    const selected = value === option.key;

                    return (
                        <button
                            key={option.key}
                            type="button"
                            onClick={() => onChange(option.key)}
                            aria-pressed={selected}
                            className={cn(
                                'group relative flex flex-col rounded-2xl border p-5 text-left transition-all',
                                selected
                                    ? 'border-primary bg-primary/[0.04] shadow-sm ring-2 ring-primary/20'
                                    : 'bg-card hover:border-primary/40 hover:bg-muted/20',
                            )}
                        >
                            <div className="flex items-start justify-between gap-2">
                                <span
                                    className={cn(
                                        'flex size-10 items-center justify-center rounded-xl transition-colors',
                                        selected
                                            ? 'bg-primary text-primary-foreground'
                                            : 'bg-muted text-muted-foreground group-hover:bg-primary/10 group-hover:text-primary',
                                    )}
                                >
                                    <Icon className="size-5" />
                                </span>
                                <span
                                    className={cn(
                                        'flex size-5 items-center justify-center rounded-full border transition-all',
                                        selected
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-background',
                                    )}
                                >
                                    {selected && <Check className="size-3" />}
                                </span>
                            </div>

                            <h3 className="mt-4 text-base font-semibold text-foreground">
                                {option.name}
                            </h3>
                            <p className="mt-0.5 text-xs font-medium text-primary">
                                {option.tagline}
                            </p>
                            <p className="mt-2.5 text-xs leading-relaxed text-muted-foreground">
                                {option.description}
                            </p>

                            <div className="mt-auto space-y-1.5 border-t pt-3.5 text-[11px]">
                                <div className="flex flex-col">
                                    <span className="font-medium text-muted-foreground">
                                        Best for
                                    </span>
                                    <span className="text-foreground">
                                        {option.bestFor}
                                    </span>
                                </div>
                                <div className="flex flex-col">
                                    <span className="font-medium text-muted-foreground">
                                        Payout model
                                    </span>
                                    <span className="text-foreground">
                                        {option.payoutModel}
                                    </span>
                                </div>
                            </div>
                        </button>
                    );
                })}
            </div>
        </div>
    );
}
