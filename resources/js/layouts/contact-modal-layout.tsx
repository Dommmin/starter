import { router, usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import type { ContactModalProps } from '@/components/contact-modal';
import { contactLinkToOpen } from '@/lib/contact-link';

type ModalComponent = (props: ContactModalProps) => ReactNode;

type Opened = {
    Modal: ModalComponent;
    contactForm: App.Data.Contact.ContactFormData;
    path: string;
};

/**
 * Opens the contact form over the current page instead of taking the visitor
 * to the home page. Every link to `#contact` is covered (menu, buttons, links
 * in the text). Only this listener is part of the entry chunk: the dialog and
 * the form's server state load on the first click, and if either fails the
 * link is followed as usual.
 */
export default function ContactModalLayout({
    children,
}: {
    children: ReactNode;
}) {
    const path = usePage().url.split(/[?#]/)[0];
    const [opened, setOpened] = useState<Opened | null>(null);

    useEffect(() => {
        let isLoading = false;

        function open(event: MouseEvent): void {
            const href = contactLinkToOpen(event);

            if (href === null) {
                return;
            }

            event.preventDefault();

            if (isLoading) {
                return;
            }

            isLoading = true;
            const from = window.location.pathname;
            const follow = () => {
                window.location.assign(href);

                return false;
            };
            const modal = import('@/components/contact-modal');

            router.reload({
                only: ['contactModal'],
                onSuccess: (page) => {
                    const contactForm = page.props.contactModal;

                    if (!contactForm) {
                        follow();

                        return;
                    }

                    modal
                        .then((module) =>
                            setOpened({
                                Modal: module.default,
                                contactForm,
                                path: from,
                            }),
                        )
                        .catch(follow);
                },
                onHttpException: follow,
                onNetworkError: follow,
                onFinish: () => {
                    isLoading = false;
                },
            });
        }

        // Capture phase: runs before the Inertia link starts its visit.
        document.addEventListener('click', open, true);

        return () => document.removeEventListener('click', open, true);
    }, []);

    // Leaving the page closes the dialog.
    if (opened && opened.path !== path) {
        setOpened(null);
    }

    return (
        <>
            {children}
            {opened && (
                <opened.Modal
                    contactForm={opened.contactForm}
                    onClose={() => setOpened(null)}
                />
            )}
        </>
    );
}
