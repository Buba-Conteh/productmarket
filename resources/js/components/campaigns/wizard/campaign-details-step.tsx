import { DollarSign, Megaphone, TrendingUp, Trophy } from 'lucide-react';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatUsdCompact } from '@/lib/campaign-format';
import { netAmount } from '@/lib/creator-pay';
import type { CampaignFormData } from '@/types';

type Props = {
    form: CampaignFormData;
    errors: Record<string, string>;
    onChange: <K extends keyof CampaignFormData>(
        key: K,
        value: CampaignFormData[K],
    ) => void;
};

function CurrencyInput({
    id,
    value,
    onChange,
    placeholder,
    step,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    placeholder: string;
    step?: string;
}) {
    return (
        <div className="relative">
            <DollarSign className="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted-foreground" />
            <Input
                id={id}
                type="number"
                step={step}
                min="0"
                value={value}
                onChange={(e) => onChange(e.target.value)}
                placeholder={placeholder}
                className="pl-8 tabular-nums"
            />
        </div>
    );
}

/** Step 1 of the campaign creation wizard: title, timing, and budget terms. */
export function CampaignDetailsStep({ form, errors, onChange }: Props) {
    const rippleMilestoneGross =
        (Number(form.rpm_rate || 0) * Number(form.milestone_interval || 0)) /
        1000;

    return (
        <div className="space-y-6">
            {/* Core basics */}
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">Campaign basics</CardTitle>
                    <CardDescription>
                        Give creators a clear, compelling title and timeline
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="space-y-1.5">
                        <Label htmlFor="title">
                            Campaign title{' '}
                            <span className="text-destructive">*</span>
                        </Label>
                        <Input
                            id="title"
                            value={form.title}
                            onChange={(e) => onChange('title', e.target.value)}
                            placeholder="e.g., Summer Glow Serum 30s TikTok Challenge"
                        />
                        {errors.title && (
                            <p className="text-xs text-destructive">
                                {errors.title}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label htmlFor="deadline">
                                Submission deadline{' '}
                                <span className="text-xs font-normal text-muted-foreground">
                                    (optional)
                                </span>
                            </Label>
                            <Input
                                id="deadline"
                                type="date"
                                value={form.deadline}
                                onChange={(e) =>
                                    onChange('deadline', e.target.value)
                                }
                            />
                            {errors.deadline && (
                                <p className="text-xs text-destructive">
                                    {errors.deadline}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="max_creators">
                                Creator spots{' '}
                                <span className="text-xs font-normal text-muted-foreground">
                                    (optional)
                                </span>
                            </Label>
                            <Input
                                id="max_creators"
                                type="number"
                                min="1"
                                value={form.max_creators}
                                onChange={(e) =>
                                    onChange('max_creators', e.target.value)
                                }
                                placeholder="Unlimited"
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>

            {/* Contest financials */}
            {form.type === 'contest' && (
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Trophy className="size-4 text-primary" />
                            Contest prize pool
                        </CardTitle>
                        <CardDescription>
                            Deposited into escrow when you publish. Adding a
                            runner-up prize boosts creator submissions.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="prize_amount">
                                    Grand prize{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <CurrencyInput
                                    id="prize_amount"
                                    value={form.prize_amount}
                                    onChange={(v) =>
                                        onChange('prize_amount', v)
                                    }
                                    placeholder="1000"
                                />
                                {errors.prize_amount && (
                                    <p className="text-xs text-destructive">
                                        {errors.prize_amount}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="runner_up_prize">
                                    Runner-up prize{' '}
                                    <span className="text-xs font-normal text-muted-foreground">
                                        (optional)
                                    </span>
                                </Label>
                                <CurrencyInput
                                    id="runner_up_prize"
                                    value={form.runner_up_prize}
                                    onChange={(v) =>
                                        onChange('runner_up_prize', v)
                                    }
                                    placeholder="250"
                                />
                            </div>
                        </div>

                        {Number(form.prize_amount) > 0 && (
                            <div className="rounded-xl bg-muted/50 px-3.5 py-2.5 text-xs text-muted-foreground">
                                Winner takes home{' '}
                                <span className="font-semibold text-emerald-700 dark:text-emerald-400">
                                    {formatUsdCompact(
                                        netAmount(form.prize_amount, 15),
                                    )}
                                </span>{' '}
                                after the 15% platform fee.
                            </div>
                        )}
                    </CardContent>
                </Card>
            )}

            {/* Ripple financials */}
            {form.type === 'ripple' && (
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <TrendingUp className="size-4 text-primary" />
                            Ripple payout structure
                        </CardTitle>
                        <CardDescription>
                            Creators earn a guaranteed upfront fee on approval,
                            then unlock milestone payouts as verified views
                            grow.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="initial_fee">
                                    Upfront fee per creator{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <CurrencyInput
                                    id="initial_fee"
                                    value={form.initial_fee}
                                    onChange={(v) => onChange('initial_fee', v)}
                                    placeholder="50"
                                />
                                {errors.initial_fee && (
                                    <p className="text-xs text-destructive">
                                        {errors.initial_fee}
                                    </p>
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="rpm_rate">
                                    RPM rate (per 1K views){' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <CurrencyInput
                                    id="rpm_rate"
                                    step="0.01"
                                    value={form.rpm_rate}
                                    onChange={(v) => onChange('rpm_rate', v)}
                                    placeholder="2.00"
                                />
                                {errors.rpm_rate && (
                                    <p className="text-xs text-destructive">
                                        {errors.rpm_rate}
                                    </p>
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="milestone_interval">
                                    Milestone interval (views)
                                </Label>
                                <Input
                                    id="milestone_interval"
                                    type="number"
                                    min="1000"
                                    value={form.milestone_interval}
                                    onChange={(e) =>
                                        onChange(
                                            'milestone_interval',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="100000"
                                    className="tabular-nums"
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="total_budget">
                                    Total campaign budget{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <CurrencyInput
                                    id="total_budget"
                                    value={form.total_budget}
                                    onChange={(v) =>
                                        onChange('total_budget', v)
                                    }
                                    placeholder="5000"
                                />
                                {errors.total_budget && (
                                    <p className="text-xs text-destructive">
                                        {errors.total_budget}
                                    </p>
                                )}
                            </div>

                            <div className="space-y-1.5 sm:col-span-2">
                                <Label htmlFor="max_payout_per_creator">
                                    Max payout per creator{' '}
                                    <span className="text-xs font-normal text-muted-foreground">
                                        (optional safety cap)
                                    </span>
                                </Label>
                                <CurrencyInput
                                    id="max_payout_per_creator"
                                    value={form.max_payout_per_creator}
                                    onChange={(v) =>
                                        onChange('max_payout_per_creator', v)
                                    }
                                    placeholder="e.g., 1000"
                                />
                            </div>
                        </div>

                        {rippleMilestoneGross > 0 && (
                            <div className="rounded-xl bg-muted/50 px-3.5 py-2.5 text-xs text-muted-foreground">
                                Each{' '}
                                <span className="font-medium text-foreground">
                                    {Number(
                                        form.milestone_interval,
                                    ).toLocaleString()}
                                    -view milestone
                                </span>{' '}
                                releases{' '}
                                <span className="font-semibold text-foreground">
                                    {formatUsdCompact(rippleMilestoneGross)}
                                </span>{' '}
                                (
                                {formatUsdCompact(
                                    netAmount(rippleMilestoneGross, 15),
                                )}{' '}
                                net to creator).
                            </div>
                        )}
                    </CardContent>
                </Card>
            )}

            {/* Pitch details */}
            {form.type === 'pitch' && (
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Megaphone className="size-4 text-primary" />
                            Product & bidding range
                        </CardTitle>
                        <CardDescription>
                            Tell creators what they'll be pitching for and your
                            ideal bid range.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="product_name">
                                    Product name{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="product_name"
                                    value={form.product_name}
                                    onChange={(e) =>
                                        onChange('product_name', e.target.value)
                                    }
                                    placeholder="e.g., HydraGlow Vitamin C Drops"
                                />
                                {errors.product_name && (
                                    <p className="text-xs text-destructive">
                                        {errors.product_name}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="product_url">
                                    Product URL{' '}
                                    <span className="text-xs font-normal text-muted-foreground">
                                        (optional)
                                    </span>
                                </Label>
                                <Input
                                    id="product_url"
                                    value={form.product_url}
                                    onChange={(e) =>
                                        onChange('product_url', e.target.value)
                                    }
                                    placeholder="https://yourstore.com/product"
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="product_description">
                                Product highlights
                            </Label>
                            <Textarea
                                id="product_description"
                                value={form.product_description}
                                onChange={(e) =>
                                    onChange(
                                        'product_description',
                                        e.target.value,
                                    )
                                }
                                placeholder="Key benefits, ingredients, or selling points creators should know..."
                                rows={3}
                            />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="budget_cap">Budget cap</Label>
                                <CurrencyInput
                                    id="budget_cap"
                                    value={form.budget_cap}
                                    onChange={(v) => onChange('budget_cap', v)}
                                    placeholder="Optional"
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="min_bid">Min bid</Label>
                                <CurrencyInput
                                    id="min_bid"
                                    value={form.min_bid}
                                    onChange={(v) => onChange('min_bid', v)}
                                    placeholder="Optional"
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="max_bid">Max bid</Label>
                                <CurrencyInput
                                    id="max_bid"
                                    value={form.max_bid}
                                    onChange={(v) => onChange('max_bid', v)}
                                    placeholder="Optional"
                                />
                            </div>
                        </div>
                    </CardContent>
                </Card>
            )}
        </div>
    );
}
