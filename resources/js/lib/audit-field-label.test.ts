import { describe, expect, it } from 'vite-plus/test';
import type { TranslationFunction } from '@/i18n';
import { auditFieldLabel } from './audit-field-label';

const labels: Record<string, string> = {
    'admin.revisions.diff.fields.name': 'Nazwa',
    'admin.revisions.diff.fields.title': 'Tytuł',
};

const t = ((key: string) => labels[key] ?? key) as TranslationFunction;

describe('auditFieldLabel', () => {
    it('shows the catalog label of a field', () => {
        expect(auditFieldLabel(t, 'name')).toBe('Nazwa');
    });

    it('names the language of a translated field', () => {
        expect(auditFieldLabel(t, 'pl.title')).toBe('Tytuł (PL)');
    });

    it('keeps a field the catalog does not know as recorded', () => {
        expect(auditFieldLabel(t, 'pl.unknown')).toBe('pl.unknown');
        expect(auditFieldLabel(t, 'revision_x')).toBe('revision_x');
    });
});
