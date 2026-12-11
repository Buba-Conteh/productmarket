import { CalendarClock, ExternalLink, Globe, Tag } from 'lucide-react';
import { COUNTRIES } from '@/lib/countries';
import { formatUsd } from '@/lib/format';

type Props = {
    productName: string;
    productValue: string | null;
    productUrl: string | null;
    variantNotes: string | null;
    contentDays: number;
    eligibleCountries?: string[] | null;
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
}: Props) {
    return (
        <div className="space-y-2 text-sm">
            <div>
                <p className="font-medium">{productName}</p>
                {productValue && Number(productValue) > 0 && (
                    <p className="text-xs text-muted-foreground">
                        Worth {formatUsd(productValue)} — yours to keep
                    </p>
                )}
            </div>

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
                        ? `Ships to ${countryNames(eligibleCountries)}`
                        : 'Ships anywhere'}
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
