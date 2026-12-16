/**
 * What the shared demo specs need to know about a demo set
 * (config/demo.php): one project, one service it links to, and the pages to
 * look at. `make e2e SET=<key>` picks the set. Paths assume the E2E stack,
 * where English is the default language.
 */
export type DemoJourney = {
    readonly locale: 'en' | 'pl';
    readonly home: string;
    readonly project: string;
    readonly projectPath: string;
    readonly service: string;
    readonly servicePath: string;
    /** Further pages of the set for the screenshots. */
    readonly pages: readonly string[];
};

const demoJourneys: Readonly<Record<string, readonly DemoJourney[]>> = {
    neutral: [
        {
            locale: 'en',
            home: '/',
            project: 'Riverside office',
            projectPath: '/projects/riverside-office',
            service: 'Consulting',
            servicePath: '/services/consulting',
            pages: [],
        },
        {
            locale: 'pl',
            home: '/pl',
            project: 'Biuro nad rzeką',
            projectPath: '/pl/projects/biuro-nad-rzeka',
            service: 'Doradztwo',
            servicePath: '/pl/services/doradztwo',
            pages: [],
        },
    ],
    forma: [
        {
            locale: 'en',
            home: '/',
            project: 'House by the forest, 186 m²',
            projectPath: '/projects/house-by-the-forest',
            service: 'Interior design',
            servicePath: '/services/interior-design',
            pages: ['/studio', '/contact'],
        },
        {
            locale: 'pl',
            home: '/pl',
            project: 'Dom pod lasem, 186 m²',
            projectPath: '/pl/projects/dom-pod-lasem',
            service: 'Projekt wnętrza',
            servicePath: '/pl/services/projekt-wnetrza',
            pages: ['/pl/studio', '/pl/kontakt'],
        },
    ],
};

/** Set chosen with `make e2e SET=<key>`; undefined in the full suite. */
export const chosenDemoSet = process.env.E2E_DEMO_SET || undefined;

export const demoSet = chosenDemoSet ?? 'neutral';

export function journeysOf(set: string): readonly DemoJourney[] {
    const journeys = demoJourneys[set];

    if (!journeys) {
        throw new Error(
            `No journey for the demo set "${set}" in demo-journeys.ts.`,
        );
    }

    return journeys;
}
