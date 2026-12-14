import { X } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { COUNTRIES } from '@/lib/countries';

type Props = {
    value: string[];
    onChange: (codes: string[]) => void;
    disabled?: boolean;
};

function countryName(code: string): string {
    return COUNTRIES.find((c) => c.code === code)?.name ?? code;
}

/** Pick a list of ISO country codes; an empty list means "anywhere". */
export function CountryMultiSelect({ value, onChange, disabled }: Props) {
    const available = COUNTRIES.filter((c) => !value.includes(c.code));

    return (
        <div className="space-y-2">
            <Select
                value=""
                disabled={disabled}
                onValueChange={(code) => onChange([...value, code])}
            >
                <SelectTrigger className="w-full sm:w-64">
                    <SelectValue placeholder="Add a country" />
                </SelectTrigger>
                <SelectContent>
                    {available.map((c) => (
                        <SelectItem key={c.code} value={c.code}>
                            {c.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            {value.length === 0 ? (
                <p className="text-xs text-muted-foreground">
                    Ships anywhere. Add countries to limit where you send it.
                </p>
            ) : (
                <div className="flex flex-wrap gap-1.5">
                    {value.map((code) => (
                        <Badge key={code} variant="secondary" className="gap-1">
                            {countryName(code)}
                            {!disabled && (
                                <button
                                    type="button"
                                    aria-label={`Remove ${countryName(code)}`}
                                    onClick={() =>
                                        onChange(
                                            value.filter((c) => c !== code),
                                        )
                                    }
                                >
                                    <X className="size-3" />
                                </button>
                            )}
                        </Badge>
                    ))}
                </div>
            )}
        </div>
    );
}
