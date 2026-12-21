import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { Send } from 'lucide-react';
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
import { formatUsd } from '@/lib/format';

const CODE_LENGTH = 6;

type Props = {
    payoutId: string;
    creatorName: string;
    amount: string;
};

/** Sends a pending payout once the admin enters the code emailed to them. */
export function SendPayoutDialog({ payoutId, creatorName, amount }: Props) {
    const payout = useSendPayout(payoutId);
    const busy = payout.requesting || payout.sending;

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        payout.submit();
    };

    return (
        <Dialog open={payout.open} onOpenChange={payout.changeOpen}>
            <DialogTrigger asChild>
                <Button size="sm" className="gap-1.5">
                    <Send className="size-3.5" />
                    Send now
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={handleSubmit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>
                            Send {formatUsd(amount)} to {creatorName}?
                        </DialogTitle>
                        <DialogDescription>
                            The money goes to their Stripe account right away,
                            even if their balance is below the minimum payout.
                            You can't undo this here.
                        </DialogDescription>
                    </DialogHeader>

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
                            disabled={busy || payout.code.length < CODE_LENGTH}
                        >
                            {payout.sending ? 'Sending…' : 'Send payout'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
