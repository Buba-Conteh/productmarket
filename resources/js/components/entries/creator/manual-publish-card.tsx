import { router, usePage } from '@inertiajs/react';
import { DollarSign, Globe, Link2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatUsd } from '@/lib/format';
import type { Entry, EntryPlatform } from '@/types';

type Props = {
    entry: Entry;
    platforms: EntryPlatform[];
};

/**
 * Lets creators submit live post links for non-TikTok platforms (Instagram,
 * YouTube, etc.) and mark the entry as live.
 */
export function ManualPublishCard({ entry, platforms }: Props) {
    const errors =
        (usePage().props as { errors?: Record<string, string> }).errors ?? {};

    const [platformUrls, setPlatformUrls] = useState<Record<string, string>>(
        () =>
            Object.fromEntries(
                platforms.map((p) => [p.id, p.pivot?.posted_url ?? '']),
            ),
    );
    const [marking, setMarking] = useState(false);

    function markLive(e: FormEvent) {
        e.preventDefault();
        setMarking(true);

        router.post(
            `/entries/${entry.id}/live`,
            { platform_urls: platformUrls },
            { onFinish: () => setMarking(false) },
        );
    }

    const acceptedBid =
        entry.type === 'pitch' ? entry.pitch_details?.accepted_bid : null;

    return (
        <Card className="overflow-hidden rounded-2xl">
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <span className="flex size-7 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-600 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                        <Globe className="size-4" />
                    </span>
                    Submit live post links
                </CardTitle>
                <CardDescription>
                    Post your video on the required platform
                    {platforms.length > 1 ? 's' : ''}, then paste the link
                    {platforms.length > 1 ? 's' : ''} below to mark your entry
                    as live.
                </CardDescription>
            </CardHeader>

            <CardContent>
                <form onSubmit={markLive} className="space-y-4">
                    {acceptedBid && Number(acceptedBid) > 0 && (
                        <div className="flex items-center gap-2.5 rounded-xl bg-emerald-500/10 px-3.5 py-2.5 text-sm text-emerald-700 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                            <DollarSign className="size-4 shrink-0" />
                            <span>
                                Your payout of{' '}
                                <strong className="tabular-nums">
                                    {formatUsd(acceptedBid)}
                                </strong>{' '}
                                will be released automatically when you mark as
                                live.
                            </span>
                        </div>
                    )}

                    <div className="space-y-3">
                        {platforms.map((p) => (
                            <div key={p.id} className="space-y-1.5">
                                <Label htmlFor={`platform-url-${p.id}`}>
                                    {p.name} video URL
                                </Label>
                                <div className="relative">
                                    <Link2 className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        id={`platform-url-${p.id}`}
                                        type="url"
                                        value={platformUrls[p.id] ?? ''}
                                        onChange={(e) =>
                                            setPlatformUrls((prev) => ({
                                                ...prev,
                                                [p.id]: e.target.value,
                                            }))
                                        }
                                        placeholder={`https://${p.slug}.com/...`}
                                        className="pl-9"
                                    />
                                </div>
                                <InputError
                                    message={errors[`platform_urls.${p.id}`]}
                                />
                            </div>
                        ))}
                    </div>

                    <InputError message={errors.platform_urls} />

                    <Button type="submit" disabled={marking} className="gap-2">
                        <Globe className="size-4" />
                        {marking
                            ? 'Submitting...'
                            : entry.type === 'pitch'
                              ? 'Mark as live & release payment'
                              : 'Mark entry as live'}
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}
