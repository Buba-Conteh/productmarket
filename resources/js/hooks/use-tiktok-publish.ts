import { router } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { TikTokPostPayload, TikTokPublishStatus } from '@/types';

type PublishResponse = {
    publish_status: TikTokPublishStatus;
    posted_url: string | null;
};

const POLL_INTERVAL_MS = 5000;

const MAX_CONSECUTIVE_POLL_ERRORS = 5;

function isInFlight(status: TikTokPublishStatus): boolean {
    return status === 'pending' || status === 'processing';
}

/**
 * Starts a TikTok direct post and tracks it until TikTok finishes processing.
 */
export function useTikTokPublish(
    entryId: string,
    initialStatus: TikTokPublishStatus,
    initialPostedUrl: string | null,
) {
    const [status, setStatus] = useState<TikTokPublishStatus>(initialStatus);
    const [polledUrl, setPolledUrl] = useState<string | null>(null);
    const [posting, setPosting] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [pollStalled, setPollStalled] = useState(false);
    const [pollEpoch, setPollEpoch] = useState(0);
    const pollRef = useRef<ReturnType<typeof setInterval> | null>(null);

    // Derive the effective URL so an Inertia reload (for example after the
    // creator submits a link via TikTokLinkForm) surfaces immediately.
    const postedUrl = polledUrl ?? initialPostedUrl;

    const applyResponse = useCallback((data: PublishResponse) => {
        setStatus(data.publish_status);
        setPollStalled(false);

        if (data.posted_url) {
            setPolledUrl(data.posted_url);
        }
    }, []);

    const stopPolling = useCallback(() => {
        if (pollRef.current) {
            clearInterval(pollRef.current);
            pollRef.current = null;
        }
    }, []);

    useEffect(() => {
        if (!isInFlight(status)) {
            return;
        }

        // Processing can take a while, so ride out the odd network blip
        // rather than freezing the spinner on the first failed check.
        let consecutiveErrors = 0;

        async function checkStatus() {
            try {
                const res = await axios.get<PublishResponse>(
                    `/entries/${entryId}/publish/tiktok/status`,
                );
                consecutiveErrors = 0;
                applyResponse(res.data);
            } catch {
                consecutiveErrors++;

                if (consecutiveErrors >= MAX_CONSECUTIVE_POLL_ERRORS) {
                    stopPolling();
                    setPollStalled(true);
                }
            }
        }

        pollRef.current = setInterval(checkStatus, POLL_INTERVAL_MS);

        return stopPolling;
    }, [status, entryId, pollEpoch, applyResponse, stopPolling]);

    // When a post finishes, the entry itself may have gone live — refresh it
    // so the rest of the page (status badge, actions) catches up.
    const previousStatus = useRef(status);

    useEffect(() => {
        if (isInFlight(previousStatus.current) && status === 'published') {
            router.reload({ only: ['entry'] });
        }

        previousStatus.current = status;
    }, [status]);

    const post = useCallback(
        async (payload: TikTokPostPayload) => {
            setPosting(true);
            setError(null);
            setPollStalled(false);

            try {
                const res = await axios.post<PublishResponse>(
                    `/entries/${entryId}/publish/tiktok`,
                    payload,
                );
                applyResponse(res.data);
            } catch (err: unknown) {
                const data = axios.isAxiosError(err)
                    ? err.response?.data
                    : undefined;
                const firstFieldError = data?.errors
                    ? (
                          Object.values(data.errors)[0] as string[] | undefined
                      )?.[0]
                    : undefined;

                setError(
                    firstFieldError ??
                        (data?.message
                            ? String(data.message)
                            : 'Something went wrong. Please try again.'),
                );
            } finally {
                setPosting(false);
            }
        },
        [entryId, applyResponse],
    );

    const retryPoll = useCallback(() => {
        setPollStalled(false);
        setPollEpoch((n) => n + 1);
    }, []);

    const reset = useCallback(() => {
        setError(null);
        setPollStalled(false);
        setStatus(null);
    }, []);

    return {
        status,
        postedUrl,
        posting,
        error,
        pollStalled,
        post,
        retryPoll,
        reset,
    };
}
