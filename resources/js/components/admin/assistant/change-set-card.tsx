import { useState } from 'react';
import type { RequestPayload } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    CheckboxGroupField,
    ConfirmDialog,
    DescriptionList,
    Fieldset,
    FormActions,
    Heading,
    Inline,
    ItemList,
    Stack,
    Surface,
    Text,
} from '@/design-system/primitives';
import type { ItemListItem } from '@/design-system/primitives';
import type { TranslationFunction } from '@/i18n';
import { useTranslation } from '@/i18n';
import { auditFieldLabel } from '@/lib/audit-field-label';
import { undo as undoEntry } from '@/routes/admin/change-entries';
import { discard, publish, undo as undoSet } from '@/routes/admin/change-sets';

type ChangeSet = App.Data.ChangeLog.ChangeSetData;
type Entry = App.Data.ChangeLog.ChangeEntryData;

type Conflict = { entryId: number; fields: string[] };

type PublishOutcome = {
    published: number[];
    conflicts: Conflict[];
    refused: { entryId: number; reason: string }[];
    kept: number[];
};

type Flash = {
    undoOutcome?: {
        conflicts?: Conflict[];
        refused?: { entryId: number; reason: string }[];
    };
    publishOutcome?: PublishOutcome;
};

type Dialog =
    | { kind: 'publish' }
    | { kind: 'discard' }
    | { kind: 'undoSet' }
    | { kind: 'force'; entryId: number; title: string };

/**
 * The fields a step changed, as the person reads them: `translations.en.title`
 * → “Title (EN)”; technical keys (visibility, copy bookkeeping) are left out
 * and a label shared by several keys is shown once.
 */
export function fieldLabels(t: TranslationFunction, fields: string[]): string {
    const labels = fields
        .filter((field) => !field.startsWith('_'))
        .map((field) =>
            auditFieldLabel(t, field.replace(/^translations\./, '')),
        );

    return [...new Set(labels)].join(', ');
}

/**
 * The steps one message wrote, with the two decisions of the author: make
 * the drafts visible or throw them away. Nothing goes live without the
 * click on "publish".
 */
export function ChangeSetCard({
    changeSet,
    isRunActive,
}: {
    changeSet: ChangeSet;
    isRunActive: boolean;
}) {
    const { t } = useTranslation();
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [conflicts, setConflicts] = useState<Conflict[]>([]);
    const [undoSkipped, setUndoSkipped] = useState(0);
    const [outcome, setOutcome] = useState<PublishOutcome | null>(null);
    const [serverError, setServerError] = useState<string | null>(null);
    const [dialog, setDialog] = useState<Dialog | null>(null);
    const [enabledSections, setEnabledSections] = useState<string[]>([]);

    // A publish that handled nothing leaves the set open on the server: the
    // card keeps its status and its actions and lists what was skipped. An
    // entry kept as a draft counts as handled.
    const isPublished =
        outcome !== null &&
        outcome.published.length + (outcome.kept ?? []).length > 0;
    const isOpen = changeSet.status === 'open' && !isPublished;
    const actionsDisabled = isRunActive || isSubmitting;

    const statusKey = isPublished ? 'published' : changeSet.status;
    const publishConflictIds = new Set(
        (outcome?.conflicts ?? []).map((conflict) => conflict.entryId),
    );
    const keptIds = new Set(outcome?.kept ?? []);
    const publishRefusedIds = new Set(
        (outcome?.refused ?? []).map((refusal) => refusal.entryId),
    );
    const skippedCount =
        (outcome?.conflicts.length ?? 0) + (outcome?.refused.length ?? 0);
    const statusLabels: Record<ChangeSet['status'], string> = {
        open: t('admin.assistant.chat.set.status.open'),
        published: t('admin.assistant.chat.set.status.published'),
        discarded: t('admin.assistant.chat.set.status.discarded'),
    };

    function post(
        url: string,
        data: RequestPayload,
        onSuccess?: (flash: Flash) => void,
    ) {
        setIsSubmitting(true);
        setServerError(null);

        // The dialog stays open, with its pending state, until the request
        // is done; closing it earlier would swap its question for another.
        router.post(url, data, {
            preserveScroll: true,
            // The outcome comes as flash data also when the server answers
            // with a conflict (an error response), so it is read here and
            // not in `onSuccess`.
            onFlash: (flash) => onSuccess?.((flash ?? {}) as Flash),
            onError: (errors) => {
                // A conflict is shown by the conflicts alert with its own
                // "undo anyway" action, not as a failure.
                if (errors.conflicts !== undefined) {
                    return;
                }

                setServerError(
                    Object.values(errors)[0] ??
                        t('admin.assistant.chat.set.failed'),
                );
            },
            onFinish: () => {
                setIsSubmitting(false);
                setDialog(null);
            },
        });
    }

    function undoStep(entry: Entry, force = false) {
        post(undoEntry.url(entry.id), force ? { force: true } : {}, (flash) =>
            setConflicts(flash.undoOutcome?.conflicts ?? []),
        );
    }

    const canUndoSet =
        (changeSet.status === 'published' || isPublished) &&
        changeSet.undoneAt === null &&
        changeSet.entries.some(
            (entry) => entry.undoneAt === null && !entry.pruned,
        );

    const conflictIds = new Set(conflicts.map((conflict) => conflict.entryId));

    // Sections that exist and are off: only the person turns them on.
    const offSections = changeSet.homeSections.filter(
        (section) => !section.enabled,
    );

    // What a settings proposal changes, shown before it goes live: the
    // person publishes the values, not only the names of the fields.
    const settingsEntries = changeSet.entries.filter(
        (entry) =>
            entry.settingsChanges.length > 0 &&
            entry.undoneAt === null &&
            !entry.pruned,
    );
    const emptyValue = t('admin.assistant.chat.set.settingsEmpty');

    const items: ItemListItem[] = changeSet.entries.map((entry) => {
        const isSettled = entry.undoneAt !== null || entry.pruned;

        return {
            id: String(entry.id),
            lead: (
                <Badge
                    tone={entry.operation === 'create' ? 'primary' : 'neutral'}
                >
                    {t(
                        entry.operation === 'create'
                            ? 'admin.assistant.chat.set.added'
                            : 'admin.assistant.chat.set.changed',
                    )}
                </Badge>
            ),
            content: (
                <>
                    <Text as="span" tone={isSettled ? 'muted' : 'default'}>
                        {entry.title}
                    </Text>
                    {fieldLabels(t, entry.changedFields) !== '' && (
                        <Text as="span" variant="caption" tone="muted">
                            {t('admin.assistant.chat.set.fields', {
                                fields: fieldLabels(t, entry.changedFields),
                            })}
                        </Text>
                    )}
                    {entry.undoneAt !== null && (
                        <Badge tone="outline">
                            {t('admin.assistant.chat.set.undone')}
                        </Badge>
                    )}
                    {entry.pruned && (
                        <Badge tone="outline">
                            {t('admin.assistant.chat.set.pruned')}
                        </Badge>
                    )}
                    {keptIds.has(entry.id) && (
                        <Badge tone="outline">
                            {t('admin.assistant.chat.set.keptDraft')}
                        </Badge>
                    )}
                    {publishConflictIds.has(entry.id) && (
                        <Badge tone="danger">
                            {t('admin.assistant.chat.set.publishConflict')}
                        </Badge>
                    )}
                    {publishRefusedIds.has(entry.id) && (
                        <Badge tone="danger">
                            {t('admin.assistant.chat.set.publishRefused')}
                        </Badge>
                    )}
                </>
            ),
            end: isSettled ? undefined : (
                <Inline gap="tight" align="center">
                    {entry.editUrl && (
                        <Button
                            variant="ghost"
                            size="sm"
                            href={entry.editUrl}
                            ariaLabel={t('admin.assistant.chat.set.openNamed', {
                                title: entry.title,
                            })}
                        >
                            {t('admin.assistant.chat.set.open')}
                        </Button>
                    )}
                    {conflictIds.has(entry.id) ? (
                        <Button
                            variant="ghost"
                            size="sm"
                            disabled={actionsDisabled}
                            onClick={() =>
                                setDialog({
                                    kind: 'force',
                                    entryId: entry.id,
                                    title: entry.title,
                                })
                            }
                        >
                            {t('admin.assistant.chat.set.force')}
                        </Button>
                    ) : (
                        <Button
                            variant="ghost"
                            size="sm"
                            disabled={actionsDisabled}
                            ariaLabel={t('admin.assistant.chat.set.undoNamed', {
                                title: entry.title,
                            })}
                            onClick={() => undoStep(entry)}
                        >
                            {t('admin.assistant.chat.set.undo')}
                        </Button>
                    )}
                </Inline>
            ),
        };
    });

    return (
        <Surface border padding="compact" as="section">
            <Stack gap="default">
                <Stack gap="tight">
                    <Inline gap="tight" align="center" wrap>
                        <Heading level={2} variant="group">
                            {t('admin.assistant.chat.set.title')}
                        </Heading>
                        <Badge
                            tone={
                                changeSet.status === 'published' || isPublished
                                    ? 'success'
                                    : 'neutral'
                            }
                        >
                            {statusLabels[statusKey]}
                        </Badge>
                    </Inline>
                    {changeSet.summary && (
                        <Text tone="muted">{changeSet.summary}</Text>
                    )}
                </Stack>

                {outcome && !isPublished && (
                    <Alert
                        tone="danger"
                        title={t('admin.assistant.chat.set.nothingPublished')}
                        description={t(
                            'admin.assistant.chat.set.publishedSkipped',
                            { count: skippedCount },
                        )}
                    />
                )}

                {outcome && isPublished && outcome.published.length > 0 && (
                    <Alert
                        tone="success"
                        title={t('admin.assistant.chat.set.published', {
                            count: outcome.published.length,
                        })}
                        description={
                            skippedCount > 0
                                ? t(
                                      'admin.assistant.chat.set.publishedSkipped',
                                      { count: skippedCount },
                                  )
                                : undefined
                        }
                    />
                )}

                {conflicts.length > 0 && (
                    <Alert
                        tone="danger"
                        title={t('admin.assistant.chat.set.conflicts')}
                        description={t(
                            'admin.assistant.chat.set.conflictsHint',
                        )}
                    />
                )}

                {undoSkipped > 0 && (
                    <Alert
                        tone="danger"
                        title={t(
                            'admin.assistant.chat.set.undoSetSkipped',
                            {},
                            undoSkipped,
                        )}
                    />
                )}

                {serverError && <Alert tone="danger" title={serverError} />}

                <ItemList items={items} />

                {settingsEntries.map((entry) => (
                    <Fieldset
                        key={entry.id}
                        legend={t(
                            isOpen
                                ? 'admin.assistant.chat.set.settingsChangesTitle'
                                : 'admin.assistant.chat.set.settingsChangesNeutralTitle',
                        )}
                    >
                        <DescriptionList
                            emptyValuePlaceholder={emptyValue}
                            items={entry.settingsChanges.map((change) => ({
                                id: change.field,
                                label: auditFieldLabel(
                                    t,
                                    change.field.replace(/^translations\./, ''),
                                ),
                                value: t(
                                    'admin.assistant.chat.set.settingsChange',
                                    {
                                        before: change.before ?? emptyValue,
                                        after: change.after ?? emptyValue,
                                    },
                                ),
                            }))}
                        />
                    </Fieldset>
                ))}

                {isOpen && offSections.length > 0 && (
                    <CheckboxGroupField
                        name="enable_home_sections"
                        label={t('admin.assistant.chat.set.homeSectionsTitle')}
                        description={t(
                            'admin.assistant.chat.set.homeSectionsHint',
                        )}
                        value={enabledSections}
                        onChange={setEnabledSections}
                        disabled={actionsDisabled}
                        options={offSections.map((section) => ({
                            value: String(section.id),
                            label: t(
                                `admin.homeSections.types.${section.type}`,
                            ),
                        }))}
                    />
                )}

                {canUndoSet && (
                    <FormActions align="end">
                        <Button
                            variant="outline"
                            disabled={actionsDisabled}
                            onClick={() => setDialog({ kind: 'undoSet' })}
                        >
                            {t('admin.assistant.chat.set.undoSet')}
                        </Button>
                    </FormActions>
                )}

                {isOpen && (
                    <FormActions align="between">
                        <Button
                            variant="outline"
                            disabled={actionsDisabled}
                            onClick={() => setDialog({ kind: 'discard' })}
                        >
                            {t('admin.assistant.chat.set.discard')}
                        </Button>
                        <Button
                            disabled={actionsDisabled}
                            onClick={() => setDialog({ kind: 'publish' })}
                        >
                            {t('admin.assistant.chat.set.publish')}
                        </Button>
                    </FormActions>
                )}
            </Stack>

            <ConfirmDialog
                open={dialog !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDialog(null);
                    }
                }}
                title={t(
                    dialog?.kind === 'publish'
                        ? 'admin.assistant.chat.set.publishConfirmTitle'
                        : dialog?.kind === 'discard'
                          ? 'admin.assistant.chat.set.discardConfirmTitle'
                          : dialog?.kind === 'undoSet'
                            ? 'admin.assistant.chat.set.undoSetConfirmTitle'
                            : 'admin.assistant.chat.set.forceConfirmTitle',
                )}
                description={t(
                    dialog?.kind === 'publish'
                        ? 'admin.assistant.chat.set.publishConfirmDescription'
                        : dialog?.kind === 'discard'
                          ? 'admin.assistant.chat.set.discardConfirmDescription'
                          : dialog?.kind === 'undoSet'
                            ? 'admin.assistant.chat.set.undoSetConfirmDescription'
                            : 'admin.assistant.chat.set.forceConfirmDescription',
                    dialog?.kind === 'force' ? { title: dialog.title } : {},
                )}
                confirmLabel={t(
                    dialog?.kind === 'publish'
                        ? 'admin.assistant.chat.set.publishConfirm'
                        : dialog?.kind === 'discard'
                          ? 'admin.assistant.chat.set.discardConfirm'
                          : dialog?.kind === 'undoSet'
                            ? 'admin.assistant.chat.set.undoSetConfirm'
                            : 'admin.assistant.chat.set.forceConfirm',
                )}
                cancelLabel={t('admin.assistant.chat.set.cancel')}
                closeLabel={t('admin.assistant.chat.set.close')}
                tone={dialog?.kind === 'publish' ? 'default' : 'destructive'}
                isPending={isSubmitting}
                onConfirm={() => {
                    if (dialog?.kind === 'publish') {
                        post(
                            publish.url(changeSet.id),
                            enabledSections.length > 0
                                ? {
                                      enable_home_sections:
                                          enabledSections.map(Number),
                                  }
                                : {},
                            (flash) => {
                                setOutcome(
                                    flash.publishOutcome ?? {
                                        published: [],
                                        conflicts: [],
                                        refused: [],
                                        kept: [],
                                    },
                                );
                                setConflicts([]);
                            },
                        );
                    } else if (dialog?.kind === 'discard') {
                        post(discard.url(changeSet.id), {}, (flash) =>
                            setConflicts(flash.undoOutcome?.conflicts ?? []),
                        );
                    } else if (dialog?.kind === 'undoSet') {
                        post(undoSet.url(changeSet.id), {}, (flash) => {
                            const conflicts =
                                flash.undoOutcome?.conflicts ?? [];

                            setConflicts(conflicts);
                            setUndoSkipped(
                                conflicts.length +
                                    (flash.undoOutcome?.refused ?? []).length,
                            );
                        });
                    } else if (dialog?.kind === 'force') {
                        const entry = changeSet.entries.find(
                            (candidate) => candidate.id === dialog.entryId,
                        );

                        if (entry) {
                            undoStep(entry, true);
                        }
                    }
                }}
            />
        </Surface>
    );
}
