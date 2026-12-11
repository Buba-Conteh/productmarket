import { Link } from '@inertiajs/react';
import { Download, ExternalLink } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { campaignTypeLabel } from '@/lib/campaign-type';
import type { CampaignType } from '@/types';

export type OwnedVideo = {
    id: string;
    campaign_id: string;
    video_full_url: string | null;
    caption: string | null;
    rights_transferred_at: string;
    campaign: { id: string; title: string; type: CampaignType } | null;
    creator: { id: string; display_name: string } | null;
};

type Props = {
    video: OwnedVideo;
};

/** One owned video in the brand's content library: preview, source, download. */
export function OwnedVideoCard({ video }: Props) {
    return (
        <Card className="overflow-hidden">
            {video.video_full_url ? (
                <video
                    src={video.video_full_url}
                    controls
                    preload="metadata"
                    className="aspect-9/16 max-h-80 w-full bg-black object-contain"
                />
            ) : (
                <div className="flex aspect-9/16 max-h-80 w-full items-center justify-center bg-muted text-sm text-muted-foreground">
                    No preview
                </div>
            )}

            <CardContent className="space-y-3 pt-4">
                <div className="space-y-1">
                    <div className="flex items-center gap-2">
                        {video.campaign && (
                            <Badge variant="outline" className="capitalize">
                                {campaignTypeLabel(video.campaign.type)}
                            </Badge>
                        )}
                        <span className="text-xs text-muted-foreground">
                            Owned since{' '}
                            {new Date(
                                video.rights_transferred_at,
                            ).toLocaleDateString()}
                        </span>
                    </div>
                    <p className="line-clamp-1 text-sm font-medium">
                        {video.campaign?.title ?? 'Campaign'}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        by {video.creator?.display_name ?? 'Creator'}
                    </p>
                </div>

                {video.caption && (
                    <p className="line-clamp-2 text-xs text-muted-foreground">
                        {video.caption}
                    </p>
                )}

                <div className="flex gap-2">
                    <Button asChild size="sm" className="flex-1 gap-2">
                        <a href={`/content-library/${video.id}/download`}>
                            <Download className="size-4" />
                            Download
                        </a>
                    </Button>
                    <Button asChild size="sm" variant="outline">
                        <Link
                            href={`/campaigns/${video.campaign_id}/entries/${video.id}`}
                            aria-label="View entry"
                        >
                            <ExternalLink className="size-4" />
                        </Link>
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}
