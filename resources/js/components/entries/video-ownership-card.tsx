import { Link } from '@inertiajs/react';
import { Clock, Download, Library, ShieldCheck } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { Campaign, Entry } from '@/types';

type Props = {
    campaign: Campaign;
    entry: Entry;
};

/**
 * Brand-side ownership status for an entry's video: owned (download), pending
 * until the creator is paid, or not covered (entered before rights were on).
 */
export function VideoOwnershipCard({ campaign, entry }: Props) {
    if (!campaign.ad_usage_rights && !entry.rights_transferred_at) {
        return null;
    }

    return (
        <Card>
            <CardHeader className="pb-3">
                <CardTitle className="text-base">Video ownership</CardTitle>
            </CardHeader>
            <CardContent className="space-y-3 text-sm">
                {entry.rights_transferred_at ? (
                    <>
                        <p className="flex items-center gap-2 font-medium text-emerald-600">
                            <ShieldCheck className="size-4" />
                            You own this video
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Download it and post it on your own channels or run
                            it as an ad.
                        </p>
                        {entry.video_url && (
                            <Button asChild className="w-full gap-2">
                                <a
                                    href={`/content-library/${entry.id}/download`}
                                >
                                    <Download className="size-4" />
                                    Download video
                                </a>
                            </Button>
                        )}
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className="w-full gap-2"
                        >
                            <Link href="/content-library">
                                <Library className="size-4" />
                                Content library
                            </Link>
                        </Button>
                    </>
                ) : entry.usage_rights_accepted_at ? (
                    <p className="flex items-start gap-2 text-muted-foreground">
                        <Clock className="mt-0.5 size-4 shrink-0" />
                        The creator accepted ad usage rights. The video becomes
                        yours to download once they are paid for this entry.
                    </p>
                ) : (
                    <p className="text-muted-foreground">
                        This entry was submitted before ad usage rights were
                        turned on, so it isn&apos;t covered.
                    </p>
                )}
            </CardContent>
        </Card>
    );
}
