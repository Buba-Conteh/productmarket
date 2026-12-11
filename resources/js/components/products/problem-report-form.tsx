import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { PROBLEM_TYPE_LABELS } from '@/lib/product-fulfillment';
import type { ProductProblemType } from '@/types';

type Props = {
    fulfillmentId: string;
    problemTypes: ProductProblemType[];
    onDone?: () => void;
};

/** Creator reports a delayed, lost, damaged or wrong product. */
export function ProblemReportForm({
    fulfillmentId,
    problemTypes,
    onDone,
}: Props) {
    const { data, setData, post, processing, errors } = useForm({
        type: '' as ProductProblemType | '',
        details: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post(`/products/${fulfillmentId}/problem`, {
            preserveScroll: true,
            onSuccess: () => onDone?.(),
        });
    }

    return (
        <form onSubmit={submit} className="space-y-3">
            <div className="space-y-1.5">
                <Label>What happened?</Label>
                <Select
                    value={data.type}
                    onValueChange={(v) =>
                        setData('type', v as ProductProblemType)
                    }
                >
                    <SelectTrigger className="w-full sm:w-64">
                        <SelectValue placeholder="Choose a problem" />
                    </SelectTrigger>
                    <SelectContent>
                        {problemTypes.map((type) => (
                            <SelectItem key={type} value={type}>
                                {PROBLEM_TYPE_LABELS[type]}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                {errors.type && (
                    <p className="text-xs text-destructive">{errors.type}</p>
                )}
            </div>
            <div className="space-y-1.5">
                <Label htmlFor="problem_details">Details</Label>
                <Textarea
                    id="problem_details"
                    rows={3}
                    required
                    value={data.details}
                    onChange={(e) => setData('details', e.target.value)}
                    placeholder="Tell the brand what went wrong."
                />
                {errors.details && (
                    <p className="text-xs text-destructive">{errors.details}</p>
                )}
            </div>
            <Button
                type="submit"
                variant="destructive"
                disabled={processing || !data.type}
            >
                Report problem
            </Button>
        </form>
    );
}
