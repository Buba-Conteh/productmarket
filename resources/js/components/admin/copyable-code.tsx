import { Check, Copy } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';

/**
 * Monospace ID display (Stripe customer/connect IDs, referral codes) with a
 * one-click copy button for support and billing lookups.
 */
export function CopyableCode({ value }: { value: string | null }) {
    const [copied, setCopied] = useState(false);

    if (!value) {
        return <span className="text-muted-foreground">—</span>;
    }

    async function handleCopy() {
        if (!value) {
            return;
        }

        try {
            await navigator.clipboard.writeText(value);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 1800);
        } catch {
            // Clipboard unavailable (e.g. non-HTTPS context); ignore gracefully.
        }
    }

    return (
        <span className="inline-flex max-w-full items-center gap-1 rounded-md bg-muted/60 px-2 py-0.5 font-mono text-xs text-foreground">
            <span className="truncate">{value}</span>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                onClick={handleCopy}
                className="size-5 shrink-0 text-muted-foreground hover:text-foreground"
                aria-label={copied ? 'Copied' : `Copy ${value}`}
                title={copied ? 'Copied' : 'Copy to clipboard'}
            >
                {copied ? (
                    <Check className="size-3 text-emerald-600 dark:text-emerald-400" />
                ) : (
                    <Copy className="size-3" />
                )}
            </Button>
        </span>
    );
}
