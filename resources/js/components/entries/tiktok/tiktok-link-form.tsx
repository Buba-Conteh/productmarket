import { router, usePage } from '@inertiajs/react';
import { Globe } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    entryId: string;
    tiktokPlatformId: string;
};

/**
 * Lets a creator add the link to a TikTok post we published for them when
 * TikTok did not report one (private posts, or public posts still in
 * moderation). Pitch payment is released when the entry goes live, which
 * needs the link.
 */
export function TikTokLinkForm({ entryId, tiktokPlatformId }: Props) {
    const errors = (usePage().props as { errors?: Record<string, string> })
        .errors;
    const [url, setUrl] = useState('');
    const [submitting, setSubmitting] = useState(false);

    function submit() {
        setSubmitting(true);
        router.post(
            `/entries/${entryId}/live`,
            { platform_urls: { [tiktokPlatformId]: url } },
            { onFinish: () => setSubmitting(false) },
        );
    }

    return (
        <div className="space-y-3">
            <p className="text-sm text-muted-foreground">
                TikTok has not shared a public link for this post yet. Paste the
                link to your TikTok video to mark your entry as live and release
                your payment.
            </p>
            <div className="space-y-1">
                <Label htmlFor="tiktok-post-url">TikTok video URL</Label>
                <Input
                    id="tiktok-post-url"
                    value={url}
                    onChange={(e) => setUrl(e.target.value)}
                    placeholder="https://www.tiktok.com/@you/video/..."
                />
                <InputError
                    message={
                        errors?.[`platform_urls.${tiktokPlatformId}`] ??
                        errors?.platform_urls
                    }
                />
            </div>
            <Button
                size="sm"
                onClick={submit}
                disabled={submitting || url.trim() === ''}
                className="gap-2"
            >
                <Globe className="size-4" />
                {submitting
                    ? 'Submitting...'
                    : 'Mark as live & release payment'}
            </Button>
        </div>
    );
}
