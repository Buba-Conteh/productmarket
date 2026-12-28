import InputError from '@/components/input-error';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export const DEADLINE_FIELDS = [
    'product_request_review_days',
    'product_ship_business_days',
    'product_transit_days',
    'content_delivery_days',
    'content_review_days',
    'max_campaign_days',
    'winner_selection_days',
    'winner_fallback_days',
    'ripple_earning_days',
] as const;

export type DeadlineField = (typeof DEADLINE_FIELDS)[number];

export type DeadlineSettings = Record<DeadlineField, number>;

const FIELD_COPY: Record<DeadlineField, { label: string; help: string }> = {
    product_request_review_days: {
        label: 'Brand reviews a product request',
        help: 'Days before an unreviewed request expires.',
    },
    product_ship_business_days: {
        label: 'Brand ships the product',
        help: 'Business days after the creator confirms an address.',
    },
    product_transit_days: {
        label: 'Expected transit',
        help: 'Days after shipping before the delivery is late.',
    },
    content_delivery_days: {
        label: 'Creator delivers content',
        help: 'Days after the product arrives.',
    },
    content_review_days: {
        label: 'Brand reviews content',
        help: 'Days before submitted content is approved automatically.',
    },
    max_campaign_days: {
        label: 'Maximum campaign length',
        help: 'Longest deadline a campaign may have from publish.',
    },
    winner_selection_days: {
        label: 'Contest winner selection',
        help: 'Days after a contest ends before the brand account locks.',
    },
    winner_fallback_days: {
        label: 'Contest prize-split fallback',
        help: 'Days after a contest ends before the prize is split.',
    },
    ripple_earning_days: {
        label: 'Ripple earning period',
        help: 'Days creators keep earning after a Ripple campaign closes, before the unused budget is refunded. Has its own switch.',
    },
};

interface DeadlineSettingsCardProps {
    values: Record<DeadlineField, number | string>;
    errors: Partial<Record<string, string>>;
    onChange: (field: DeadlineField, value: string) => void;
}

/**
 * Platform-wide time limits. Brands cannot change these — only admins.
 */
export function DeadlineSettingsCard({
    values,
    errors,
    onChange,
}: DeadlineSettingsCardProps) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>Deadlines &amp; Time Limits</CardTitle>
                <CardDescription>
                    Platform rules for every campaign. Brands cannot change
                    them. Enforced only when deadline enforcement is switched
                    on.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4 sm:grid-cols-2">
                {DEADLINE_FIELDS.map((field) => (
                    <div key={field}>
                        <Label htmlFor={field}>{FIELD_COPY[field].label}</Label>
                        <div className="relative mt-2">
                            <Input
                                id={field}
                                type="number"
                                step="1"
                                min="1"
                                max="365"
                                value={values[field]}
                                onChange={(e) =>
                                    onChange(field, e.target.value)
                                }
                                className="pr-14"
                            />
                            <span className="absolute top-1/2 right-3 -translate-y-1/2 text-sm text-muted-foreground">
                                days
                            </span>
                        </div>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {FIELD_COPY[field].help}
                        </p>
                        <InputError message={errors[field]} className="mt-1" />
                    </div>
                ))}
            </CardContent>
        </Card>
    );
}
