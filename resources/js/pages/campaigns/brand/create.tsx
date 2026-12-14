import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Save } from 'lucide-react';
import { useRef, useState } from 'react';
import { CampaignLivePreview } from '@/components/campaigns/campaign-live-preview';
import { CampaignBriefStep } from '@/components/campaigns/wizard/campaign-brief-step';
import { CampaignDetailsStep } from '@/components/campaigns/wizard/campaign-details-step';
import { CampaignSettingsStep } from '@/components/campaigns/wizard/campaign-settings-step';
import { CampaignTypeStep } from '@/components/campaigns/wizard/campaign-type-step';
import { WizardStepper } from '@/components/campaigns/wizard-stepper';
import type { WizardStep } from '@/components/campaigns/wizard-stepper';
import { Button } from '@/components/ui/button';
import { useProductPolicyForm } from '@/hooks/use-product-policy-form';
import { appendProductPolicy } from '@/lib/product-fulfillment';
import type { CampaignFormData, ContentType, Platform } from '@/types';

type Props = {
    platforms: Platform[];
    contentTypes: ContentType[];
    productFulfillmentEnabled?: boolean;
};

const STEPS: readonly WizardStep[] = [
    { label: 'Format', description: 'Contest, Ripple, or Pitch' },
    { label: 'Details & Budget', description: 'Title, timeline & pay' },
    { label: 'Brief & Assets', description: 'Cover, checklist & files' },
    { label: 'Settings', description: 'Platforms, rights & shipping' },
];

const initialFormData: CampaignFormData = {
    type: 'contest',
    title: '',
    brief: '',
    requirements: [],
    required_hashtags: [],
    target_regions: [],
    inspiration_links: [],
    deadline: '',
    max_creators: '',
    platform_ids: [],
    content_type_ids: [],
    ai_brief_used: false,
    ad_usage_rights: false,
    prize_amount: '',
    runner_up_prize: '',
    initial_fee: '',
    rpm_rate: '',
    milestone_interval: '100000',
    max_payout_per_creator: '',
    total_budget: '',
    product_name: '',
    product_description: '',
    product_url: '',
    budget_cap: '',
    min_bid: '',
    max_bid: '',
};

export default function CreateCampaign({
    platforms,
    contentTypes,
    productFulfillmentEnabled = false,
}: Props) {
    const { productPolicy, updateProductPolicy } = useProductPolicyForm();
    const [step, setStep] = useState(0);
    const [form, setForm] = useState<CampaignFormData>(initialFormData);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);

    const [thumbnailFile, setThumbnailFile] = useState<File | null>(null);
    const [thumbnailPreview, setThumbnailPreview] = useState<string | null>(
        null,
    );
    const [resourceFiles, setResourceFiles] = useState<File[]>([]);

    const thumbnailInputRef = useRef<HTMLInputElement>(null);
    const resourceInputRef = useRef<HTMLInputElement>(null);

    function update<K extends keyof CampaignFormData>(
        key: K,
        value: CampaignFormData[K],
    ) {
        setForm((prev) => ({ ...prev, [key]: value }));
        setErrors((prev) => {
            const next = { ...prev };
            delete next[key];

            return next;
        });
    }

    function toggleArrayItem(
        key: 'platform_ids' | 'content_type_ids',
        id: string,
    ) {
        const current = form[key] as string[];
        update(
            key,
            current.includes(id)
                ? current.filter((v) => v !== id)
                : [...current, id],
        );
    }

    function addToList(
        key: 'requirements' | 'required_hashtags' | 'inspiration_links',
        value: string,
    ) {
        const trimmed = value.trim();

        if (!trimmed) {
            return;
        }

        const current = form[key] as string[];

        if (!current.includes(trimmed)) {
            update(key, [...current, trimmed]);
        }
    }

    function removeFromList(
        key: 'requirements' | 'required_hashtags' | 'inspiration_links',
        index: number,
    ) {
        const current = [...(form[key] as string[])];
        current.splice(index, 1);
        update(key, current);
    }

    function handleThumbnailChange(e: React.ChangeEvent<HTMLInputElement>) {
        const file = e.target.files?.[0] ?? null;
        setThumbnailFile(file);

        if (file) {
            const reader = new FileReader();
            reader.onload = (ev) =>
                setThumbnailPreview(ev.target?.result as string);
            reader.readAsDataURL(file);
        } else {
            setThumbnailPreview(null);
        }
    }

    function removeThumbnail() {
        setThumbnailFile(null);
        setThumbnailPreview(null);

        if (thumbnailInputRef.current) {
            thumbnailInputRef.current.value = '';
        }
    }

    function handleResourceChange(e: React.ChangeEvent<HTMLInputElement>) {
        const files = Array.from(e.target.files ?? []);
        setResourceFiles((prev) => [...prev, ...files].slice(0, 10));

        if (resourceInputRef.current) {
            resourceInputRef.current.value = '';
        }
    }

    function removeResource(index: number) {
        setResourceFiles((prev) => prev.filter((_, i) => i !== index));
    }

    function validateStep(): boolean {
        const errs: Record<string, string> = {};

        if (step === 1) {
            if (!form.title.trim()) {
                errs.title = 'Title is required.';
            }

            if (
                form.type === 'contest' &&
                (!form.prize_amount || Number(form.prize_amount) <= 0)
            ) {
                errs.prize_amount = 'Prize amount is required.';
            }

            if (form.type === 'ripple') {
                if (!form.initial_fee || Number(form.initial_fee) <= 0) {
                    errs.initial_fee = 'Initial fee is required.';
                }

                if (!form.rpm_rate || Number(form.rpm_rate) <= 0) {
                    errs.rpm_rate = 'RPM rate is required.';
                }

                if (!form.total_budget || Number(form.total_budget) <= 0) {
                    errs.total_budget = 'Total budget is required.';
                }
            }

            if (form.type === 'pitch' && !form.product_name.trim()) {
                errs.product_name = 'Product name is required.';
            }
        }

        if (step === 2) {
            if (!form.brief.trim()) {
                errs.brief = 'Brief is required.';
            }
        }

        if (step === 3) {
            if (form.platform_ids.length === 0) {
                errs.platform_ids = 'Select at least one platform.';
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

    function submit() {
        if (!validateStep()) {
            return;
        }

        setSubmitting(true);

        const data = new FormData();

        const scalarFields: (keyof CampaignFormData)[] = [
            'type',
            'title',
            'brief',
            'deadline',
            'max_creators',
            'ai_brief_used',
            'ad_usage_rights',
            'prize_amount',
            'runner_up_prize',
            'initial_fee',
            'rpm_rate',
            'milestone_interval',
            'max_payout_per_creator',
            'total_budget',
            'product_name',
            'product_description',
            'product_url',
            'budget_cap',
            'min_bid',
            'max_bid',
        ];

        for (const field of scalarFields) {
            const val = form[field];

            if (val !== '' && val !== null && val !== undefined) {
                data.append(
                    field,
                    typeof val === 'boolean' ? (val ? '1' : '0') : String(val),
                );
            }
        }

        form.requirements.forEach((v) => data.append('requirements[]', v));
        form.required_hashtags.forEach((v) =>
            data.append('required_hashtags[]', v),
        );
        form.target_regions.forEach((v) => data.append('target_regions[]', v));
        form.inspiration_links.forEach((v) =>
            data.append('inspiration_links[]', v),
        );
        form.platform_ids.forEach((v) => data.append('platform_ids[]', v));
        form.content_type_ids.forEach((v) =>
            data.append('content_type_ids[]', v),
        );

        if (thumbnailFile) {
            data.append('thumbnail', thumbnailFile);
        }

        resourceFiles.forEach((file) => data.append('resources[]', file));

        if (productFulfillmentEnabled) {
            appendProductPolicy(data, productPolicy);
        }

        router.post('/campaigns', data, {
            forceFormData: true,
            onError: (serverErrors) => {
                setErrors(serverErrors);
                setSubmitting(false);
            },
            onFinish: () => setSubmitting(false),
        });
    }

    return (
        <>
            <Head title="Create Campaign" />

            <div className="mx-auto max-w-6xl space-y-6 px-4 py-6 pb-24 sm:px-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div className="space-y-1">
                        <Button
                            variant="ghost"
                            size="sm"
                            asChild
                            className="mb-1 -ml-2 gap-1.5"
                        >
                            <Link href="/campaigns">
                                <ArrowLeft className="size-4" />
                                All campaigns
                            </Link>
                        </Button>
                        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                            Create a campaign
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Build your creator brief step by step. Your campaign
                            saves as a draft until you publish.
                        </p>
                    </div>
                </div>

                {/* Progress stepper */}
                <div className="rounded-2xl border bg-card p-4 shadow-xs sm:px-6 sm:py-5">
                    <WizardStepper
                        steps={STEPS}
                        currentStep={step}
                        onStepClick={(i) => setStep(i)}
                    />
                </div>

                {/* 2-column studio layout: Form + Live Creator Preview */}
                <div className="grid gap-6 xl:grid-cols-12">
                    <div className="space-y-6 xl:col-span-8">
                        {step === 0 && (
                            <CampaignTypeStep
                                value={form.type}
                                onChange={(type) => update('type', type)}
                            />
                        )}

                        {step === 1 && (
                            <CampaignDetailsStep
                                form={form}
                                errors={errors}
                                onChange={update}
                            />
                        )}

                        {step === 2 && (
                            <CampaignBriefStep
                                form={form}
                                errors={errors}
                                thumbnailPreview={thumbnailPreview}
                                resourceFiles={resourceFiles}
                                thumbnailInputRef={thumbnailInputRef}
                                resourceInputRef={resourceInputRef}
                                onChange={update}
                                onAddListItem={addToList}
                                onRemoveListItem={removeFromList}
                                onThumbnailChange={handleThumbnailChange}
                                onRemoveThumbnail={removeThumbnail}
                                onResourceChange={handleResourceChange}
                                onRemoveResource={removeResource}
                            />
                        )}

                        {step === 3 && (
                            <CampaignSettingsStep
                                form={form}
                                errors={errors}
                                platforms={platforms}
                                contentTypes={contentTypes}
                                productFulfillmentEnabled={
                                    productFulfillmentEnabled
                                }
                                productPolicy={productPolicy}
                                onUpdateProductPolicy={updateProductPolicy}
                                onToggleArrayItem={toggleArrayItem}
                                onChange={update}
                            />
                        )}
                    </div>

                    {/* Sticky live preview on wide screens */}
                    <aside className="xl:col-span-4">
                        <div className="xl:sticky xl:top-6">
                            <CampaignLivePreview
                                form={form}
                                thumbnailPreview={thumbnailPreview}
                                platforms={platforms}
                                hasFreeProduct={Boolean(
                                    productFulfillmentEnabled &&
                                    productPolicy.enabled,
                                )}
                            />
                        </div>
                    </aside>
                </div>

                {/* Sticky bottom action bar */}
                <div className="sticky bottom-4 z-20 rounded-2xl border bg-background/95 px-4 py-3 shadow-md backdrop-blur-md">
                    <div className="flex items-center justify-between gap-4">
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

                        <span className="hidden text-xs font-medium text-muted-foreground sm:inline">
                            Step {step + 1} of {STEPS.length} ·{' '}
                            {STEPS[step]?.label}
                        </span>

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
                                onClick={submit}
                                disabled={submitting}
                                className="gap-2"
                            >
                                <Save className="size-4" />
                                {submitting
                                    ? 'Saving draft...'
                                    : 'Save as draft'}
                            </Button>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

CreateCampaign.layout = {
    breadcrumbs: [
        { title: 'Campaigns', href: '/campaigns' },
        { title: 'Create', href: '/campaigns/create' },
    ],
};
