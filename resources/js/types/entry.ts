import type { Campaign, ContentType, Platform } from './campaign';

export type EntryStatus =
    | 'draft'
    | 'pending_review'
    | 'approved'
    | 'rejected'
    | 'live'
    | 'won'
    | 'not_selected'
    | 'disqualified';

export type EntryType = 'contest' | 'ripple' | 'pitch';

export type TikTokPublishStatus =
    | 'pending'
    | 'processing'
    | 'published'
    | 'failed'
    | null;

export type TikTokPrivacyLevel =
    | 'PUBLIC_TO_EVERYONE'
    | 'MUTUAL_FOLLOW_FRIENDS'
    | 'FOLLOWER_OF_CREATOR'
    | 'SELF_ONLY';

export type TikTokCreatorInfo = {
    nickname: string;
    username: string;
    avatar_url: string | null;
    privacy_level_options: TikTokPrivacyLevel[];
    comment_disabled: boolean;
    duet_disabled: boolean;
    stitch_disabled: boolean;
    max_video_post_duration_sec: number;
    video_duration_sec: number | null;
};

export type TikTokPostPayload = {
    caption: string;
    privacy_level: TikTokPrivacyLevel;
    disable_comment: boolean;
    disable_duet: boolean;
    disable_stitch: boolean;
    brand_content_toggle: boolean;
    brand_organic_toggle: boolean;
    music_consent: true;
};

export type EntryPlatform = Platform & {
    pivot?: {
        posted_url: string | null;
        verified_view_count: number;
        comment_count: number;
        last_synced_at: string | null;
        tiktok_publish_id: string | null;
        publish_status: TikTokPublishStatus;
    };
};

export type EntryPitchDetail = {
    id: string;
    entry_id: string;
    proposed_bid: string;
    accepted_bid: string | null;
    pitch: string | null;
    bid_accepted_at: string | null;
};

export type EntryRippleEarning = {
    id: string;
    entry_id: string;
    milestone_number: number;
    views_at_milestone: number;
    amount: string;
    type: 'initial_fee' | 'milestone';
    triggered_at: string;
    payout_id: string | null;
};

export type EntryEditRequest = {
    id: string;
    entry_id: string;
    requested_by_user_id: string;
    notes: string;
    status: 'pending' | 'addressed' | 'dismissed';
    addressed_at: string | null;
    created_at: string;
    requested_by?: {
        id: string;
        name: string;
    };
};

export type EntryPayout = {
    id: string;
    entry_id: string;
    gross_amount: string;
    platform_fee: string;
    net_amount: string;
    payout_type: string;
    status: 'pending' | 'processing' | 'paid' | 'failed';
    paid_at: string | null;
    created_at: string;
};

export type CreatorProfile = {
    id: string;
    display_name: string;
    bio: string | null;
    total_earned: string;
    pending_earnings: string;
    user?: {
        id: string;
        name: string;
        avatar: string | null;
        social_accounts?: {
            id: string;
            handle: string;
            follower_count: number;
            avg_views: number | null;
            scopes: string[] | null;
            platform: { name: string; slug: string };
        }[];
    };
    niches?: { id: string; name: string }[];
};

export type Entry = {
    id: string;
    campaign_id: string;
    creator_profile_id: string;
    content_type_id: string | null;
    type: EntryType;
    video_url: string | null;
    video_full_url: string | null;
    video_duration_sec: number | null;
    caption: string | null;
    tags: string[];
    requirements_acknowledged: boolean;
    /** Creator agreed to hand video ownership to the brand. */
    usage_rights_accepted_at?: string | null;
    /** Ownership passed to the brand (deal completed). */
    rights_transferred_at?: string | null;
    status: EntryStatus;
    rejection_reason: string | null;
    approved_at: string | null;
    live_at: string | null;
    submitted_at: string | null;
    created_at: string;
    updated_at: string;
    campaign?: Campaign;
    creator?: CreatorProfile;
    content_type?: ContentType | null;
    platforms?: EntryPlatform[];
    pitch_details?: EntryPitchDetail | null;
    ripple_earnings?: EntryRippleEarning[];
    edit_requests?: EntryEditRequest[];
    payouts?: EntryPayout[];
};

export type EntryFormData = {
    save_draft: boolean;
    requirements_acknowledged: boolean;
    usage_rights_accepted: boolean;
    video_duration_sec: string;
    caption: string;
    tags: string[];
    content_type_id: string;
    platform_ids: string[];
    // Pitch-specific
    proposed_bid: string;
    pitch_text: string;
};
