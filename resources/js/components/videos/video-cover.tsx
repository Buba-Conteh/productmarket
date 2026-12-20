import { useState } from 'react';
import type { ReactNode } from 'react';

type Props = {
    src: string | null;
    alt?: string;
    className?: string;
    /** Shown when there is no cover, or its link has expired. */
    fallback: ReactNode;
};

/**
 * A video's cover image. Platform cover links are temporary, so one that
 * fails to load shows the fallback instead of a broken image.
 */
export function VideoCover({ src, alt = '', className, fallback }: Props) {
    const [failedSrc, setFailedSrc] = useState<string | null>(null);

    if (!src || src === failedSrc) {
        return fallback;
    }

    return (
        <img
            src={src}
            alt={alt}
            loading="lazy"
            onError={() => setFailedSrc(src)}
            className={className}
        />
    );
}
