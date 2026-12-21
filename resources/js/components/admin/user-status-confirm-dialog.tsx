import { Ban, UserX } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export interface PendingStatusChange {
    userId: string;
    userName: string;
    status: 'suspended' | 'banned';
}

export function UserStatusConfirmDialog({
    pending,
    processing,
    onClose,
    onConfirm,
}: {
    pending: PendingStatusChange | null;
    processing: boolean;
    onClose: () => void;
    onConfirm: () => void;
}) {
    const isBan = pending?.status === 'banned';

    return (
        <Dialog
            open={pending !== null}
            onOpenChange={(open) => {
                if (!open && !processing) {
                    onClose();
                }
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        {isBan ? (
                            <Ban className="size-5 text-destructive" />
                        ) : (
                            <UserX className="size-5 text-amber-500" />
                        )}
                        {isBan
                            ? `Ban ${pending?.userName}?`
                            : `Suspend ${pending?.userName}?`}
                    </DialogTitle>
                    <DialogDescription>
                        {isBan
                            ? 'This user will immediately lose access to their account and all platform features. You can reactivate them later if needed.'
                            : 'This user will be temporarily blocked from accessing their account until an admin reactivates them.'}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing}
                        onClick={onClose}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant={isBan ? 'destructive' : 'default'}
                        disabled={processing}
                        onClick={onConfirm}
                    >
                        {processing
                            ? 'Updating…'
                            : isBan
                              ? 'Confirm Ban'
                              : 'Confirm Suspend'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
