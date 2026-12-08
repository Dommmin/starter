import * as DialogPrimitive from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { Button } from './button';
import { useReturnFocus } from './return-focus';

type FormDialogTone = 'default' | 'destructive';

export type FormDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    children: ReactNode;
    submitLabel: string;
    cancelLabel: string;
    /** Translated accessible label for the corner close control. */
    closeLabel: string;
    onSubmit: () => void;
    /** `destructive` renders the submit button in the danger tone, like `ConfirmDialog`. */
    tone?: FormDialogTone;
    isPending?: boolean;
    /** Server-side error to surface above the actions, e.g. after a failed submit. */
    error?: string;
};

export function FormDialog({
    open,
    onOpenChange,
    title,
    description,
    children,
    submitLabel,
    cancelLabel,
    closeLabel,
    onSubmit,
    tone = 'default',
    isPending = false,
    error,
}: FormDialogProps) {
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
                        'fixed top-1/2 left-1/2 z-50 max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-lg border border-border-subtle bg-background p-6 shadow-lg',
                        'data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95',
                    )}
                >
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            // The dialog is portalled, but React still bubbles
                            // `submit` through the component tree; keep it
                            // from reaching an enclosing form (e.g. ResourceForm).
                            event.stopPropagation();
                            if (isPending) {
                                return;
                            }
                            onSubmit();
                        }}
                        className="flex flex-col gap-4"
                    >
                        <div>
                            <DialogPrimitive.Title className="pr-8 text-lg font-semibold text-foreground">
                                {title}
                            </DialogPrimitive.Title>
                            {description && (
                                <DialogPrimitive.Description className="mt-2 text-sm text-muted-foreground">
                                    {description}
                                </DialogPrimitive.Description>
                            )}
                        </div>
                        {children}
                        {error && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {error}
                            </p>
                        )}
                        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <DialogPrimitive.Close asChild>
                                <Button variant="outline" disabled={isPending}>
                                    {cancelLabel}
                                </Button>
                            </DialogPrimitive.Close>
                            <Button
                                type="submit"
                                variant={
                                    tone === 'destructive'
                                        ? 'destructive'
                                        : 'primary'
                                }
                                isPending={isPending}
                            >
                                {submitLabel}
                            </Button>
                        </div>
                    </form>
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
