import { ContactForm } from '@/components/contact-form';
import { Dialog } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

export type ContactModalProps = {
    contactForm: App.Data.Contact.ContactFormData;
    onClose: () => void;
};

/** The contact form in a dialog, see `ContactModalLayout`. */
export default function ContactModal({
    contactForm,
    onClose,
}: ContactModalProps) {
    const { t } = useTranslation();

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
            title={t('contact.title')}
            description={t('contact.description')}
            closeLabel={t('contact.close')}
            size="wide"
        >
            <ContactForm contactForm={contactForm} embedded />
        </Dialog>
    );
}
