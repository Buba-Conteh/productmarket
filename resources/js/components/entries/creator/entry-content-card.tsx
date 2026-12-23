import { Clock, FileVideo, Hash, Tag } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { Entry } from '@/types';

type Props = {
    entry: Entry;
};

function formatDuration(seconds: number): string {
    const mins = Math.floor(seconds / 60);
    const secs = seconds % 60;

    return mins > 0 ? `${mins}:${String(secs).padStart(2, '0')}` : `${secs}s`;
}

/**
 * Displays the creator's submitted video on a neutral portrait-friendly stage
 * alongside its caption, hashtags, duration, and content type.
 */
export function EntryContentCard({ entry }: Props) {
    return (
        <Card className="overflow-hidden rounded-2xl">
            <CardHeader className="pb-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <FileVideo className="size-4 text-muted-foreground" />
                        Submitted content
                    </CardTitle>
                    <div className="flex flex-wrap items-center gap-1.5">
                        {entry.video_duration_sec !== null && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground tabular-nums">
                                <Clock className="size-3" />
                                {formatDuration(entry.video_duration_sec)}
                            </span>
                        )}
                        {entry.content_type && (
                            <Badge
                                variant="secondary"
                                className="gap-1 font-normal"
                            >
                                <Tag className="size-3" />
                                {entry.content_type.name}
                            </Badge>
                        )}
                    </div>
                </div>
            </CardHeader>

            <CardContent className="space-y-4">
                {entry.video_full_url ? (
                    <div className="overflow-hidden rounded-xl bg-zinc-950 ring-1 ring-border/70">
                        <video
                            src={entry.video_full_url}
                            controls
                            className="mx-auto max-h-[460px] w-full object-contain"
                        />
                    </div>
                ) : (
                    <div className="flex h-40 items-center justify-center rounded-xl border border-dashed border-border bg-muted/30 text-sm text-muted-foreground">
                        No video uploaded yet
                    </div>
                )}

                {entry.caption && (
                    <div className="space-y-1">
                        <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Caption
                        </p>
                        <p className="text-sm leading-relaxed whitespace-pre-line text-foreground">
                            {entry.caption}
                        </p>
                    </div>
                )}

                {entry.tags && entry.tags.length > 0 && (
                    <div className="flex flex-wrap gap-1.5 pt-1">
                        {entry.tags.map((tag, index) => (
                            <span
                                key={`${tag}-${index}`}
                                className="inline-flex items-center gap-0.5 rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground"
                            >
                                <Hash className="size-3 opacity-60" />
                                {tag.replace(/^#/, '')}
                            </span>
                        ))}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
