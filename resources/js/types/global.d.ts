import type { Auth } from '@/types/auth';

import type { I18nPayload } from '@/i18n/types';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            locale: string;
            i18n: I18nPayload;
            seo: App.Data.Seo.SeoDefaultsData;
            site: App.Data.Settings.SiteSettingsData;
            /** Visual direction of the installation (`App\Enums\VisualDirection`). */
            direction: App.Enums.VisualDirection;
            /** Active public theme; its colours come with the document. */
            theme: {
                slug: string;
                effect: string | null;
                preview: boolean;
                /** Form of the previewed draft; null for a finished theme. */
                editUrl: string | null;
            };
            /** Whether the custom CSS of the theme is on here (`App\Themes\CustomCssPages`). */
            appliesCustomCss: boolean;
            sidebarOpen: boolean;
            /** Public area only (lazy shared prop). */
            navigation?: App.Data.Navigation.NavigationData;
            /** Public area only (lazy shared prop): cookie banner state. */
            consent?: App.Data.Consent.ConsentData;
            /** Public area, only when the contact dialog asks for it. */
            contactModal?: App.Data.Contact.ContactFormData;
            /** Public area with a configured provider: show the sign-up form. */
            newsletter?: boolean;
            /** Public area, Turnstile on in the panel: public site key of the form challenge. */
            turnstile?: { siteKey: string };
            /** Public area, module on: addresses of the results page and the suggestions. */
            search?: { url: string; suggestionsUrl: string };
            /** Admin area, signed in: the panel menu the user may see. */
            adminMenu?: {
                groups: App.Data.Admin.Menu.AdminMenuGroupData[];
                footer: App.Data.Admin.Menu.AdminMenuItemData[];
            };
            /** Admin area only, when config/modules.php turns something off. */
            disabledModules?: string[];
            /** Present (true) only on the public demo. */
            demo?: boolean;
            [key: string]: unknown;
        };
    }
}
