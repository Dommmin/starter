import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useId, useRef, useState } from 'react';
import {
    Alert,
    Badge,
    Button,
    ConfirmDialog,
    ConflictDialog,
    PageHeader,
    ResourceForm,
    SelectField,
    Stack,
} from '@/design-system/primitives';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import { useTranslation } from '@/i18n';
import { normalizeSelection } from '@/lib/permission-level';
import {
    create,
    destroy,
    edit,
    index,
    store,
    update,
} from '@/routes/admin/roles';
import { PermissionMatrix } from './permission-matrix';

type EditorProps = App.Data.Admin.Roles.RoleEditorData;

type SavedRole = App.Data.Admin.Roles.RoleFormData;

type FormValues = {
    name: string;
    permissions: string[];
};

/** Errors with a place of their own; any other goes above the form. */
const FIELD_ERRORS = ['conflict', 'name', 'permissions', 'role'];

/** Value of “Start from” without a role; the others are role ids. */
const NO_TEMPLATE = 'none';

function isSame(first: string[], second: string[]): boolean {
    return (
        first.length === second.length &&
        first.every((name) => second.includes(name))
    );
}

/** The name as the server stores it (`Str::squish()`). */
function squish(name: string): string {
    return name.trim().replace(/\s+/g, ' ');
}

export type RoleFormProps = {
    editor: EditorProps;
    /** Id of the role to copy into a new one (`?from=`). */
    copyFrom?: string | null;
};

/**
 * Shared create/edit screen of a role: its name and the access to each
 * section. A role the user may not change is shown the same way, disabled,
 * with the reason. Mutations may first ask for the password (423 handled
 * globally by PasswordConfirmationModal).
 */
export function RoleForm({ editor, copyFrom = null }: RoleFormProps) {
    const { role, can, templates } = editor;
    const { t } = useTranslation();
    const findTemplate = (value: string | null) =>
        templates.find((candidate) => candidate.value === value);
    const copied = findTemplate(copyFrom);
    const form = useForm<FormValues>({
        name: role?.builtIn
            ? t(`admin.users.role.${role.name}`)
            : (role?.name ?? ''),
        permissions: role?.permissions ?? copied?.permissions ?? [],
    });
    const [template, setTemplate] = useState(copied?.value ?? NO_TEMPLATE);
    const [nextTemplate, setNextTemplate] = useState<string | null>(null);
    // Taken from the page, not from the form: a save repeated after the
    // password prompt does not run the callbacks of the form.
    const errors = usePage().props.errors as Partial<Record<string, string>>;
    // A rejected save reloads the props too, so the version the user really
    // edited is kept until a save succeeds.
    const [version, setVersion] = useState(role?.version);
    const { setData, setDefaults } = form;
    const [isConflictOpen, setIsConflictOpen] = useState(false);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const firstAccessId = useId();
    const templateRef = useRef<HTMLButtonElement>(null);

    const generalErrors = Object.entries(errors)
        .filter(([key]) => !FIELD_ERRORS.includes(key))
        .map(([, message]) => message ?? '')
        .filter((message) => message !== '');
    const isAccessRejected = Boolean(errors.permissions) && !errors.name;
    const isDeletable = role !== null && can.delete && role.usersCount === 0;

    useUnsavedChangesGuard(form.isDirty, t('admin.roles.unsavedChanges'));

    useEffect(() => {
        if (errors.conflict) {
            setIsConflictOpen(true);
        }
    }, [errors]);

    useEffect(() => {
        // ResourceForm focuses its own fields only; the access is not one.
        if (isAccessRejected && !form.processing) {
            document.getElementById(firstAccessId)?.focus();
        }
    }, [errors, isAccessRejected, form.processing, firstAccessId]);

    // The content decides, not the lack of errors: after a conflict any
    // refresh of the page clears them, and the other person's version must
    // not be taken over.
    const savedRole =
        role !== null &&
        role.version !== version &&
        role.name === squish(form.data.name) &&
        isSame(
            role.permissions,
            normalizeSelection(editor.sections, form.data.permissions),
        )
            ? role
            : null;

    useEffect(() => {
        if (savedRole !== null) {
            const { name, permissions } = savedRole;

            setVersion(savedRole.version);
            setData({ name, permissions });
            setDefaults({ name, permissions });
        }
    }, [savedRole, setData, setDefaults]);

    // The select is still closing when the question opens, so the dialog has
    // nothing to give the focus back to.
    useEffect(() => {
        const trigger = templateRef.current;

        if (nextTemplate !== null) {
            return () => trigger?.focus();
        }
    }, [nextTemplate]);

    function applyTemplate(value: string) {
        setTemplate(value);
        setNextTemplate(null);
        form.setData((data) => ({
            ...data,
            permissions: findTemplate(value)?.permissions ?? [],
        }));
    }

    function chooseTemplate(value: string) {
        const untouched = findTemplate(template)?.permissions ?? [];

        if (isSame(form.data.permissions, untouched)) {
            applyTemplate(value);
        } else {
            setNextTemplate(value);
        }
    }

    function submit() {
        form.transform((data) => ({
            ...data,
            ...(role !== null ? { version } : {}),
        }));

        form.submit(role === null ? store() : update(role.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                const saved = page.props.role as SavedRole | null | undefined;

                // The server may have changed what was sent (spaces in the
                // name, view permissions); that is no change of someone else.
                if (role !== null && saved) {
                    const { name, permissions } = saved;

                    setVersion(saved.version);
                    setData({ name, permissions });
                    setDefaults({ name, permissions });
                }
            },
        });
    }

    function reloadLatest() {
        if (role !== null) {
            setIsConflictOpen(false);
            router.visit(edit.url(role.id), { preserveState: false });
        }
    }

    function confirmDelete() {
        if (role === null) {
            return;
        }

        // Closed before the answer, for the same reason as `errors` above.
        setIsDeleteOpen(false);
        router.delete(destroy.url(role.id));
    }

    return (
        <Stack gap="relaxed">
            <PageHeader
                density="compact"
                badge={
                    role?.builtIn ? (
                        <Badge>{t('admin.roles.builtIn')}</Badge>
                    ) : undefined
                }
                title={
                    role === null
                        ? t('admin.roles.createTitle')
                        : t('admin.roles.editTitle', {
                              name: role.builtIn
                                  ? t(`admin.users.role.${role.name}`)
                                  : role.name,
                          })
                }
                description={
                    role === null
                        ? t('admin.roles.createDescription')
                        : [
                              t('admin.roles.usage', {}, role.usersCount),
                              can.delete && !isDeletable
                                  ? t('admin.roles.deleteHint')
                                  : '',
                          ]
                              .join(' ')
                              .trim()
                }
                actions={
                    role !== null && (
                        <>
                            {can.copy && (
                                <Button
                                    variant="outline"
                                    href={create({ query: { from: role.id } })}
                                >
                                    {t('admin.roles.actionCopy')}
                                </Button>
                            )}
                            {isDeletable && (
                                <Button
                                    variant="ghost"
                                    onClick={() => setIsDeleteOpen(true)}
                                >
                                    {t('admin.roles.delete')}
                                </Button>
                            )}
                        </>
                    )
                }
            />

            {editor.readOnlyReason && (
                <Alert
                    title={[
                        t(`admin.roles.readOnly.${editor.readOnlyReason}`),
                        editor.readOnlyReason === 'built_in' && can.copy
                            ? t('admin.roles.copyAdvice')
                            : '',
                    ]
                        .join(' ')
                        .trim()}
                />
            )}

            {copyFrom !== null && !copied && (
                <Alert title={t('admin.roles.copyNotAllowed')} />
            )}

            {errors.role && <Alert tone="danger" title={errors.role} />}

            {generalErrors.length > 0 && (
                <Alert
                    tone="danger"
                    title={t('admin.roles.errorSummaryTitle')}
                    description={generalErrors.join(' ')}
                />
            )}

            <ResourceForm<{ name: string }>
                stickyActions
                values={{ name: form.data.name }}
                errors={errors}
                onChange={(_, name) =>
                    form.setData((data) => ({ ...data, name }))
                }
                onSubmit={submit}
                readOnly={!can.update}
                isPending={form.processing}
                cancelHref={index()}
                labels={{
                    submit: form.processing
                        ? t('admin.roles.saving')
                        : t('admin.roles.save'),
                    cancel: can.update
                        ? t('admin.roles.cancel')
                        : t('admin.roles.backToList'),
                    errorSummaryTitle: t('admin.roles.errorSummaryTitle'),
                }}
                sections={[
                    {
                        id: 'role',
                        title: t('admin.roles.nameSection'),
                        fields: [
                            {
                                type: 'text',
                                name: 'name',
                                label: t('admin.roles.fields.name'),
                                hint: can.update
                                    ? t('admin.roles.fields.nameHelp')
                                    : undefined,
                                autoComplete: 'off',
                                required: can.update,
                            },
                        ],
                        footer: role === null && (
                            <SelectField
                                ref={templateRef}
                                name="template"
                                label={t('admin.roles.fields.template')}
                                description={t(
                                    'admin.roles.fields.templateHelp',
                                )}
                                value={template}
                                disabled={form.processing}
                                onChange={chooseTemplate}
                                options={[
                                    {
                                        value: NO_TEMPLATE,
                                        label: t(
                                            'admin.roles.fields.templateEmpty',
                                        ),
                                    },
                                    ...templates.map(({ value, label }) => ({
                                        value,
                                        label,
                                    })),
                                ]}
                            />
                        ),
                    },
                    {
                        id: 'access',
                        title: t('admin.roles.accessSection'),
                        description: t('admin.roles.accessDescription'),
                        fields: [],
                        footer: (
                            <PermissionMatrix
                                id={firstAccessId}
                                sections={editor.sections}
                                grantable={editor.grantable}
                                selected={form.data.permissions}
                                onChange={(permissions) =>
                                    form.setData((data) => ({
                                        ...data,
                                        permissions,
                                    }))
                                }
                                // Gone while saving, so that the same error
                                // is announced again.
                                error={
                                    form.processing
                                        ? undefined
                                        : errors.permissions
                                }
                                disabled={form.processing}
                                readOnly={!can.update}
                            />
                        ),
                    },
                ]}
            />

            <ConfirmDialog
                open={nextTemplate !== null}
                onOpenChange={() => setNextTemplate(null)}
                title={t('admin.roles.replaceTitle')}
                description={t('admin.roles.replaceDescription')}
                confirmLabel={t('admin.roles.replaceConfirm')}
                cancelLabel={t('admin.roles.cancel')}
                closeLabel={t('actions.close')}
                onConfirm={() => {
                    if (nextTemplate !== null) {
                        applyTemplate(nextTemplate);
                    }
                }}
            />

            <ConflictDialog
                open={isConflictOpen}
                onOpenChange={setIsConflictOpen}
                title={t('admin.roles.conflictTitle')}
                description={t('admin.roles.conflictDescription')}
                reloadLabel={t('admin.roles.conflictReload')}
                onReload={reloadLatest}
                overwriteLabel={t('admin.roles.cancel')}
                onOverwrite={() => setIsConflictOpen(false)}
            />

            <ConfirmDialog
                open={isDeleteOpen}
                onOpenChange={setIsDeleteOpen}
                title={t('admin.roles.deleteTitle')}
                description={t('admin.roles.deleteDescription')}
                confirmLabel={t('admin.roles.deleteConfirm')}
                cancelLabel={t('admin.roles.cancel')}
                closeLabel={t('actions.close')}
                tone="destructive"
                onConfirm={confirmDelete}
            />
        </Stack>
    );
}
