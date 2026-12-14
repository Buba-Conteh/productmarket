import {
    CalendarClock,
    ExternalLink,
    Globe,
    Receipt,
    Store,
    Tag,
    Truck,
} from 'lucide-react';
import { COUNTRIES } from '@/lib/countries';
import { formatUsd } from '@/lib/format';
import type { FulfillmentMethod } from '@/types';

type Props = {
    productName: string;
    productValue: string | null;
    productUrl: string | null;
    variantNotes: string | null;
    contentDays: number;
    eligibleCountries?: string[] | null;
    method?: FulfillmentMethod;
    maxReimbursementAmount?: string | null;
    taxAllowancePct?: string | null;
    coversDeliveryCost?: boolean;
    purchaseChannels?: string | null;
};

function countryNames(codes: string[]): string {
    return codes
        .map((code) => COUNTRIES.find((c) => c.code === code)?.name ?? code)
        .join(', ');
}

/** The product and the terms a creator agrees to, shown before and after requesting. */
export function ProductTermsList({
    productName,
    productValue,
    productUrl,
    variantNotes,
    contentDays,
    eligibleCountries,
    method,
    maxReimbursementAmount,
    taxAllowancePct,
    coversDeliveryCost,
    purchaseChannels,
}: Props) {
    const showsPurchase = method === 'creator_purchases' || method === 'either';

    return (
        <div className="space-y-2.5 text-sm">
            <div>
                <p className="font-medium">{productName}</p>
                {productValue && Number(productValue) > 0 && (
                    <p className="text-xs text-muted-foreground">
                        Retail value {formatUsd(productValue)} — yours to keep
                    </p>
                )}
            </div>

            {showsPurchase && maxReimbursementAmount && (
                <div className="rounded-lg border border-emerald-500/25 bg-emerald-500/5 px-3 py-2 text-xs">
                    <p className="flex items-center gap-1.5 font-medium text-emerald-700 dark:text-emerald-400">
                        <Receipt className="size-3.5 shrink-0" />
                        Reimbursed up to {formatUsd(maxReimbursementAmount)} USD
                        <span className="font-normal text-muted-foreground">
                            (0% platform fee)
                        </span>
                    </p>
                    <p className="mt-0.5 text-muted-foreground">
                        Covers product + actual sales tax
                        {coversDeliveryCost ? ' + delivery cost' : ''} up to the
                        cap
                        {taxAllowancePct && Number(taxAllowancePct) > 0
                            ? ` (includes ~${Number(taxAllowancePct)}% tax allowance)`
                            : ''}
                        .
                    </p>
                </div>
            )}

            {showsPurchase && purchaseChannels && (
                <p className="flex items-start gap-2 text-muted-foreground">
                    <Store className="mt-0.5 size-3.5 shrink-0" />
                    <span>
                        <span className="font-medium text-foreground">
                            Where to buy:
                        </span>{' '}
                        {purchaseChannels}
                    </span>
                </p>
            )}

            {method === 'brand_ships' && (
                <p className="flex items-start gap-2 text-muted-foreground">
                    <Truck className="mt-0.5 size-3.5 shrink-0" />
                    Shipped directly by the brand
                </p>
            )}

            {variantNotes && (
                <p className="flex items-start gap-2 text-muted-foreground">
                    <Tag className="mt-0.5 size-3.5 shrink-0" />
                    {variantNotes}
                </p>
            )}

            {eligibleCountries !== undefined && (
                <p className="flex items-start gap-2 text-muted-foreground">
                    <Globe className="mt-0.5 size-3.5 shrink-0" />
                    {eligibleCountries && eligibleCountries.length > 0
                        ? `Available in ${countryNames(eligibleCountries)}`
                        : 'Available anywhere'}
                </p>
            )}

            <p className="flex items-start gap-2 text-muted-foreground">
                <CalendarClock className="mt-0.5 size-3.5 shrink-0" />
                Submit your content within {contentDays} days of receiving it
            </p>

            {productUrl && (
                <a
                    href={productUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex items-center gap-1 text-xs text-primary hover:underline"
                >
                    View product
                    <ExternalLink className="size-3" />
                </a>
            )}
        </div>
    );
}
