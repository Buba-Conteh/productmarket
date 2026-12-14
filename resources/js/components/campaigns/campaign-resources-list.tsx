import { Download, FileText, ImageIcon, Paperclip, Video } from 'lucide-react';
import { formatFileSize } from '@/lib/campaign-format';
import type { CampaignResource } from '@/types';

type Props = {
    resources: CampaignResource[];
};

function resourceIcon(mimeType: string) {
    if (mimeType.startsWith('image/')) {
        return ImageIcon;
    }

    if (mimeType.startsWith('video/')) {
        return Video;
    }

    if (mimeType.includes('pdf') || mimeType.includes('document')) {
        return FileText;
    }

    return Paperclip;
}

/** Downloadable brand assets list shared by creator and brand campaign views. */
export function CampaignResourcesList({ resources }: Props) {
    if (resources.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-2 sm:grid-cols-2">
            {resources.map((resource) => {
                const Icon = resourceIcon(resource.mime_type);

                return (
                    <a
                        key={resource.id}
                        href={resource.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        download={resource.original_name}
                        className="group flex items-center justify-between gap-3 rounded-xl border bg-card px-3.5 py-2.5 text-sm transition-all hover:border-primary/40 hover:bg-accent/30"
                    >
                        <div className="flex min-w-0 items-center gap-2.5">
                            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground transition-colors group-hover:bg-primary/10 group-hover:text-primary">
                                <Icon className="size-4" />
                            </span>
                            <div className="min-w-0">
                                <p className="truncate text-sm font-medium text-foreground">
                                    {resource.original_name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {formatFileSize(resource.size)}
                                </p>
                            </div>
                        </div>
                        <Download className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-y-0.5 group-hover:text-primary" />
                    </a>
                );
            })}
        </div>
    );
}
