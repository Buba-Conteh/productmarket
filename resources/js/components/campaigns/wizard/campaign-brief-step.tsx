import {
    ExternalLink,
    Hash,
    ImageIcon,
    Link2,
    Paperclip,
    Plus,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { RefObject } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    formatFileSize,
    getYoutubeThumbnail,
    hostnameFromUrl,
} from '@/lib/campaign-format';
import type { CampaignFormData } from '@/types';

type Props = {
    form: CampaignFormData;
    errors: Record<string, string>;
    thumbnailPreview: string | null;
    resourceFiles: File[];
    thumbnailInputRef: RefObject<HTMLInputElement | null>;
    resourceInputRef: RefObject<HTMLInputElement | null>;
    onChange: <K extends keyof CampaignFormData>(
        key: K,
        value: CampaignFormData[K],
    ) => void;
    onAddListItem: (
        key: 'requirements' | 'required_hashtags' | 'inspiration_links',
        value: string,
    ) => void;
    onRemoveListItem: (
        key: 'requirements' | 'required_hashtags' | 'inspiration_links',
        index: number,
    ) => void;
    onThumbnailChange: (e: React.ChangeEvent<HTMLInputElement>) => void;
    onRemoveThumbnail: () => void;
    onResourceChange: (e: React.ChangeEvent<HTMLInputElement>) => void;
    onRemoveResource: (index: number) => void;
};

/** Step 2 of the campaign creation wizard: cover, brief, checklist, hashtags, assets. */
export function CampaignBriefStep({
    form,
    errors,
    thumbnailPreview,
    resourceFiles,
    thumbnailInputRef,
    resourceInputRef,
    onChange,
    onAddListItem,
    onRemoveListItem,
    onThumbnailChange,
    onRemoveThumbnail,
    onResourceChange,
    onRemoveResource,
}: Props) {
    const [newRequirement, setNewRequirement] = useState('');
    const [newHashtag, setNewHashtag] = useState('');
    const [newLink, setNewLink] = useState('');

    return (
        <div className="space-y-6">
            {/* Cover & Brief */}
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">
                        Cover & creative brief
                    </CardTitle>
                    <CardDescription>
                        Great cover imagery and a clear brief attract higher
                        quality creator submissions.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-5">
                    <div className="space-y-2">
                        <Label>Cover thumbnail</Label>
                        {thumbnailPreview ? (
                            <div className="relative max-w-md overflow-hidden rounded-xl border">
                                <img
                                    src={thumbnailPreview}
                                    alt="Thumbnail preview"
                                    className="aspect-[16/10] w-full object-cover"
                                />
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="secondary"
                                    aria-label="Remove thumbnail"
                                    onClick={onRemoveThumbnail}
                                    className="absolute top-2.5 right-2.5 size-7 rounded-full shadow"
                                >
                                    <X className="size-3.5" />
                                </Button>
                            </div>
                        ) : (
                            <button
                                type="button"
                                onClick={() =>
                                    thumbnailInputRef.current?.click()
                                }
                                className="flex h-36 w-full max-w-md flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed bg-muted/20 text-sm text-muted-foreground transition-colors hover:border-primary/50 hover:bg-primary/[0.03] hover:text-primary"
                            >
                                <span className="flex size-10 items-center justify-center rounded-full bg-muted">
                                    <ImageIcon className="size-5" />
                                </span>
                                <span className="font-medium">
                                    Upload cover image
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    PNG, JPG, or WEBP · up to 5 MB (16:10
                                    recommended)
                                </span>
                            </button>
                        )}
                        <input
                            ref={thumbnailInputRef}
                            type="file"
                            accept="image/*"
                            className="hidden"
                            onChange={onThumbnailChange}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="brief">
                            Creative brief{' '}
                            <span className="text-destructive">*</span>
                        </Label>
                        <Textarea
                            id="brief"
                            value={form.brief}
                            onChange={(e) => onChange('brief', e.target.value)}
                            placeholder="Explain your product, target audience, desired hook/vibe, and call to action..."
                            rows={7}
                        />
                        {errors.brief && (
                            <p className="text-xs text-destructive">
                                {errors.brief}
                            </p>
                        )}
                    </div>
                </CardContent>
            </Card>

            {/* Requirements & Hashtags */}
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">
                        Deliverables & hashtags
                    </CardTitle>
                    <CardDescription>
                        Creators acknowledge every requirement before uploading
                        their video.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-5">
                    <div className="space-y-2.5">
                        <Label>Requirements checklist</Label>
                        <div className="flex gap-2">
                            <Input
                                value={newRequirement}
                                onChange={(e) =>
                                    setNewRequirement(e.target.value)
                                }
                                placeholder="e.g., Show the product within the first 3 seconds"
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        onAddListItem(
                                            'requirements',
                                            newRequirement,
                                        );
                                        setNewRequirement('');
                                    }
                                }}
                            />
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                className="shrink-0 gap-1"
                                onClick={() => {
                                    onAddListItem(
                                        'requirements',
                                        newRequirement,
                                    );
                                    setNewRequirement('');
                                }}
                            >
                                <Plus className="size-3.5" />
                                Add
                            </Button>
                        </div>
                        {form.requirements.length > 0 && (
                            <ul className="space-y-1.5">
                                {form.requirements.map((req, i) => (
                                    <li
                                        key={i}
                                        className="flex items-center justify-between gap-2 rounded-lg border bg-muted/25 px-3 py-2 text-sm"
                                    >
                                        <span className="flex items-center gap-2.5">
                                            <span className="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary/15 text-[11px] font-semibold text-primary">
                                                {i + 1}
                                            </span>
                                            <span>{req}</span>
                                        </span>
                                        <button
                                            type="button"
                                            aria-label={`Remove requirement ${i + 1}`}
                                            onClick={() =>
                                                onRemoveListItem(
                                                    'requirements',
                                                    i,
                                                )
                                            }
                                            className="text-muted-foreground hover:text-destructive"
                                        >
                                            <X className="size-3.5" />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div className="space-y-2.5">
                        <Label>Required hashtags</Label>
                        <div className="flex gap-2">
                            <Input
                                value={newHashtag}
                                onChange={(e) => setNewHashtag(e.target.value)}
                                placeholder="#YourBrand"
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        onAddListItem(
                                            'required_hashtags',
                                            newHashtag,
                                        );
                                        setNewHashtag('');
                                    }
                                }}
                            />
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                className="shrink-0 gap-1"
                                onClick={() => {
                                    onAddListItem(
                                        'required_hashtags',
                                        newHashtag,
                                    );
                                    setNewHashtag('');
                                }}
                            >
                                <Plus className="size-3.5" />
                                Add
                            </Button>
                        </div>
                        {form.required_hashtags.length > 0 && (
                            <div className="flex flex-wrap gap-1.5">
                                {form.required_hashtags.map((h, i) => (
                                    <Badge
                                        key={i}
                                        variant="secondary"
                                        className="gap-1.5 rounded-full py-1 pr-2 pl-2.5"
                                    >
                                        <Hash className="size-3 text-primary" />
                                        {h.replace(/^#/, '')}
                                        <button
                                            type="button"
                                            aria-label={`Remove ${h}`}
                                            onClick={() =>
                                                onRemoveListItem(
                                                    'required_hashtags',
                                                    i,
                                                )
                                            }
                                            className="text-muted-foreground hover:text-destructive"
                                        >
                                            <X className="size-3" />
                                        </button>
                                    </Badge>
                                ))}
                            </div>
                        )}
                    </div>
                </CardContent>
            </Card>

            {/* Inspiration & Assets */}
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">
                        Inspiration & brand assets
                    </CardTitle>
                    <CardDescription>
                        Optional reference links, brand guidelines, logos, or
                        product photos.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-5">
                    <div className="space-y-2.5">
                        <Label>Inspiration links</Label>
                        <div className="flex gap-2">
                            <Input
                                value={newLink}
                                onChange={(e) => setNewLink(e.target.value)}
                                placeholder="https://www.tiktok.com/... or https://youtube.com/..."
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        onAddListItem(
                                            'inspiration_links',
                                            newLink,
                                        );
                                        setNewLink('');
                                    }
                                }}
                            />
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                className="shrink-0 gap-1"
                                onClick={() => {
                                    onAddListItem('inspiration_links', newLink);
                                    setNewLink('');
                                }}
                            >
                                <Plus className="size-3.5" />
                                Add
                            </Button>
                        </div>
                        {form.inspiration_links.length > 0 && (
                            <div className="grid gap-2.5 sm:grid-cols-2">
                                {form.inspiration_links.map((link, i) => {
                                    const thumb = getYoutubeThumbnail(link);

                                    return (
                                        <div
                                            key={i}
                                            className="overflow-hidden rounded-xl border bg-muted/20"
                                        >
                                            {thumb ? (
                                                <img
                                                    src={thumb}
                                                    alt=""
                                                    className="h-24 w-full object-cover"
                                                />
                                            ) : (
                                                <div className="flex h-20 w-full items-center justify-center bg-muted/40">
                                                    <Link2 className="size-6 text-muted-foreground/40" />
                                                </div>
                                            )}
                                            <div className="flex items-center justify-between gap-2 px-2.5 py-2">
                                                <a
                                                    href={link}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="flex min-w-0 items-center gap-1.5 text-xs font-medium text-muted-foreground hover:text-foreground"
                                                >
                                                    <ExternalLink className="size-3 shrink-0" />
                                                    <span className="truncate">
                                                        {hostnameFromUrl(link)}
                                                    </span>
                                                </a>
                                                <button
                                                    type="button"
                                                    aria-label="Remove link"
                                                    onClick={() =>
                                                        onRemoveListItem(
                                                            'inspiration_links',
                                                            i,
                                                        )
                                                    }
                                                    className="shrink-0 text-muted-foreground hover:text-destructive"
                                                >
                                                    <X className="size-3.5" />
                                                </button>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    <div className="space-y-2.5">
                        <Label>
                            Brand resources (up to 10 files, 20 MB each)
                        </Label>
                        <button
                            type="button"
                            onClick={() => resourceInputRef.current?.click()}
                            className="flex h-20 w-full items-center justify-center gap-2 rounded-xl border-2 border-dashed bg-muted/20 text-sm text-muted-foreground transition-colors hover:border-primary/50 hover:text-primary"
                        >
                            <Paperclip className="size-4" />
                            Attach brand files (logos, scripts, guidelines)
                        </button>
                        <input
                            ref={resourceInputRef}
                            type="file"
                            multiple
                            className="hidden"
                            onChange={onResourceChange}
                        />
                        {resourceFiles.length > 0 && (
                            <div className="space-y-1.5">
                                {resourceFiles.map((file, i) => (
                                    <div
                                        key={i}
                                        className="flex items-center justify-between rounded-lg border bg-card px-3 py-2 text-sm"
                                    >
                                        <div className="flex min-w-0 items-center gap-2">
                                            <Paperclip className="size-3.5 shrink-0 text-muted-foreground" />
                                            <span className="truncate font-medium">
                                                {file.name}
                                            </span>
                                            <span className="shrink-0 text-xs text-muted-foreground">
                                                {formatFileSize(file.size)}
                                            </span>
                                        </div>
                                        <button
                                            type="button"
                                            aria-label={`Remove ${file.name}`}
                                            onClick={() => onRemoveResource(i)}
                                            className="ml-2 shrink-0 text-muted-foreground hover:text-destructive"
                                        >
                                            <X className="size-3.5" />
                                        </button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
