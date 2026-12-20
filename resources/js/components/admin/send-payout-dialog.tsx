import { router } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { useState } from 'react';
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
import { formatUsd } from '@/lib/format';
import { send } from '@/routes/admin/payouts';

type Props = {
    payoutId: string;
    creatorName: string;
    amount: string;
};

/** Sends a pending payout right away, after the admin confirms it. */
export function SendPayoutDialog({ payoutId, creatorName, amount }: Props) {
    const [open, setOpen] = useState(false);
    const [sending, setSending] = useState(false);

    const sendPayout = () => {
        setSending(true);
        router.post(
            send.url(payoutId),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setSending(false);
                    setOpen(false);
                },
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button size="sm" className="gap-1.5">
                    <Send className="size-3.5" />
                    Send now
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Send {formatUsd(amount)} to {creatorName}?
                    </DialogTitle>
                    <DialogDescription>
                        The money goes to their Stripe account right away, even
                        if their balance is below the minimum payout. You can't
                        undo this here.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline" disabled={sending}>
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button onClick={sendPayout} disabled={sending}>
                        {sending ? 'Sending…' : 'Send payout'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
