import type {
    CampaignProductPolicy,
    LateStage,
    ProductFulfillment,
    ProductPolicyFormData,
    ProductProblemType,
} from '@/types';

export const PROBLEM_TYPE_LABELS: Record<ProductProblemType, string> = {
    delayed: 'Delayed',
    lost: 'Lost in transit',
    damaged: 'Arrived damaged',
    wrong_item: 'Wrong item',
};

const EVENT_LABELS: Record<string, string> = {
    requested: 'Product requested',
    approved: 'Request approved',
    rejected: 'Request declined',
    address_confirmed: 'Delivery address confirmed',
    address_updated: 'Delivery address updated',
    shipped: 'Product shipped',
    tracking_updated: 'Tracking updated',
    received: 'Product received',
    problem_reported: 'Problem reported',
    problem_resolved: 'Problem resolved',
    content_accepted: 'Content accepted',
    content_auto_accepted: 'Content accepted automatically',
    late: 'Deadline missed',
    expired: 'Request expired',
    cancelled: 'Cancelled',
    deadline_extended: 'Deadline extended',
};

export const LATE_STAGE_LABELS: Record<LateStage, string> = {
    shipping: 'Shipping late',
    delivery: 'Delivery late',
    content: 'Content late',
};

export function fulfillmentEventLabel(event: string): string {
    return EVENT_LABELS[event] ?? event.replace(/_/g, ' ');
}

export type FulfillmentTone =
    | 'neutral'
    | 'waiting'
    | 'active'
    | 'done'
    | 'problem';

export const FULFILLMENT_TONE_STYLES: Record<FulfillmentTone, string> = {
    neutral: 'bg-muted text-muted-foreground ring-border',
    waiting:
        'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-400',
    active: 'bg-blue-500/10 text-blue-700 ring-blue-500/20 dark:text-blue-400',
    done: 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-400',
    problem: 'bg-rose-500/10 text-rose-700 ring-rose-500/20 dark:text-rose-400',
};

/** One human label for where an arrangement stands, with a colour tone. */
export function fulfillmentStage(
    f: Pick<
        ProductFulfillment,
        | 'status'
        | 'shipment_status'
        | 'problem_reported_at'
        | 'content_approved_at'
        | 'entry'
        | 'late_reason'
    >,
): { label: string; tone: FulfillmentTone } {
    if (f.status === 'requested') {
        return { label: 'Awaiting approval', tone: 'waiting' };
    }

    if (f.status === 'rejected') {
        return { label: 'Declined', tone: 'neutral' };
    }

    if (f.status === 'cancelled') {
        return { label: 'Cancelled', tone: 'neutral' };
    }

    if (f.status === 'expired') {
        return { label: 'Expired', tone: 'neutral' };
    }

    if (f.content_approved_at) {
        return { label: 'Content accepted', tone: 'done' };
    }

    if (f.problem_reported_at) {
        return { label: 'Problem reported', tone: 'problem' };
    }

    if (f.late_reason) {
        return { label: LATE_STAGE_LABELS[f.late_reason], tone: 'problem' };
    }

    switch (f.shipment_status) {
        case 'awaiting_address':
            return { label: 'Needs address', tone: 'waiting' };
        case 'ready_to_ship':
            return { label: 'Ready to ship', tone: 'active' };
        case 'shipped':
            return { label: 'In transit', tone: 'active' };
        case 'received':
            return f.entry?.submitted_at
                ? { label: 'Content submitted', tone: 'active' }
                : { label: 'Creating content', tone: 'active' };
    }
}

export function formatShortDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

/** Whole days until a date (negative once it has passed). */
export function daysUntil(value: string): number {
    const ms = new Date(value).getTime() - Date.now();

    return Math.ceil(ms / 86_400_000);
}

export const EMPTY_PRODUCT_POLICY_FORM: ProductPolicyFormData = {
    enabled: false,
    product_name: '',
    product_description: '',
    product_url: '',
    product_value: '',
    variant_notes: '',
    eligible_countries: [],
    max_units: '',
};

export function productPolicyFormFrom(
    policy: CampaignProductPolicy | null | undefined,
): ProductPolicyFormData {
    if (!policy) {
        return EMPTY_PRODUCT_POLICY_FORM;
    }

    return {
        enabled: true,
        product_name: policy.product_name,
        product_description: policy.product_description ?? '',
        product_url: policy.product_url ?? '',
        product_value: policy.product_value ?? '',
        variant_notes: policy.variant_notes ?? '',
        eligible_countries: policy.eligible_countries ?? [],
        max_units: policy.max_units ? String(policy.max_units) : '',
    };
}

/** Add the product offer to a campaign create/update FormData payload. */
export function appendProductPolicy(
    data: FormData,
    form: ProductPolicyFormData,
): void {
    data.append('product_policy[enabled]', form.enabled ? '1' : '0');

    if (!form.enabled) {
        return;
    }

    const scalars: (keyof ProductPolicyFormData)[] = [
        'product_name',
        'product_description',
        'product_url',
        'product_value',
        'variant_notes',
        'max_units',
    ];

    for (const key of scalars) {
        const value = form[key];

        if (typeof value === 'string' && value.trim() !== '') {
            data.append(`product_policy[${key}]`, value.trim());
        }
    }

    form.eligible_countries.forEach((code) =>
        data.append('product_policy[eligible_countries][]', code),
    );
}
