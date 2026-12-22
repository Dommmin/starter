import {
    CheckboxGroupField,
    Collapsible,
    Grid,
    SelectField,
    Stack,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { abilityLabel } from '@/lib/ability-label';
import {
    abilityOf,
    applyLevel,
    isBlocked,
    offeredLevels,
    permissionLevel,
    selectPermissions,
    type OfferedLevel,
} from '@/lib/permission-level';

type Section = App.Data.Admin.Roles.PermissionSectionData;

export type PermissionMatrixProps = {
    sections: Section[];
    selected: string[];
    grantable: string[];
    onChange: (selected: string[]) => void;
    /** Id of the first select, to move focus to it after a rejected save. */
    id: string;
    error?: string;
    disabled: boolean;
    readOnly: boolean;
};

/**
 * What a role may do in each section: one level per section, and the single
 * permissions behind it under the details.
 */
export function PermissionMatrix({
    sections,
    id,
    error,
    ...props
}: PermissionMatrixProps) {
    return (
        <Grid layout="split">
            {sections.map((section, index) => (
                <SectionAccess
                    key={section.id}
                    section={section}
                    id={index === 0 ? id : undefined}
                    error={index === 0 ? error : undefined}
                    {...props}
                />
            ))}
        </Grid>
    );
}

type SectionAccessProps = Omit<PermissionMatrixProps, 'sections' | 'id'> & {
    section: Section;
    id?: string;
};

function SectionAccess({
    section,
    selected,
    grantable,
    onChange,
    id,
    error,
    disabled,
    readOnly,
}: SectionAccessProps) {
    const { t } = useTranslation();
    const level = permissionLevel(section, selected);
    const levels = offeredLevels(section);
    const blocked = readOnly
        ? []
        : levels.filter((name) => isBlocked(section[name], grantable));
    const levelLabel = (name: string) => t(`admin.roles.levels.${name}`);
    const notes = [
        level === 'custom' && t('admin.roles.customHelp'),
        blocked.length > 0 &&
            t('admin.roles.blockedLevels', {
                levels: blocked.map(levelLabel).join(', '),
            }),
    ].filter(Boolean);

    return (
        <Stack gap="tight">
            <SelectField
                id={id}
                name={`access_${section.id}`}
                label={section.label}
                value={level}
                error={error}
                disabled={disabled || readOnly}
                description={notes.join(' ') || undefined}
                onChange={(value) =>
                    onChange(
                        applyLevel(
                            section,
                            selected,
                            value as 'none' | OfferedLevel,
                        ),
                    )
                }
                options={[
                    { value: 'none', label: levelLabel('none') },
                    ...levels.map((name) => ({
                        value: name,
                        label: levelLabel(name),
                        disabled: blocked.includes(name),
                    })),
                    // The state of the selection, not something to choose.
                    ...(level === 'custom'
                        ? [
                              {
                                  value: level,
                                  label: levelLabel(level),
                                  disabled: true,
                              },
                          ]
                        : []),
                ]}
            />
            {/* One permission is the same choice as the level above. */}
            {section.full.length > 1 && (
                <Collapsible
                    trigger={t('admin.roles.details', {
                        section: section.label,
                    })}
                >
                    <CheckboxGroupField
                        name={`permissions_${section.id}`}
                        label={t('admin.roles.permissionsOf', {
                            section: section.label,
                        })}
                        value={section.full.filter((name) =>
                            selected.includes(name),
                        )}
                        disabled={disabled || readOnly}
                        onChange={(ticked) =>
                            onChange(
                                selectPermissions(section, selected, ticked),
                            )
                        }
                        options={section.full.map((name) => ({
                            value: name,
                            label: abilityLabel(t, abilityOf(name)),
                            disabled: isBlocked([name], grantable),
                        }))}
                    />
                </Collapsible>
            )}
        </Stack>
    );
}
