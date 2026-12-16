import { existsSync, readFileSync } from 'node:fs';

/**
 * What the shared demo specs need to know about a demo set
 * (config/demo.php): one project, one service it links to, and the pages to
 * look at. Each set brings them in `demo-sets/<key>.json`; `make e2e SET=<key>`
 * picks the set. Paths assume the E2E stack, where English is the default
 * language.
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

    return JSON.parse(readFileSync(file, 'utf8')) as DemoJourney[];
}
