import { router } from '@inertiajs/react';
import { useState } from 'react';
import { retry, send, sendCode } from '@/routes/admin/payouts';

export type PayoutAction = 'send' | 'retry';

const ROUTES = { send, retry };

/**
 * Confirms a manual payout with an emailed code: opening the dialog emails the
 * code, and submitting it sends the payout (or retries a failed one). When
 * codeRequired is false (testing environments), no code is emailed or sent.
 */
export function useSendPayout(
    payoutId: string,
    action: PayoutAction,
    codeRequired: boolean,
) {
    const [open, setOpen] = useState(false);
    const [code, setCode] = useState('');
    const [error, setError] = useState<string>();
    const [codeSent, setCodeSent] = useState(false);
    const [requesting, setRequesting] = useState(false);
    const [sending, setSending] = useState(false);

    const requestCode = () => {
        setCode('');
        setError(undefined);
        setCodeSent(false);
        setRequesting(true);
        router.post(
            sendCode.url(payoutId),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setCodeSent(true),
                onError: (errors) => setError(errors.code),
                onFinish: () => setRequesting(false),
            },
        );
    };

    const changeOpen = (next: boolean) => {
        // A payout on its way to Stripe can't be cancelled from here.
        if (sending) {
            return;
        }

        setOpen(next);

        if (next && codeRequired) {
            requestCode();
        }
    };

    const submit = () => {
        setError(undefined);
        setSending(true);
        router.post(
            ROUTES[action].url(payoutId),
            codeRequired ? { code } : {},
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setOpen(false),
                onError: (errors) => {
                    setCode('');
                    setError(errors.code);
                },
                onFinish: () => setSending(false),
            },
        );
    };

    return {
        open,
        changeOpen,
        code,
        setCode,
        error,
        codeSent,
        requesting,
        sending,
        requestCode,
        submit,
    };
}
