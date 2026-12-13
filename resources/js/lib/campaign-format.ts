import type { Campaign, CampaignFormData } from '@/types';

export type DeadlineMeta = {
    label: string;
    shortLabel: string;
    urgent: boolean;
    ended: boolean;
};

/** Strip HTML tags from a rich-text brief for card previews. */
export function stripHtml(html: string): string {
    return html
        .replace(/<[^>]*>/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

export function formatDateShort(date: string | null | undefined): string {
    if (!date) {
        return 'No deadline';
    }

    return new Date(date).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
    });
}

export function formatDateLong(date: string | null | undefined): string {
    if (!date) {
        return '—';
    }

    return new Date(date).toLocaleDateString('en-US', {
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });
}

/**
 * Human-friendly deadline countdown so creators immediately feel urgency
 * ("3d left", "Ends today") instead of doing date math on "Dec 18".
 */
export function formatDeadlineMeta(
    date: string | null | undefined,
): DeadlineMeta {
    if (!date) {
        return {
            label: 'Open deadline',
            shortLabel: 'Open',
            urgent: false,
            ended: false,
        };
    }

    const target = new Date(date);
    const diffMs = target.getTime() - Date.now();
    const diffDays = Math.ceil(diffMs / (1000 * 60 * 60 * 24));

    if (diffDays < 0) {
        return {
            label: `Ended ${formatDateShort(date)}`,
            shortLabel: 'Ended',
            urgent: false,
            ended: true,
        };
    }

    if (diffDays === 0) {
        return {
            label: 'Ends today',
            shortLabel: 'Today',
            urgent: true,
            ended: false,
        };
    }

    if (diffDays <= 5) {
        return {
            label: `Ends in ${diffDays} ${diffDays === 1 ? 'day' : 'days'}`,
            shortLabel: `${diffDays}d left`,
            urgent: true,
            ended: false,
        };
    }

    return {
        label: `Ends ${formatDateShort(date)}`,
        shortLabel: `${diffDays}d left`,
        urgent: false,
        ended: false,
    };
}

export function formatUsdCompact(
    value: string | number | null | undefined,
): string {
    const num = Number(value ?? 0);

    if (!Number.isFinite(num)) {
        return '$0';
    }

    return `$${num.toLocaleString('en-US', {
        minimumFractionDigits: num % 1 === 0 ? 0 : 2,
        maximumFractionDigits: 2,
    })}`;
}

/** Brand-side headline amount for a campaign (gross prize / budget / cap). */
export function campaignBudgetSummary(campaign: Campaign): {
    amount: string;
    caption: string;
} {
    switch (campaign.type) {
        case 'contest': {
            const prize = Number(campaign.contest_details?.prize_amount ?? 0);
            const runnerUp = Number(
                campaign.contest_details?.runner_up_prize ?? 0,
            );

            if (prize <= 0) {
                return { amount: '—', caption: 'grand prize' };
            }

            if (runnerUp > 0) {
                return {
                    amount: formatUsdCompact(prize + runnerUp),
                    caption: `${formatUsdCompact(prize)} grand + ${formatUsdCompact(runnerUp)} runner-up`,
                };
            }

            return {
                amount: formatUsdCompact(prize),
                caption: 'grand prize',
            };
        }

        case 'ripple': {
            const budget = campaign.ripple_details?.total_budget;
            const rpm = campaign.ripple_details?.rpm_rate;

            return {
                amount: budget ? formatUsdCompact(budget) : '—',
                caption: rpm
                    ? `${formatUsdCompact(rpm)} / 1K views`
                    : 'total budget',
            };
        }

        case 'pitch': {
            const cap = campaign.pitch_details?.budget_cap;
            const maxBid = campaign.pitch_details?.max_bid;

            if (cap) {
                return {
                    amount: formatUsdCompact(cap),
                    caption: 'budget cap',
                };
            }

            if (maxBid) {
                return {
                    amount: `Up to ${formatUsdCompact(maxBid)}`,
                    caption: 'per pitch',
                };
            }

            return {
                amount: 'Open bids',
                caption: 'creator-proposed',
            };
        }

        default:
            return { amount: '—', caption: '' };
    }
}

/** Estimate the escrow deposit required on publish for the create wizard. */
export function estimateEscrowDeposit(form: CampaignFormData): number {
    switch (form.type) {
        case 'contest':
            return (
                Number(form.prize_amount || 0) +
                Number(form.runner_up_prize || 0)
            );
        case 'ripple':
            return Number(form.total_budget || 0);
        case 'pitch':
            return Number(form.budget_cap || form.max_bid || 0);
        default:
            return 0;
    }
}

export function getYoutubeThumbnail(url: string): string | null {
    try {
        const parsed = new URL(url);
        let videoId: string | null = null;

        if (
            parsed.hostname === 'www.youtube.com' ||
            parsed.hostname === 'youtube.com'
        ) {
            if (parsed.pathname === '/watch') {
                videoId = parsed.searchParams.get('v');
            } else if (parsed.pathname.startsWith('/embed/')) {
                videoId = parsed.pathname.split('/embed/')[1].split('/')[0];
            } else if (parsed.pathname.startsWith('/shorts/')) {
                videoId = parsed.pathname.split('/shorts/')[1].split('/')[0];
            }
        } else if (parsed.hostname === 'youtu.be') {
            videoId = parsed.pathname.slice(1).split('/')[0];
        }

        if (videoId) {
            return `https://img.youtube.com/vi/${videoId}/hqdefault.jpg`;
        }
    } catch {
        // Invalid URL
    }

    return null;
}

export function formatFileSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function hostnameFromUrl(url: string): string {
    try {
        return new URL(url).hostname.replace(/^www\./, '');
    } catch {
        return url;
    }
}
