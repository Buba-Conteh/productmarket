import type { CreatorProof } from './campaign';

export type FulfillmentMethod = 'brand_ships';

export type CampaignProductPolicy = {
    id: string;
    campaign_id: string;
    fulfillment_method: FulfillmentMethod;
    product_name: string;
    product_description: string | null;
    product_url: string | null;
    product_value: string | null;
    variant_notes: string | null;
    /** Empty / null means the product ships anywhere. */
    eligible_countries: string[] | null;
    max_units: number | null;
    /** Platform rule (admin settings): days to post after the product arrives. */
    content_delivery_days: number;
};

/** Brand create/edit form state for the optional product offer. */
export type ProductPolicyFormData = {
    enabled: boolean;
    product_name: string;
    product_description: string;
    product_url: string;
    product_value: string;
    variant_notes: string;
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
    | 'received';

export type ProductProblemType = 'delayed' | 'lost' | 'damaged' | 'wrong_item';

/** What the creator agreed to when requesting — never changes afterwards. */
export type ProductTerms = {
    method: FulfillmentMethod;
    product_name: string;
    product_description: string | null;
    product_url: string | null;
    product_value: string | null;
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
    method: FulfillmentMethod;
    status: FulfillmentStatus;
    shipment_status: ShipmentStatus;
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
    ship_due_at: string | null;
    delivery_due_at: string | null;
    late_at: string | null;
    late_reason: LateStage | null;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    created_at: string;
    creator: CreatorProof | null;
    entry: { id: string; status: string; submitted_at: string | null } | null;
    /** Detail pages only. */
    address?: ShippingAddress | null;
    /** Detail pages only. */
    events?: ProductFulfillmentEvent[];
};

/** The slice of an arrangement the campaign detail page needs. */
export type ProductFulfillmentSummary = {
    id: string;
    status: FulfillmentStatus;
    shipment_status: ShipmentStatus;
    can_submit: boolean;
};
