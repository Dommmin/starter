import { useMemo } from 'react';
import { cn } from '@/lib/utils';
import { richTextTypography } from './rich-text-typography';

type EditorAttributesInput = {
    id: string;
    labelId: string;
    describedBy?: string;
    invalid: boolean;
    required: boolean;
    disabled: boolean;
};

/**
 * Attributes of the editable Tiptap surface, shared by the rich text and the
 * markdown editor: identity, accessible name, description and state.
 */
export function useEditorAttributes({
    id,
    labelId,
    describedBy,
    invalid,
    required,
    disabled,
}: EditorAttributesInput) {
    return useMemo(() => {
        const attributes: Record<string, string> = {
            id,
            role: 'textbox',
            'aria-multiline': 'true',
            'aria-labelledby': labelId,
            class: cn(
                // A long body scrolls inside the editor, so the toolbar and
                // the fields below it stay within reach.
                'max-h-[min(32rem,60vh)] min-h-40 overflow-y-auto px-3 py-2 outline-none',
                richTextTypography,
            ),
        };

        if (describedBy) {
            attributes['aria-describedby'] = describedBy;
        }

        if (invalid) {
            attributes['aria-invalid'] = 'true';
        }

        if (required) {
            attributes['aria-required'] = 'true';
        }

        if (disabled) {
            attributes['aria-disabled'] = 'true';
        }

        return { attributes };
    }, [id, labelId, describedBy, invalid, required, disabled]);
}
