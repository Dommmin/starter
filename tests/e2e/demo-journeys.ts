import { existsSync, readFileSync } from 'node:fs';

/**
 * What the shared demo specs need to know about a demo set
 * (config/demo.php): one service, optionally the project that links to it,
 * and the pages to look at. Each set brings them in `demo-sets/<key>.json`; `make e2e SET=<key>`
 * picks the set. Paths assume the E2E stack, where English is the default
 * language.
 */
export type DemoJourney = {
    readonly locale: 'en' | 'pl';
    readonly home: string;
    /**
     * Project and its path come together or not at all. A set without
     * projects leaves both out: the journey then goes home → service.
     */
    readonly project?: string;
    readonly projectPath?: string;
    /** Name of the contact link on the service page, when the theme changes it. */
    readonly contactLabel?: string;
    readonly submitLabel?: string;
    readonly pricing?: {
        path: string;
        field: string;
        value: string;
        destination: string;
    };
    readonly service: string;
    readonly servicePath: string;
    /** Further pages of the set for the screenshots. */
    readonly pages: readonly string[];
};

/** Set chosen with `make e2e SET=<key>`; undefined in the full suite. */
export const chosenDemoSet = process.env.E2E_DEMO_SET || undefined;

export const demoSet = chosenDemoSet ?? 'neutral';

export function journeysOf(set: string): readonly DemoJourney[] {
    const file = new URL(`./demo-sets/${set}.json`, import.meta.url);

    if (!existsSync(file)) {
        throw new Error(
            `No journey for the demo set "${set}": add tests/e2e/demo-sets/${set}.json.`,
        );
    }

    const journeys = JSON.parse(readFileSync(file, 'utf8')) as DemoJourney[];

    for (const journey of journeys) {
        if (
            (journey.project === undefined) !==
            (journey.projectPath === undefined)
        ) {
            throw new Error(
                `Journey "${journey.locale}" of the demo set "${set}": give "project" and "projectPath" together or neither.`,
            );
        }
    }

    return journeys;
}
