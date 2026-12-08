import * as DialogPrimitive from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Button } from './button';
import { useReturnFocus } from './return-focus';

type ConfirmDialogTone = 'default' | 'destructive';

export type ConfirmDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    confirmLabel: string;
    cancelLabel: string;
    /** Translated accessible label for the corner close control. */
    closeLabel: string;
    onConfirm: () => void;
    tone?: ConfirmDialogTone;
    isPending?: boolean;
};

export function ConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel,
    cancelLabel,
    closeLabel,
    onConfirm,
    tone = 'default',
    isPending = false,
}: ConfirmDialogProps) {
    const returnFocus = useReturnFocus();
    return (
        <DialogPrimitive.Root
            open={open}
            onOpenChange={(nextOpen) => {
                if (!isPending) {
                    onOpenChange(nextOpen);
                }
            }}
        >
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay
                    className={cn(
                        'fixed inset-0 z-50 bg-overlay',
                        'data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0',
                    )}
                />
                <DialogPrimitive.Content
                    onOpenAutoFocus={returnFocus.onOpenAutoFocus}
                    onCloseAutoFocus={returnFocus.onCloseAutoFocus}
                    onEscapeKeyDown={(event) => {
                        if (isPending) {
                            event.preventDefault();
                        }
                    }}
                    onPointerDownOutside={(event) => {
                        if (isPending) {
                            event.preventDefault();
                        }
                    }}
                    onInteractOutside={(event) => {
                        if (isPending) {
                            event.preventDefault();
                        }
                    }}
                    className={cn(
                        'fixed top-1/2 left-1/2 z-50 max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-lg border border-border-subtle bg-background p-6 shadow-lg',
                        'data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95',
                    )}
                >
                    <DialogPrimitive.Title className="pr-8 text-lg font-semibold text-foreground">
                        {title}
                    </DialogPrimitive.Title>
                    {description && (
                        <DialogPrimitive.Description className="mt-2 text-sm text-muted-foreground">
                            {description}
                        </DialogPrimitive.Description>
                    )}
                    <div className="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <DialogPrimitive.Close asChild>
                            <Button variant="outline" disabled={isPending}>
                                {cancelLabel}
                            </Button>
                        </DialogPrimitive.Close>
                        <Button
                            variant={
                                tone === 'destructive'
                                    ? 'destructive'
                                    : 'primary'
                            }
                            isPending={isPending}
                            onClick={onConfirm}
                        >
                            {confirmLabel}
                        </Button>
                    </div>
                    <DialogPrimitive.Close asChild>
                        <button
                            type="button"
                            aria-label={closeLabel}
                            disabled={isPending}
                            className="absolute top-4 right-4 rounded-full p-1 text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50"
                        >
                            <X className="size-4" aria-hidden="true" />
                        </button>
                    </DialogPrimitive.Close>
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
