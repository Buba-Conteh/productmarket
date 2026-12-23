import { router, usePage } from '@inertiajs/react';
import { DollarSign, Globe, Link2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatUsd } from '@/lib/format';

type Props = {
    entryId: string;
    tiktokPlatformId: string;
    acceptedBid?: string | null;
};

/**
 * Lets a creator add the link to a TikTok post we published for them when
 * TikTok did not report one (private posts, or public posts still in
 * moderation). Pitch payment is released when the entry goes live, which
 * needs the link.
 */
export function TikTokLinkForm({
    entryId,
    tiktokPlatformId,
    acceptedBid,
}: Props) {
    const errors = (usePage().props as { errors?: Record<string, string> })
        .errors;
    const [url, setUrl] = useState('');
    const [submitting, setSubmitting] = useState(false);

    function submit(e: FormEvent) {
        e.preventDefault();

        if (submitting || url.trim() === '') {
            return;
        }

        setSubmitting(true);
        router.post(
            `/entries/${entryId}/live`,
            { platform_urls: { [tiktokPlatformId]: url.trim() } },
            { onFinish: () => setSubmitting(false) },
        );
    }

    return (
        <form onSubmit={submit} className="space-y-3.5">
            <p className="text-sm leading-relaxed text-muted-foreground">
                TikTok has not shared a public link for this post yet. Paste the
                link to your TikTok video to mark your entry as live and release
                your payment.
            </p>

            {acceptedBid && Number(acceptedBid) > 0 && (
                <div className="flex items-center gap-2 rounded-xl bg-emerald-500/10 px-3 py-2 text-xs font-medium text-emerald-700 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                    <DollarSign className="size-3.5 shrink-0" />
                    <span>
                        Releases your{' '}
                        <strong className="tabular-nums">
                            {formatUsd(acceptedBid)}
                        </strong>{' '}
                        pitch payout automatically
                    </span>
                </div>
            )}

            <div className="space-y-1.5">
                <Label htmlFor="tiktok-post-url">TikTok video URL</Label>
                <div className="relative">
                    <Link2 className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        id="tiktok-post-url"
                        type="url"
                        value={url}
                        onChange={(e) => setUrl(e.target.value)}
                        placeholder="https://www.tiktok.com/@you/video/..."
                        className="pl-9"
                    />
                </div>
                <InputError
                    message={
                        errors?.[`platform_urls.${tiktokPlatformId}`] ??
                        errors?.platform_urls
                    }
                />
            </div>

            <Button
                type="submit"
                size="sm"
                disabled={submitting || url.trim() === ''}
                className="gap-2"
            >
                <Globe className="size-4" />
                {submitting
                    ? 'Submitting...'
                    : 'Mark as live & release payment'}
            </Button>
        </form>
    );
}
