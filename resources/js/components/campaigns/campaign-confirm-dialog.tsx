import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    confirmLabel: string;
    variant?: 'default' | 'destructive';
    loading?: boolean;
    onConfirm: () => void;
};

/** Styled modal replacing native window.confirm() for brand campaign lifecycle actions. */
export function CampaignConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel,
    variant = 'default',
    loading = false,
    onConfirm,
}: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription className="leading-relaxed">
                        {description}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter className="mt-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={loading}
                        onClick={() => onOpenChange(false)}
                    >
                        Keep editing
                    </Button>
                    <Button
                        type="button"
                        variant={variant}
                        disabled={loading}
                        onClick={onConfirm}
                    >
                        {loading ? 'Working...' : confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
