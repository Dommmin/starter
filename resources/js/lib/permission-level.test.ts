import { describe, expect, it } from 'vite-plus/test';
import {
    abilityOf,
    applyLevel,
    isBlocked,
    normalizeSelection,
    offeredLevels,
    permissionLevel,
    selectPermissions,
} from './permission-level';

type Section = App.Data.Admin.Roles.PermissionSectionData;

const pages: Section = {
    id: 'pages',
    label: 'Pages',
    view: ['pages.view_any', 'pages.view', 'pages.preview'],
    edit: [
        'pages.view_any',
        'pages.view',
        'pages.preview',
        'pages.create',
        'pages.update',
    ],
    full: [
        'pages.view_any',
        'pages.view',
        'pages.preview',
        'pages.create',
        'pages.update',
        'pages.delete',
    ],
};

/** Only one thing to grant: every level is the same. */
const audit: Section = {
    id: 'audit_logs',
    label: 'Audit log',
    view: ['audit_logs.view_any'],
    edit: ['audit_logs.view_any'],
    full: ['audit_logs.view_any'],
};

/** No view permission, so the lower levels are empty. */
const roles: Section = {
    id: 'roles',
    label: 'Roles',
    view: [],
    edit: [],
    full: ['roles.manage'],
};

describe('offeredLevels', () => {
    it('leaves out empty levels and levels equal to a lower one', () => {
        expect(offeredLevels(pages)).toEqual(['view', 'edit', 'full']);
        expect(offeredLevels(audit)).toEqual(['view']);
        expect(offeredLevels(roles)).toEqual(['full']);
    });
});

describe('permissionLevel', () => {
    it('recognizes every level, whatever the order of the names', () => {
        expect(permissionLevel(pages, ['users.view_any'])).toBe('none');
        expect(permissionLevel(pages, [...pages.view].reverse())).toBe('view');
        expect(permissionLevel(pages, pages.edit)).toBe('edit');
        expect(permissionLevel(pages, [...pages.full, 'tags.view'])).toBe(
            'full',
        );
    });

    it('returns the lowest of equal levels', () => {
        expect(permissionLevel(audit, audit.full)).toBe('view');
        expect(permissionLevel(roles, roles.full)).toBe('full');
    });

    it('calls any other set custom', () => {
        expect(permissionLevel(pages, ['pages.view_any'])).toBe('custom');
        expect(permissionLevel(pages, [...pages.view, 'pages.delete'])).toBe(
            'custom',
        );
    });
});

describe('applyLevel', () => {
    it.each(['view', 'edit', 'full'] as const)(
        'sets the %s level and leaves the other sections alone',
        (level) => {
            const selected = ['panel.access', 'pages.delete', 'tags.view'];
            const next = applyLevel(pages, selected, level);

            expect(permissionLevel(pages, next)).toBe(level);
            expect(next).toEqual(
                [...pages[level], 'panel.access', 'tags.view'].sort(),
            );
        },
    );

    it('clears the section with none', () => {
        expect(applyLevel(pages, ['tags.view', ...pages.full], 'none')).toEqual(
            ['tags.view'],
        );
    });
});

describe('selectPermissions', () => {
    it('adds the view permissions of the section to any ticked one', () => {
        expect(
            selectPermissions(pages, ['tags.view'], ['pages.delete']),
        ).toEqual([
            'pages.delete',
            'pages.view',
            'pages.view_any',
            'tags.view',
        ]);
    });

    it('clears the section when one of its view permissions is unticked', () => {
        const without = pages.edit.filter((name) => name !== 'pages.view');

        expect(
            selectPermissions(pages, [...pages.edit, 'tags.view'], without),
        ).toEqual(['tags.view']);
    });

    it('only removes an unticked permission nothing depends on', () => {
        const without = pages.full.filter((name) => name !== 'pages.preview');

        expect(selectPermissions(pages, pages.full, without)).toEqual(
            [...without].sort(),
        );
    });

    it('needs no view permission where the section has none', () => {
        expect(selectPermissions(roles, [], ['roles.manage'])).toEqual([
            'roles.manage',
        ]);
    });
});

describe('isBlocked', () => {
    it('blocks a level with a permission the actor cannot grant', () => {
        expect(isBlocked(pages.view, pages.edit)).toBe(false);
        expect(isBlocked(pages.full, pages.edit)).toBe(true);
    });
});

describe('abilityOf', () => {
    it('is the part after the section', () => {
        expect(abilityOf('pages.view_any')).toBe('view_any');
    });
});

describe('normalizeSelection', () => {
    it('adds what the server adds and drops what it drops', () => {
        expect(
            normalizeSelection(
                [pages, audit, roles],
                ['roles.manage', 'pages.update', 'gone.view'],
            ),
        ).toEqual([
            'pages.update',
            'pages.view',
            'pages.view_any',
            'panel.access',
            'roles.manage',
        ]);
        expect(normalizeSelection([pages], ['panel.access'])).toEqual([
            'panel.access',
        ]);
        expect(normalizeSelection([pages], [])).toEqual([]);
    });
});
