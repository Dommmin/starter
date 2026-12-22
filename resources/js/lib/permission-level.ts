type Section = App.Data.Admin.Roles.PermissionSectionData;

const LEVELS = ['view', 'edit', 'full'] as const;

/** A level of access that a section can offer. */
export type OfferedLevel = (typeof LEVELS)[number];

/** `custom` is a state of the selection, never something to choose. */
export type PermissionLevel = 'none' | OfferedLevel | 'custom';

/** `pages.view_any` → `view_any`. */
export function abilityOf(permission: string): string {
    return permission.slice(permission.indexOf('.') + 1);
}

/**
 * The levels worth choosing: a level contains the lower one, so an empty
 * level or one equal to the lower level would be a second name for the same
 * access.
 */
export function offeredLevels(section: Section): OfferedLevel[] {
    return LEVELS.filter((level, index) => {
        const lower = index === 0 ? 0 : section[LEVELS[index - 1]].length;

        return section[level].length > lower;
    });
}

/** The access that the selection gives to the section. */
export function permissionLevel(
    section: Section,
    selected: string[],
): PermissionLevel {
    const own = section.full.filter((name) => selected.includes(name));

    if (own.length === 0) {
        return 'none';
    }

    return (
        offeredLevels(section).find(
            (level) =>
                section[level].length === own.length &&
                section[level].every((name) => own.includes(name)),
        ) ?? 'custom'
    );
}

/** Replaces the permissions of the section; the others stay. Sorted. */
function withSection(
    section: Section,
    selected: string[],
    permissions: string[],
): string[] {
    const others = selected.filter((name) => !section.full.includes(name));

    return [...new Set([...others, ...permissions])].sort();
}

/** The selection after choosing a level of one section. */
export function applyLevel(
    section: Section,
    selected: string[],
    level: 'none' | OfferedLevel,
): string[] {
    return withSection(
        section,
        selected,
        level === 'none' ? [] : section[level],
    );
}

/** The view permissions that anything else of the section brings. */
function requiredPermissions(section: Section): string[] {
    return section.full.filter(
        (name) =>
            name === `${section.id}.view_any` || name === `${section.id}.view`,
    );
}

/** The selection as the server stores it (`PermissionCatalog::normalize()`). */
export function normalizeSelection(
    sections: Section[],
    selected: string[],
): string[] {
    const names = sections.flatMap((section) => {
        const own = section.full.filter((name) => selected.includes(name));

        return own.length === 0
            ? []
            : [...own, ...requiredPermissions(section)];
    });
    const entersPanel = names.length > 0 || selected.includes('panel.access');

    return [
        ...new Set([...names, ...(entersPanel ? ['panel.access'] : [])]),
    ].sort();
}

/**
 * The selection after ticking or unticking single permissions of one section;
 * `ticked` lists the ticked ones. Mirrors `PermissionCatalog::normalize()`:
 * anything of a section brings its view permissions, so without them nothing
 * of the section stays.
 */
export function selectPermissions(
    section: Section,
    selected: string[],
    ticked: string[],
): string[] {
    const required = requiredPermissions(section);
    const isViewUnticked = required.some(
        (name) => selected.includes(name) && !ticked.includes(name),
    );

    return withSection(
        section,
        selected,
        isViewUnticked || ticked.length === 0 ? [] : [...required, ...ticked],
    );
}

/** Whether a set holds a permission that the actor cannot give. */
export function isBlocked(permissions: string[], grantable: string[]): boolean {
    return permissions.some((name) => !grantable.includes(name));
}
