import type { CreatorProof } from './campaign';

export type FulfillmentMethod = 'brand_ships' | 'creator_purchases' | 'either';

export type ChosenFulfillmentMethod = 'brand_ships' | 'creator_purchases';

export type CampaignProductPolicy = {
    id: string;
    campaign_id: string;
    fulfillment_method: FulfillmentMethod;
    product_name: string;
    product_description: string | null;
    product_url: string | null;
    product_value: string | null;
    max_reimbursement_amount: string | null;
    tax_allowance_pct: string | null;
    covers_delivery_cost: boolean;
    currency: string;
    variant_notes: string | null;
    purchase_channels: string | null;
    /** Empty / null means available anywhere. */
    eligible_countries: string[] | null;
    max_units: number | null;
    /** Platform rule (admin settings): days to post after the product arrives. */
    content_delivery_days: number;
};

/** Brand create/edit form state for the optional product offer. */
export type ProductPolicyFormData = {
    enabled: boolean;
    fulfillment_method: FulfillmentMethod;
    product_name: string;
    product_description: string;
    product_url: string;
    product_value: string;
    max_reimbursement_amount: string;
    tax_allowance_pct: string;
    covers_delivery_cost: boolean;
    variant_notes: string;
    purchase_channels: string;
    eligible_countries: string[];
    max_units: string;
};

export type FulfillmentStatus =
    | 'requested'
    | 'approved'
    | 'rejected'
    | 'cancelled'
    | 'expired';

export type LateStage = 'shipping' | 'delivery' | 'content';

export type ShipmentStatus =
    | 'awaiting_address'
    | 'ready_to_ship'
    | 'shipped'
    | 'awaiting_purchase'
    | 'purchased'
    | 'received';

export type PurchaseClaimStatus =
    | 'submitted'
    | 'corrections_requested'
    | 'approved'
    | 'rejected';

export type ProductProblemType = 'delayed' | 'lost' | 'damaged' | 'wrong_item';

/** What the creator agreed to when requesting — never changes afterwards. */
export type ProductTerms = {
    method: ChosenFulfillmentMethod | FulfillmentMethod;
    product_name: string;
    product_description: string | null;
    product_url: string | null;
    product_value: string | null;
    max_reimbursement_amount?: string | null;
    tax_allowance_pct?: string | null;
    covers_delivery_cost?: boolean;
    purchase_channels?: string | null;
    currency?: string;
    variant_notes: string | null;
    content_days_after_receipt: number;
};

export type ShippingAddress = {
    recipient_name: string;
    phone: string | null;
    line1: string;
    line2: string | null;
    city: string;
    region: string | null;
    postal_code: string;
    country: string;
    confirmed_at: string | null;
};

export type ProductPurchaseClaimPayout = {
    id: string;
    status: 'pending' | 'processing' | 'paid' | 'failed';
    net_amount: string;
    paid_at: string | null;
};

export type ProductPurchaseClaim = {
    id: string;
    status: PurchaseClaimStatus;
    purchase_channel: string;
    is_local_purchase: boolean;
    purchased_at: string | null;
    currency: string;
    product_subtotal: string;
    tax_amount: string;
    delivery_amount: string;
    claimed_total: string;
    approved_amount: string | null;
    reviewer_note: string | null;
    reviewed_at: string | null;
    submitted_at: string | null;
    payout: ProductPurchaseClaimPayout | null;
    /** Detail pages only. */
    order_id?: string | null;
    tracking_carrier?: string | null;
    tracking_number?: string | null;
    creator_note?: string | null;
    receipt_original_name?: string | null;
    receipt_mime?: string | null;
    receipt_url?: string | null;
};

export type ProductFundingSummary = {
    currency: string;
    total_funded: string;
    total_reserved: string;
    total_released: string;
    total_refunded: string;
    available: string;
    max_per_creator: string | null;
    funded_slots_remaining: number;
    fundings: {
        id: string;
        total_funded: string;
        total_reserved: string;
        total_released: string;
        total_refunded: string;
        available: string;
        is_stub: boolean;
        status: string;
        funded_at: string | null;
    }[];
};

export type ProductFulfillmentEvent = {
    id: string;
    event: string;
    meta: Record<string, string | number | boolean | null> | null;
    actor_name: string | null;
    created_at: string;
};

export type ProductFulfillment = {
    id: string;
    campaign_id: string;
    method: ChosenFulfillmentMethod | FulfillmentMethod;
    status: FulfillmentStatus;
    shipment_status: ShipmentStatus;
    reserved_amount?: string;
    terms: ProductTerms;
    request_note: string | null;
    variant_preference?: string | null;
    terms_accepted_at: string | null;
    approved_at: string | null;
    rejected_at: string | null;
    rejection_reason: string | null;
    carrier: string | null;
    tracking_number: string | null;
    tracking_url: string | null;
    shipped_at: string | null;
    received_at: string | null;
    content_due_at: string | null;
    problem_type: ProductProblemType | null;
    problem_details: string | null;
    problem_reported_at: string | null;
    content_approved_at: string | null;
    reimbursement_released_at?: string | null;
    ship_due_at: string | null;
    delivery_due_at: string | null;
    late_at: string | null;
    late_reason: LateStage | null;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    created_at: string;
    creator: CreatorProof | null;
    entry: { id: string; status: string; submitted_at: string | null } | null;
    claim?: ProductPurchaseClaim | null;
    /** Detail pages only. */
    address?: ShippingAddress | null;
    /** Detail pages only. */
    events?: ProductFulfillmentEvent[];
};

/** The slice of an arrangement the campaign detail page needs. */
export type ProductFulfillmentSummary = {
    id: string;
    method?: ChosenFulfillmentMethod | FulfillmentMethod;
    status: FulfillmentStatus;
    shipment_status: ShipmentStatus;
    can_submit: boolean;
};
