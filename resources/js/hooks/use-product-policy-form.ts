import { useCallback, useState } from 'react';
import { productPolicyFormFrom } from '@/lib/product-fulfillment';
import type { CampaignProductPolicy, ProductPolicyFormData } from '@/types';

/**
 * State for the optional product offer on campaign create/edit. Kept apart
 * from the main campaign form so both pages share it without duplication.
 */
export function useProductPolicyForm(initial?: CampaignProductPolicy | null) {
    const [productPolicy, setProductPolicy] = useState<ProductPolicyFormData>(
        () => productPolicyFormFrom(initial),
    );

    const updateProductPolicy = useCallback(
        <K extends keyof ProductPolicyFormData>(
            key: K,
            value: ProductPolicyFormData[K],
        ) => {
            setProductPolicy((prev) => ({ ...prev, [key]: value }));
        },
        [],
    );

    return { productPolicy, updateProductPolicy };
}
