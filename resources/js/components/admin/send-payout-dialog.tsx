import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { RotateCw, Send } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { useSendPayout } from '@/hooks/use-send-payout';
import type { PayoutAction } from '@/hooks/use-send-payout';
import { formatUsd } from '@/lib/format';

const CODE_LENGTH = 6;

const COPY = {
    send: {
        icon: Send,
        trigger: 'Send now',
        title: 'Send',
        description:
            "The money goes to their Stripe account right away, even if their balance is below the minimum payout. You can't undo this here.",
        submit: 'Send payout',
        busy: 'Sending…',
    },
    retry: {
        icon: RotateCw,
        trigger: 'Retry',
        title: 'Retry sending',
        description:
            "The payout is queued again and goes to their Stripe account. If that account isn't active, it waits until it is. You can't undo this here.",
        submit: 'Retry payout',
        busy: 'Retrying…',
    },
};

type Props = {
    action: PayoutAction;
    payoutId: string;
    creatorName: string;
    amount: string;
    codeRequired: boolean;
};

/** Sends a pending payout, or retries a failed one, once the admin enters the code emailed to them. */
export function SendPayoutDialog({
    action,
    payoutId,
    creatorName,
    amount,
    codeRequired,
}: Props) {
    const payout = useSendPayout(payoutId, action, codeRequired);
    const copy = COPY[action];
    const Icon = copy.icon;
    const busy = payout.requesting || payout.sending;

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        payout.submit();
    };

    return (
        <Dialog open={payout.open} onOpenChange={payout.changeOpen}>
            <DialogTrigger asChild>
                <Button
                    size="sm"
                    variant={action === 'send' ? 'default' : 'outline'}
                    className="gap-1.5"
                >
                    <Icon className="size-3.5" />
                    {copy.trigger}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={handleSubmit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>
                            {copy.title} {formatUsd(amount)} to {creatorName}?
                        </DialogTitle>
                        <DialogDescription>
                            {copy.description}
                        </DialogDescription>
                    </DialogHeader>

                    {!codeRequired && (
                        <div className="flex flex-col items-center gap-2 text-center text-sm">
                            <p className="text-muted-foreground">
                                Emailed code is turned off in this environment.
                            </p>
                            <InputError message={payout.error} />
                        </div>
                    )}

                    {codeRequired && (
                        <div className="flex flex-col items-center gap-3 text-center text-sm">
                            <p className="text-muted-foreground" role="status">
                                {payout.requesting && 'Emailing you a code…'}
                                {payout.codeSent &&
                                    'Enter the 6-digit code we emailed you.'}
                            </p>
                            <InputOTP
                                aria-label="Confirmation code"
                                maxLength={CODE_LENGTH}
                                value={payout.code}
                                onChange={payout.setCode}
                                disabled={payout.sending}
                                pattern={REGEXP_ONLY_DIGITS}
                                autoFocus
                            >
                                <InputOTPGroup>
                                    {Array.from(
                                        { length: CODE_LENGTH },
                                        (_, index) => (
                                            <InputOTPSlot
                                                key={index}
                                                index={index}
                                            />
                                        ),
                                    )}
                                </InputOTPGroup>
                            </InputOTP>
                            <InputError message={payout.error} />
                            <Button
                                type="button"
                                variant="link"
                                size="sm"
                                onClick={payout.requestCode}
                                disabled={busy}
                            >
                                Email me a new code
                            </Button>
                        </div>
                    )}

                    <DialogFooter>
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={payout.sending}
                            >
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            disabled={
                                busy ||
                                (codeRequired &&
                                    payout.code.length < CODE_LENGTH)
                            }
                        >
                            {payout.sending ? copy.busy : copy.submit}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
