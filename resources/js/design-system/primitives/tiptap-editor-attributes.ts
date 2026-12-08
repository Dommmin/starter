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
            class: cn('min-h-40 px-3 py-2 outline-none', richTextTypography),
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
