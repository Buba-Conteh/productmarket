import { ExternalLink, Link2, Play } from 'lucide-react';
import { getYoutubeThumbnail, hostnameFromUrl } from '@/lib/campaign-format';

type Props = {
    links: string[];
};

/** Grid of campaign inspiration reference links with YouTube thumbnail previews. */
export function CampaignInspirationGrid({ links }: Props) {
    if (links.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-3 sm:grid-cols-2">
            {links.map((link, i) => {
                const thumb = getYoutubeThumbnail(link);
                const host = hostnameFromUrl(link);

                return (
                    <a
                        key={i}
                        href={link}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="group overflow-hidden rounded-xl border bg-card transition-all hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-sm"
                    >
                        <div className="relative h-28 w-full overflow-hidden bg-muted/40">
                            {thumb ? (
                                <>
                                    <img
                                        src={thumb}
                                        alt=""
                                        className="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                                    />
                                    <div className="absolute inset-0 flex items-center justify-center bg-black/20 transition-colors group-hover:bg-black/30">
                                        <span className="flex size-9 items-center justify-center rounded-full bg-black/70 text-white shadow">
                                            <Play className="ml-0.5 size-4 fill-current" />
                                        </span>
                                    </div>
                                </>
                            ) : (
                                <div className="flex h-full w-full flex-col items-center justify-center gap-1.5 text-muted-foreground/60">
                                    <Link2 className="size-6" />
                                    <span className="text-[11px] font-medium">
                                        {host}
                                    </span>
                                </div>
                            )}
                        </div>
                        <div className="flex items-center justify-between gap-2 px-3 py-2 text-xs">
                            <span className="truncate font-medium text-foreground/85 group-hover:text-primary">
                                {host}
                            </span>
                            <ExternalLink className="size-3.5 shrink-0 text-muted-foreground transition-colors group-hover:text-primary" />
                        </div>
                    </a>
                );
            })}
        </div>
    );
}
