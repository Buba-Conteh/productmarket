import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

type Props = {
    campaignId: string;
    fulfillmentId: string;
    /** Deadline extension only applies once the product has arrived. */
    canExtend: boolean;
    /** Re-shipping only applies to brand-shipped samples. */
    canReship?: boolean;
};

/** Brand resolves a reported problem: re-ship, extend the deadline, or both explained. */
export function ProblemResolutionForm({
    campaignId,
    fulfillmentId,
    canExtend,
    canReship = true,
}: Props) {
    const { data, setData, post, processing, errors } = useForm({
        resolution: '',
        reship: false,
        extend_days: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post(
            `/campaigns/${campaignId}/products/${fulfillmentId}/resolve-problem`,
            {
                preserveScroll: true,
            },
        );
    }

    return (
        <form onSubmit={submit} className="space-y-3">
            <div className="space-y-1.5">
                <Label htmlFor="resolution">How are you resolving it?</Label>
                <Textarea
                    id="resolution"
                    rows={3}
                    required
                    value={data.resolution}
                    onChange={(e) => setData('resolution', e.target.value)}
                    placeholder="This note is shared with the creator."
                />
                {errors.resolution && (
                    <p className="text-xs text-destructive">
                        {errors.resolution}
                    </p>
                )}
            </div>

            {canReship && (
                <div className="flex items-start gap-2">
                    <Checkbox
                        id="reship"
                        checked={data.reship}
                        onCheckedChange={(v) => setData('reship', v === true)}
                    />
                    <Label
                        htmlFor="reship"
                        className="text-sm leading-snug font-normal"
                    >
                        Send a replacement (resets shipping and the content
                        deadline)
                    </Label>
                </div>
            )}

            {canExtend && !data.reship && (
                <div className="space-y-1.5">
                    <Label htmlFor="extend_days">
                        Extend the content deadline by (days, optional)
                    </Label>
                    <Input
                        id="extend_days"
                        type="number"
                        min="1"
                        max="60"
                        className="w-32"
                        value={data.extend_days}
                        onChange={(e) => setData('extend_days', e.target.value)}
                    />
                    {errors.extend_days && (
                        <p className="text-xs text-destructive">
                            {errors.extend_days}
                        </p>
                    )}
                </div>
            )}

            <Button type="submit" disabled={processing}>
                Resolve problem
            </Button>
        </form>
    );
}
