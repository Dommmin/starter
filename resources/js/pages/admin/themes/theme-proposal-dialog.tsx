import { router, useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { FormDialog, TextareaField } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { assistantErrorMessage } from '@/lib/assistant-error';
import { theme as proposeTheme } from '@/routes/admin/assistant';

type ProposalInput = { description: string };
type Proposal = App.Data.Admin.Assistant.ThemeProposalData;

/** Mirrors `ProposeThemeRequest::DESCRIPTION_MAX`. */
const DESCRIPTION_MAX = 500;

export type ThemeProposalDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

/**
 * Asks the assistant for a theme and opens the form of a new theme, which
 * starts with the proposal. Nothing is stored before the form is saved.
 */
export function ThemeProposalDialog({
    open,
    onOpenChange,
}: ThemeProposalDialogProps) {
    const { t } = useTranslation();
    const text = (key: string) => t(`admin.themes.proposal.${key}`);
    const http = useHttp<ProposalInput, Proposal>({ description: '' });
    const [fieldError, setFieldError] = useState<string | undefined>();
    const [error, setError] = useState<string | undefined>();
    const [isOpeningEditor, setIsOpeningEditor] = useState(false);
    const [failures, setFailures] = useState(0);
    const field = useRef<HTMLTextAreaElement>(null);
    const isMounted = useRef(false);

    // The answer also arrives after the list was left, e.g. with "back".
    useEffect(() => {
        isMounted.current = true;

        return () => {
            isMounted.current = false;
        };
    }, []);

    // The field was disabled during the request, so it is focused only once
    // the failure is on the screen.
    useEffect(() => {
        if (failures > 0) {
            field.current?.focus();
        }
    }, [failures]);

    function clearErrors() {
        http.clearErrors();
        setFieldError(undefined);
        setError(undefined);
    }

    function changeOpen(nextOpen: boolean) {
        if (!nextOpen) {
            http.reset();
            clearErrors();
        }

        onOpenChange(nextOpen);
    }

    async function propose() {
        clearErrors();

        if (http.data.description.trim() === '') {
            setFieldError(text('missingText'));
            setFailures((count) => count + 1);

            return;
        }

        try {
            const proposal = await http.post(proposeTheme.url());

            // A validation error (422) resolves without a response; the
            // messages are in `http.errors`.
            if (proposal === undefined) {
                setFailures((count) => count + 1);

                return;
            }

            if (!isMounted.current) {
                return;
            }

            setIsOpeningEditor(true);
            router.visit(proposal.url, {
                onFinish: () => setIsOpeningEditor(false),
            });
        } catch (requestError) {
            setError(assistantErrorMessage(requestError, t));
            setFailures((count) => count + 1);
        }
    }

    const isPending = http.processing || isOpeningEditor;

    return (
        <FormDialog
            open={open}
            onOpenChange={changeOpen}
            title={text('title')}
            description={text('description')}
            submitLabel={text('submit')}
            cancelLabel={t('admin.themes.index.cancel')}
            closeLabel={t('actions.close')}
            onSubmit={propose}
            isPending={isPending}
            error={error}
        >
            <TextareaField
                ref={field}
                name="description"
                label={text('text')}
                description={text('textDescription')}
                value={http.data.description}
                onChange={(value) => {
                    http.setData(
                        'description',
                        value.slice(0, DESCRIPTION_MAX),
                    );
                    setFieldError(undefined);
                }}
                error={fieldError ?? http.errors.description}
                rows={3}
                required
                disabled={isPending}
            />
        </FormDialog>
    );
}
