import { Head, Link, router, usePage } from '@inertiajs/react';
import DOMPurify from 'dompurify';
import {
    AlertCircle,
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    ClipboardCheck,
    DollarSign,
    FileVideo,
    Globe,
    Hash,
    Plus,
    Save,
    Send,
    Upload,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { CampaignThumbnail } from '@/components/campaigns/campaign-thumbnail';
import { WizardStepper } from '@/components/campaigns/wizard-stepper';
import type { WizardStep } from '@/components/campaigns/wizard-stepper';
import { UsageRightsConsent } from '@/components/entries/usage-rights-consent';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useDirectUpload } from '@/hooks/use-direct-upload';
import type { UploadedFileRef } from '@/hooks/use-direct-upload';
import { formatFileSize } from '@/lib/campaign-format';
import { campaignTypeLabel } from '@/lib/campaign-type';
import { feePct, netAmount, takeHomeHeadline } from '@/lib/creator-pay';
import { formatUsd } from '@/lib/format';
import { cn } from '@/lib/utils';
import type {
    Campaign,
    ContentType,
    Entry,
    EntryFormData,
    Platform,
} from '@/types';

type Props = {
    campaign: Campaign;
    entry: Entry | null;
    platforms: Platform[];
    contentTypes: ContentType[];
    upload: {
        /** Bucket-backed host — the file goes straight to storage. */
        direct: boolean;
        maxBytes: number;
    };
};

const STEPS: readonly WizardStep[] = [
    { label: 'Brief & Rights', description: 'Confirm deliverables' },
    { label: 'Video & Caption', description: 'Upload your cut' },
    { label: 'Publishing', description: 'Platforms & bid' },
    { label: 'Review', description: 'Check & submit' },
];

function initialForm(
    entry: Entry | null,
    platforms: Platform[],
): EntryFormData {
    return {
        save_draft: false,
        requirements_acknowledged: entry?.requirements_acknowledged ?? false,
        usage_rights_accepted: Boolean(entry?.usage_rights_accepted_at),
        video_duration_sec: entry?.video_duration_sec?.toString() ?? '',
        caption: entry?.caption ?? '',
        tags: entry?.tags ?? [],
        content_type_id: entry?.content_type_id ?? '',
        // Drop platforms the product no longer runs on (e.g. YouTube on a
        // draft saved before the TikTok-only switch).
        platform_ids: (entry?.platforms ?? [])
            .map((p) => p.id)
            .filter((id) => platforms.some((p) => p.id === id)),
        proposed_bid: entry?.pitch_details?.proposed_bid ?? '',
        pitch_text: entry?.pitch_details?.pitch ?? '',
    };
}

export default function SubmitEntry({
    campaign,
    entry,
    platforms,
    contentTypes,
    upload,
}: Props) {
    const { props } = usePage();
    const flash = (props as { flash?: { success?: string; error?: string } })
        .flash;

    const [step, setStep] = useState(0);
    const [form, setForm] = useState<EntryFormData>(
        initialForm(entry, platforms),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);
    const [newTag, setNewTag] = useState('');

    // Video file state
    const [videoFile, setVideoFile] = useState<File | null>(null);
    const [videoPreview, setVideoPreview] = useState<string | null>(null);
    const [uploadedRef, setUploadedRef] = useState<UploadedFileRef | null>(
        null,
    );
    const videoInputRef = useRef<HTMLInputElement>(null);
    const directUpload = useDirectUpload();
    const maxVideoMb = Math.round(upload.maxBytes / (1024 * 1024));
    const existingVideoUrl = entry?.video_full_url ?? null;
    const pct = feePct(campaign);

    function update<K extends keyof EntryFormData>(
        key: K,
        value: EntryFormData[K],
    ) {
        setForm((prev) => ({ ...prev, [key]: value }));
        setErrors((prev) => {
            const next = { ...prev };
            delete next[key];

            return next;
        });
    }

    function togglePlatform(id: string) {
        const current = form.platform_ids;
        update(
            'platform_ids',
            current.includes(id)
                ? current.filter((v) => v !== id)
                : [...current, id],
        );
    }

    function addTag(value: string) {
        const trimmed = value.trim();

        if (!trimmed) {
            return;
        }

        if (!form.tags.includes(trimmed)) {
            update('tags', [...form.tags, trimmed]);
        }

        setNewTag('');
    }

    function removeTag(index: number) {
        const next = [...form.tags];
        next.splice(index, 1);
        update('tags', next);
    }

    function appendHashtagToCaption(rawTag: string) {
        const tag = rawTag.startsWith('#') ? rawTag : `#${rawTag}`;

        if (form.caption.includes(tag)) {
            return;
        }

        const separator =
            form.caption.length > 0 && !form.caption.endsWith(' ') ? ' ' : '';
        update('caption', `${form.caption}${separator}${tag}`);
    }

    function handleVideoChange(e: React.ChangeEvent<HTMLInputElement>) {
        const file = e.target.files?.[0] ?? null;

        if (!file) {
            return;
        }

        if (file.size > upload.maxBytes) {
            setErrors((prev) => ({
                ...prev,
                video: `File is too large (${formatFileSize(file.size)}). Maximum size is ${maxVideoMb} MB.`,
            }));

            return;
        }

        setVideoFile(file);
        setUploadedRef(null);
        setErrors((prev) => {
            const next = { ...prev };
            delete next.video;

            return next;
        });

        const url = URL.createObjectURL(file);
        setVideoPreview(url);
    }

    function removeVideo() {
        setVideoFile(null);
        setUploadedRef(null);

        if (videoPreview) {
            URL.revokeObjectURL(videoPreview);
        }

        setVideoPreview(null);

        if (videoInputRef.current) {
            videoInputRef.current.value = '';
        }
    }

    function buildFormData(
        isDraft: boolean,
        uploaded: UploadedFileRef | null,
    ): FormData {
        const data = new FormData();
        data.append('save_draft', isDraft ? '1' : '0');
        data.append(
            'requirements_acknowledged',
            form.requirements_acknowledged ? '1' : '0',
        );
        data.append(
            'usage_rights_accepted',
            form.usage_rights_accepted ? '1' : '0',
        );

        if (uploaded) {
            data.append('video_path', uploaded.path);
            data.append('video_signature', uploaded.signature);
        } else if (videoFile) {
            data.append('video', videoFile);
        } else if (entry?.video_url) {
            data.append('existing_video', entry.video_url);
        }

        if (form.video_duration_sec) {
            data.append('video_duration_sec', form.video_duration_sec);
        }

        if (form.caption) {
            data.append('caption', form.caption);
        }

        form.tags.forEach((t) => data.append('tags[]', t));

        if (form.content_type_id) {
            data.append('content_type_id', form.content_type_id);
        }

        form.platform_ids.forEach((id) => data.append('platform_ids[]', id));

        if (campaign.type === 'pitch') {
            if (form.proposed_bid) {
                data.append('proposed_bid', form.proposed_bid);
            }

            if (form.pitch_text) {
                data.append('pitch_text', form.pitch_text);
            }
        }

        return data;
    }

    const hasVideo = videoFile !== null || !!existingVideoUrl;

    function validateStep(): boolean {
        const errs: Record<string, string> = {};

        if (step === 0) {
            if (!form.requirements_acknowledged) {
                errs.requirements_acknowledged =
                    'You must acknowledge all requirements.';
            }

            if (campaign.ad_usage_rights && !form.usage_rights_accepted) {
                errs.usage_rights_accepted =
                    'This campaign requires you to accept the ad usage rights.';
            }
        }

        if (step === 1) {
            if (!hasVideo) {
                errs.video = 'A video file is required.';
            }
        }

        if (step === 2) {
            if (form.platform_ids.length === 0) {
                errs.platform_ids = 'Select at least one platform.';
            }

            if (
                campaign.type === 'pitch' &&
                (!form.proposed_bid || Number(form.proposed_bid) <= 0)
            ) {
                errs.proposed_bid = 'Bid amount is required.';
            }
        }

        setErrors(errs);

        return Object.keys(errs).length === 0;
    }

    function next() {
        if (validateStep()) {
            setStep((s) => Math.min(s + 1, STEPS.length - 1));
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

    function back() {
        setStep((s) => Math.max(s - 1, 0));
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    async function send(isDraft: boolean) {
        setSubmitting(true);

        let uploaded: UploadedFileRef | null = uploadedRef;

        if (videoFile && upload.direct && !uploaded) {
            try {
                uploaded = await directUpload.upload(videoFile);
                setUploadedRef(uploaded);
            } catch {
                setErrors({
                    video: 'The video upload failed. Check your connection and try again.',
                });
                setSubmitting(false);

                return;
            }
        }

        router.post(
            `/discover/${campaign.id}/entry`,
            buildFormData(isDraft, uploaded),
            {
                forceFormData: true,
                onError: (serverErrors) => {
                    setErrors(serverErrors);
                    setSubmitting(false);
                },
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function saveDraft() {
        void send(true);
    }

    function submitEntry() {
        if (!validateStep()) {
            return;
        }

        void send(false);
    }

    const allowedPlatforms = campaign.platforms
        ? platforms.filter((p) =>
              campaign.platforms!.some((cp) => cp.id === p.id),
          )
        : platforms;

    const allowedContentTypes = campaign.content_types?.length
        ? contentTypes.filter((ct) =>
              campaign.content_types!.some((cct) => cct.id === ct.id),
          )
        : contentTypes;

    const activeVideoSrc = videoPreview ?? existingVideoUrl;
    const paySummary = takeHomeHeadline(campaign);
    const selectedPlatformNames = allowedPlatforms
        .filter((p) => form.platform_ids.includes(p.id))
        .map((p) => p.name);

    return (
        <>
            <Head title={`Submit Entry — ${campaign.title}`} />

            <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-6 pb-24 sm:px-6">
                {/* Flash messages */}
                {flash?.success && (
                    <div className="flex items-center gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <CheckCircle2 className="size-4 shrink-0" />
                        {flash.success}
                    </div>
                )}
                {flash?.error && (
                    <div className="flex items-center gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300">
                        <AlertCircle className="size-4 shrink-0" />
                        {flash.error}
                    </div>
                )}

                <Button
                    variant="ghost"
                    size="sm"
                    asChild
                    className="-ml-2 gap-1.5"
                >
                    <Link href={`/discover/${campaign.id}`}>
                        <ArrowLeft className="size-4" />
                        Back to campaign
                    </Link>
                </Button>

                {/* Persistent Campaign Mini-Header */}
                <div className="flex items-center gap-4 rounded-2xl border bg-card p-3.5 shadow-xs sm:p-4">
                    <CampaignThumbnail
                        thumbnailUrl={campaign.thumbnail_url}
                        title={campaign.title}
                        type={campaign.type}
                        className="size-16 shrink-0 rounded-xl sm:h-16 sm:w-24"
                        initialClassName="text-lg font-bold text-white/30"
                    />
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge
                                variant="secondary"
                                className="text-[11px] capitalize"
                            >
                                {campaignTypeLabel(campaign.type)}
                            </Badge>
                            {campaign.brand && (
                                <span className="text-xs text-muted-foreground">
                                    by {campaign.brand.company_name}
                                </span>
                            )}
                        </div>
                        <h1 className="mt-1 truncate text-base font-semibold tracking-tight sm:text-lg">
                            {campaign.title}
                        </h1>
                        {paySummary && (
                            <p className="mt-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400">
                                {paySummary}
                            </p>
                        )}
                    </div>
                </div>

                {/* Connected stepper */}
                <div className="rounded-2xl border bg-card p-4 shadow-xs sm:px-6 sm:py-5">
                    <WizardStepper
                        steps={STEPS}
                        currentStep={step}
                        onStepClick={(i) => setStep(i)}
                    />
                </div>

                {/* Edit request callout if returning to revise */}
                {entry?.edit_requests &&
                    entry.edit_requests.some(
                        (er) => er.status === 'pending',
                    ) && (
                        <Card className="border-amber-300 bg-amber-50/70 dark:border-amber-900 dark:bg-amber-950/30">
                            <CardHeader className="pb-2">
                                <CardTitle className="text-sm font-semibold text-amber-800 dark:text-amber-300">
                                    Brand edit request
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-1">
                                {entry.edit_requests
                                    .filter((er) => er.status === 'pending')
                                    .map((er) => (
                                        <p
                                            key={er.id}
                                            className="text-sm text-amber-900 dark:text-amber-200"
                                        >
                                            {er.notes}
                                        </p>
                                    ))}
                            </CardContent>
                        </Card>
                    )}

                {/* Step 0 — Brief Acknowledgement */}
                {step === 0 && (
                    <div className="space-y-5">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <ClipboardCheck className="size-4 text-primary" />
                                    Campaign brief
                                </CardTitle>
                                <CardDescription>
                                    Double-check the brand's creative direction
                                    before uploading.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div
                                    className="prose prose-sm dark:prose-invert max-w-none leading-relaxed"
                                    dangerouslySetInnerHTML={{
                                        __html: DOMPurify.sanitize(
                                            campaign.brief,
                                        ),
                                    }}
                                />
                            </CardContent>
                        </Card>

                        {campaign.requirements &&
                            campaign.requirements.length > 0 && (
                                <Card>
                                    <CardHeader className="pb-3">
                                        <CardTitle className="text-base">
                                            Requirements checklist
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <ul className="space-y-2">
                                            {campaign.requirements.map(
                                                (req, i) => (
                                                    <li
                                                        key={i}
                                                        className="flex items-start gap-2.5 rounded-xl border bg-muted/25 px-3 py-2 text-sm"
                                                    >
                                                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                                        <span>{req}</span>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </CardContent>
                                </Card>
                            )}

                        <div className="space-y-3">
                            <label
                                className={cn(
                                    'flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition-colors',
                                    form.requirements_acknowledged
                                        ? 'border-primary bg-primary/[0.04]'
                                        : 'bg-card hover:border-primary/40',
                                )}
                            >
                                <Checkbox
                                    className="mt-0.5"
                                    checked={form.requirements_acknowledged}
                                    onCheckedChange={(checked) =>
                                        update(
                                            'requirements_acknowledged',
                                            checked === true,
                                        )
                                    }
                                />
                                <span className="text-sm">
                                    <span className="block font-medium">
                                        Requirements acknowledgement
                                    </span>
                                    <span className="text-muted-foreground">
                                        I have read the brief and my video meets
                                        all campaign requirements.
                                    </span>
                                </span>
                            </label>
                            {errors.requirements_acknowledged && (
                                <p className="text-xs text-destructive">
                                    {errors.requirements_acknowledged}
                                </p>
                            )}

                            {campaign.ad_usage_rights && (
                                <UsageRightsConsent
                                    checked={form.usage_rights_accepted}
                                    onChange={(v) =>
                                        update('usage_rights_accepted', v)
                                    }
                                    error={errors.usage_rights_accepted}
                                    locked={Boolean(
                                        entry?.usage_rights_accepted_at,
                                    )}
                                />
                            )}
                        </div>
                    </div>
                )}

                {/* Step 1 — Video Upload & Caption */}
                {step === 1 && (
                    <div className="space-y-6">
                        {campaign.type === 'pitch' && (
                            <div className="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200">
                                Your pitch video stays private on Trendnko while
                                the brand reviews your bid. You only post
                                publicly after they approve.
                            </div>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <FileVideo className="size-4 text-primary" />
                                    Your video cut
                                </CardTitle>
                                <CardDescription>
                                    Upload MP4, MOV, AVI, or WebM up to{' '}
                                    {maxVideoMb} MB. Vertical 9:16 works best
                                    for short-form platforms.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {/* Vertical-friendly video theatre */}
                                {activeVideoSrc && (
                                    <div className="space-y-3">
                                        <div className="flex justify-center overflow-hidden rounded-xl bg-zinc-950 p-2">
                                            <video
                                                src={activeVideoSrc}
                                                controls
                                                className="max-h-[420px] w-full rounded-lg object-contain"
                                            />
                                        </div>

                                        {videoFile ? (
                                            <div className="flex items-center justify-between rounded-xl border bg-muted/30 px-3.5 py-2.5 text-sm">
                                                <div className="min-w-0">
                                                    <p className="truncate font-medium">
                                                        {videoFile.name}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {formatFileSize(
                                                            videoFile.size,
                                                        )}
                                                    </p>
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={removeVideo}
                                                    disabled={submitting}
                                                    className="gap-1.5 text-muted-foreground hover:text-destructive"
                                                >
                                                    <X className="size-4" />
                                                    Replace
                                                </Button>
                                            </div>
                                        ) : (
                                            <p className="text-xs text-muted-foreground">
                                                Saved from your draft. Upload a
                                                new file below if you'd like to
                                                replace it.
                                            </p>
                                        )}

                                        {directUpload.progress !== null && (
                                            <div className="space-y-1.5">
                                                <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                                                    <div
                                                        className="h-full rounded-full bg-primary transition-all"
                                                        style={{
                                                            width: `${directUpload.progress}%`,
                                                        }}
                                                    />
                                                </div>
                                                <p className="text-xs font-medium text-muted-foreground tabular-nums">
                                                    Uploading —{' '}
                                                    {directUpload.progress}%
                                                </p>
                                            </div>
                                        )}
                                    </div>
                                )}

                                {!videoFile && (
                                    <div>
                                        <input
                                            ref={videoInputRef}
                                            type="file"
                                            accept="video/mp4,video/quicktime,video/avi,video/webm"
                                            className="sr-only"
                                            onChange={handleVideoChange}
                                        />
                                        <button
                                            type="button"
                                            onClick={() =>
                                                videoInputRef.current?.click()
                                            }
                                            className={cn(
                                                'flex w-full flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed bg-muted/20 px-6 py-10 text-center transition-colors hover:border-primary/50 hover:bg-primary/[0.03]',
                                                errors.video
                                                    ? 'border-destructive'
                                                    : 'border-border',
                                            )}
                                        >
                                            <span className="flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary">
                                                <Upload className="size-5" />
                                            </span>
                                            <p className="text-sm font-semibold text-foreground">
                                                {existingVideoUrl
                                                    ? 'Upload a replacement video'
                                                    : 'Choose your video file'}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                MP4, MOV, AVI, or WebM · max{' '}
                                                {maxVideoMb} MB
                                            </p>
                                        </button>
                                        {errors.video && (
                                            <p className="mt-1.5 text-xs text-destructive">
                                                {errors.video}
                                            </p>
                                        )}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Caption & metadata
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <div className="space-y-2">
                                    <div className="flex items-center justify-between">
                                        <Label htmlFor="caption">Caption</Label>
                                        <span className="text-xs text-muted-foreground tabular-nums">
                                            {form.caption.length} chars
                                        </span>
                                    </div>
                                    <Textarea
                                        id="caption"
                                        value={form.caption}
                                        onChange={(e) =>
                                            update('caption', e.target.value)
                                        }
                                        placeholder="Write the caption you plan to post with your video..."
                                        rows={4}
                                    />
                                    {campaign.required_hashtags &&
                                        campaign.required_hashtags.length >
                                            0 && (
                                            <div className="space-y-1.5 pt-1">
                                                <p className="text-[11px] font-medium text-muted-foreground">
                                                    Click to insert required
                                                    hashtags:
                                                </p>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {campaign.required_hashtags.map(
                                                        (h, i) => {
                                                            const clean =
                                                                h.replace(
                                                                    /^#/,
                                                                    '',
                                                                );
                                                            const included =
                                                                form.caption.includes(
                                                                    `#${clean}`,
                                                                );

                                                            return (
                                                                <button
                                                                    key={i}
                                                                    type="button"
                                                                    onClick={() =>
                                                                        appendHashtagToCaption(
                                                                            clean,
                                                                        )
                                                                    }
                                                                    className={cn(
                                                                        'inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-medium transition-colors',
                                                                        included
                                                                            ? 'border-emerald-300 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-400'
                                                                            : 'bg-muted/50 text-muted-foreground hover:border-primary/40 hover:text-foreground',
                                                                    )}
                                                                >
                                                                    <Hash className="size-3" />
                                                                    {clean}
                                                                </button>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="video_duration_sec">
                                            Duration (seconds)
                                        </Label>
                                        <Input
                                            id="video_duration_sec"
                                            type="number"
                                            min="1"
                                            value={form.video_duration_sec}
                                            onChange={(e) =>
                                                update(
                                                    'video_duration_sec',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="e.g., 30"
                                            className="tabular-nums"
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label>Tags</Label>
                                        <div className="flex gap-2">
                                            <Input
                                                value={newTag}
                                                onChange={(e) =>
                                                    setNewTag(e.target.value)
                                                }
                                                placeholder="Add a tag..."
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter') {
                                                        e.preventDefault();
                                                        addTag(newTag);
                                                    }
                                                }}
                                            />
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                size="sm"
                                                className="shrink-0 gap-1"
                                                onClick={() => addTag(newTag)}
                                            >
                                                <Plus className="size-3.5" />
                                                Add
                                            </Button>
                                        </div>
                                    </div>
                                </div>

                                {form.tags.length > 0 && (
                                    <div className="flex flex-wrap gap-1.5">
                                        {form.tags.map((t, i) => (
                                            <Badge
                                                key={i}
                                                variant="secondary"
                                                className="gap-1.5 rounded-full py-1 pr-2 pl-2.5"
                                            >
                                                {t}
                                                <button
                                                    type="button"
                                                    aria-label={`Remove ${t}`}
                                                    onClick={() => removeTag(i)}
                                                    className="text-muted-foreground hover:text-destructive"
                                                >
                                                    <X className="size-3" />
                                                </button>
                                            </Badge>
                                        ))}
                                    </div>
                                )}

                                {allowedContentTypes.length > 0 && (
                                    <div className="space-y-2">
                                        <Label>Content style</Label>
                                        <div className="flex flex-wrap gap-2">
                                            {allowedContentTypes.map((ct) => {
                                                const active =
                                                    form.content_type_id ===
                                                    ct.id;

                                                return (
                                                    <label
                                                        key={ct.id}
                                                        className={cn(
                                                            'cursor-pointer rounded-full border px-3.5 py-1.5 text-xs font-medium transition-colors',
                                                            active
                                                                ? 'border-primary bg-primary/10 text-primary'
                                                                : 'bg-card text-muted-foreground hover:border-primary/40 hover:text-foreground',
                                                        )}
                                                    >
                                                        <input
                                                            type="radio"
                                                            className="sr-only"
                                                            checked={active}
                                                            onChange={() =>
                                                                update(
                                                                    'content_type_id',
                                                                    ct.id,
                                                                )
                                                            }
                                                        />
                                                        {ct.name}
                                                    </label>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Step 2 — Publishing Details */}
                {step === 2 && (
                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Globe className="size-4 text-primary" />
                                    Where will you publish?
                                </CardTitle>
                                <CardDescription>
                                    Select the platform(s) you'll post this
                                    video on.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <div className="grid gap-2.5 sm:grid-cols-3">
                                    {allowedPlatforms.map((p) => {
                                        const selected =
                                            form.platform_ids.includes(p.id);

                                        return (
                                            <label
                                                key={p.id}
                                                className={cn(
                                                    'flex cursor-pointer items-center justify-between gap-2 rounded-xl border px-3.5 py-3 text-sm font-medium transition-all',
                                                    selected
                                                        ? 'border-primary bg-primary/5 text-foreground'
                                                        : 'bg-card text-muted-foreground hover:border-primary/40 hover:text-foreground',
                                                )}
                                            >
                                                <span className="flex items-center gap-2.5">
                                                    <Checkbox
                                                        checked={selected}
                                                        onCheckedChange={() =>
                                                            togglePlatform(p.id)
                                                        }
                                                    />
                                                    {p.name}
                                                </span>
                                                {selected && (
                                                    <CheckCircle2 className="size-4 text-primary" />
                                                )}
                                            </label>
                                        );
                                    })}
                                </div>
                                {errors.platform_ids && (
                                    <p className="text-xs text-destructive">
                                        {errors.platform_ids}
                                    </p>
                                )}
                            </CardContent>
                        </Card>

                        {/* Pitch-specific bid card with instant net payout */}
                        {campaign.type === 'pitch' && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <DollarSign className="size-4 text-primary" />
                                        Your pitch bid
                                    </CardTitle>
                                    {campaign.pitch_details && (
                                        <CardDescription>
                                            Suggested range:{' '}
                                            {campaign.pitch_details.min_bid
                                                ? formatUsd(
                                                      campaign.pitch_details
                                                          .min_bid,
                                                  )
                                                : 'No min'}{' '}
                                            –{' '}
                                            {campaign.pitch_details.max_bid
                                                ? formatUsd(
                                                      campaign.pitch_details
                                                          .max_bid,
                                                  )
                                                : 'No max'}
                                        </CardDescription>
                                    )}
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="proposed_bid">
                                            Proposed bid ($){' '}
                                            <span className="text-destructive">
                                                *
                                            </span>
                                        </Label>
                                        <div className="relative max-w-xs">
                                            <DollarSign className="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted-foreground" />
                                            <Input
                                                id="proposed_bid"
                                                type="number"
                                                min="1"
                                                value={form.proposed_bid}
                                                onChange={(e) =>
                                                    update(
                                                        'proposed_bid',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="100"
                                                className="pl-8 tabular-nums"
                                            />
                                        </div>
                                        {errors.proposed_bid && (
                                            <p className="text-xs text-destructive">
                                                {errors.proposed_bid}
                                            </p>
                                        )}
                                        {Number(form.proposed_bid) > 0 && (
                                            <p className="text-xs text-muted-foreground">
                                                You'll take home{' '}
                                                <span className="font-semibold text-emerald-700 dark:text-emerald-400">
                                                    {formatUsd(
                                                        netAmount(
                                                            form.proposed_bid,
                                                            pct,
                                                        ),
                                                    )}
                                                </span>{' '}
                                                after the {pct}% platform fee.
                                            </p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="pitch_text">
                                            Note to the brand{' '}
                                            <span className="text-xs font-normal text-muted-foreground">
                                                (optional)
                                            </span>
                                        </Label>
                                        <Textarea
                                            id="pitch_text"
                                            value={form.pitch_text}
                                            onChange={(e) =>
                                                update(
                                                    'pitch_text',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Share any extra context about your audience or posting plan..."
                                            rows={3}
                                        />
                                    </div>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                )}

                {/* Step 3 — Review & Submit */}
                {step === 3 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Send className="size-4 text-primary" />
                                Ready to submit?
                            </CardTitle>
                            <CardDescription>
                                Review your entry details before sending to{' '}
                                {campaign.brand?.company_name ?? 'the brand'}.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-6 md:grid-cols-12">
                            {activeVideoSrc && (
                                <div className="flex justify-center overflow-hidden rounded-xl bg-zinc-950 p-1.5 md:col-span-5">
                                    <video
                                        src={activeVideoSrc}
                                        controls
                                        className="max-h-72 w-full rounded-lg object-contain"
                                    />
                                </div>
                            )}

                            <div
                                className={cn(
                                    'space-y-3 text-sm',
                                    activeVideoSrc
                                        ? 'md:col-span-7'
                                        : 'md:col-span-12',
                                )}
                            >
                                <div className="flex justify-between gap-4 border-b pb-2.5">
                                    <span className="text-muted-foreground">
                                        Campaign
                                    </span>
                                    <span className="text-right font-medium">
                                        {campaign.title}
                                    </span>
                                </div>
                                <div className="flex justify-between gap-4 border-b pb-2.5">
                                    <span className="text-muted-foreground">
                                        Video file
                                    </span>
                                    <span className="max-w-[220px] truncate text-right font-medium">
                                        {videoFile
                                            ? videoFile.name
                                            : existingVideoUrl
                                              ? 'Saved draft video'
                                              : '—'}
                                    </span>
                                </div>
                                <div className="flex justify-between gap-4 border-b pb-2.5">
                                    <span className="text-muted-foreground">
                                        Platforms
                                    </span>
                                    <span className="text-right font-medium">
                                        {selectedPlatformNames.join(', ') ||
                                            '—'}
                                    </span>
                                </div>
                                {campaign.type === 'pitch' &&
                                    form.proposed_bid && (
                                        <div className="flex justify-between gap-4 border-b pb-2.5">
                                            <span className="text-muted-foreground">
                                                Bid (your take-home)
                                            </span>
                                            <span className="text-right font-semibold text-emerald-600 tabular-nums dark:text-emerald-400">
                                                {formatUsd(form.proposed_bid)} (
                                                {formatUsd(
                                                    netAmount(
                                                        form.proposed_bid,
                                                        pct,
                                                    ),
                                                )}{' '}
                                                net)
                                            </span>
                                        </div>
                                    )}
                                {form.caption && (
                                    <div className="space-y-1 border-b pb-2.5">
                                        <span className="text-xs text-muted-foreground">
                                            Caption
                                        </span>
                                        <p className="line-clamp-3 text-xs leading-relaxed text-foreground">
                                            {form.caption}
                                        </p>
                                    </div>
                                )}
                                {form.tags.length > 0 && (
                                    <div className="flex flex-wrap gap-1.5 pt-1">
                                        {form.tags.map((t, i) => (
                                            <Badge
                                                key={i}
                                                variant="secondary"
                                                className="text-xs"
                                            >
                                                {t}
                                            </Badge>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Sticky bottom footer */}
                <div className="sticky bottom-4 z-20 rounded-2xl border bg-background/95 px-4 py-3 shadow-md backdrop-blur-md">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={back}
                                disabled={step === 0}
                                className="gap-2"
                            >
                                <ArrowLeft className="size-4" />
                                Back
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={saveDraft}
                                disabled={submitting}
                                className="gap-1.5 text-muted-foreground"
                            >
                                <Save className="size-3.5" />
                                Save draft
                            </Button>
                        </div>

                        {step < STEPS.length - 1 ? (
                            <Button
                                type="button"
                                onClick={next}
                                className="gap-2"
                            >
                                Continue
                                <ArrowRight className="size-4" />
                            </Button>
                        ) : (
                            <Button
                                type="button"
                                onClick={submitEntry}
                                disabled={submitting}
                                className="gap-2"
                            >
                                <Send className="size-4" />
                                {submitting ? 'Submitting...' : 'Submit entry'}
                            </Button>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

SubmitEntry.layout = {
    breadcrumbs: [
        { title: 'Discover', href: '/discover' },
        { title: 'Submit Entry', href: '#' },
    ],
};
