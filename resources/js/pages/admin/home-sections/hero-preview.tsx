import { useState } from 'react';
import { HeroSection } from '@/components/home/hero-section';
import {
    Button,
    Dialog,
    Tabs,
    ViewportPreview,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { NONE, type SectionFormValues } from './section-form-values';

type Props = {
    values: SectionFormValues;
    imageUrl?: string;
};

export function HeroPreview({ values, imageUrl }: Props) {
    const [open, setOpen] = useState(false);
    const { t } = useTranslation();
    const title = t('admin.homeSections.heroLayout.preview');

    return (
        <>
            <Button
                type="button"
                variant="outline"
                onClick={() => setOpen(true)}
            >
                {title}
            </Button>
            <Dialog
                title={title}
                description={t(
                    'admin.homeSections.heroLayout.previewDescription',
                )}
                closeLabel={t('admin.homeSections.heroLayout.close')}
                open={open}
                onOpenChange={setOpen}
                size="wide"
            >
                {open && (
                    <Tabs
                        ariaLabel={t('admin.homeSections.heroLayout.devices')}
                        items={(['mobile', 'desktop'] as const).map(
                            (viewport) => {
                                const label = t(
                                    `admin.homeSections.heroLayout.${viewport}`,
                                );

                                return {
                                    value: viewport,
                                    label,
                                    content: (
                                        <ViewportPreview
                                            viewport={viewport}
                                            title={label}
                                        >
                                            <div id="hero">
                                                <HeroSection
                                                    preview
                                                    content={{
                                                        variant:
                                                            values.variant ===
                                                            NONE
                                                                ? null
                                                                : values.variant,
                                                        title: values.title,
                                                        eyebrow:
                                                            values.eyebrow ||
                                                            null,
                                                        description:
                                                            values.description ||
                                                            null,
                                                        primaryAction:
                                                            previewAction(
                                                                values.primaryTarget,
                                                                values.primaryLabel,
                                                            ),
                                                        secondaryAction:
                                                            previewAction(
                                                                values.secondaryTarget,
                                                                values.secondaryLabel,
                                                            ),
                                                        image: imageUrl
                                                            ? {
                                                                  src: imageUrl,
                                                                  srcset: '',
                                                                  sources: [],
                                                                  width: 1200,
                                                                  height: 800,
                                                              }
                                                            : null,
                                                        imageAlt: '',
                                                        stats: values.stats
                                                            .filter(
                                                                ({
                                                                    value,
                                                                    label,
                                                                }) =>
                                                                    value &&
                                                                    label,
                                                            )
                                                            .map(
                                                                ({
                                                                    value,
                                                                    label,
                                                                }) => ({
                                                                    value:
                                                                        value ??
                                                                        '',
                                                                    label:
                                                                        label ??
                                                                        '',
                                                                }),
                                                            ),
                                                    }}
                                                />
                                            </div>
                                        </ViewportPreview>
                                    ),
                                };
                            },
                        )}
                    />
                )}
            </Dialog>
        </>
    );
}

function previewAction(
    target: string,
    label: string,
): App.Data.Home.HomeLinkData | null {
    return target !== NONE && label.trim() ? { label, url: '#' } : null;
}
