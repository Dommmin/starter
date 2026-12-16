import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vite-plus/test';
import { compositions } from '@/design-system/compositions';

const root = process.cwd();

function sources(directory: string): string[] {
    return readdirSync(join(root, directory), {
        recursive: true,
        encoding: 'utf8',
    })
        .filter((file) => /\.tsx?$/.test(file) && !file.includes('.test.'))
        .map((file) => join(directory, file));
}

describe('compositions', () => {
    it('declares tokens and rules of every composition in its own stylesheet', () => {
        const app = readFileSync(join(root, 'resources/css/app.css'), 'utf8');
        // The theme that uses a composition imports it; app.css stays small.
        expect(app).not.toContain('data-direction');

        for (const name of Object.keys(compositions)) {
            if (name === 'default') {
                continue;
            }

            const file = `resources/css/compositions/${name}.css`;
            expect(existsSync(join(root, file)), file).toBe(true);
            expect(readFileSync(join(root, file), 'utf8')).toContain(
                `html[data-direction='${name}']`,
            );
        }
    });

    it('keeps composition names out of screens and primitives', () => {
        const offenders = [
            'resources/js/pages',
            'resources/js/components',
            'resources/js/design-system/primitives',
        ]
            .flatMap(sources)
            .filter((file) =>
                /data-direction|useVisualDirection/.test(
                    readFileSync(join(root, file), 'utf8'),
                ),
            );

        expect(offenders).toEqual([]);
    });

    it('gives clinic soft corners and an unshadowed outlined card, without fonts', () => {
        expect(compositions).toHaveProperty('clinic');

        const css = readFileSync(
            join(root, 'resources/css/compositions/clinic.css'),
            'utf8',
        );

        expect(css).toContain('--radius: 1rem');
        expect(css).toContain('--control-radius: 1rem');
        expect(css).toContain("[data-slot='hero-glow']");
        expect(css).toContain("[data-slot='card']");
        expect(css).toContain("[data-slot='surface'][data-radius='lg']");
        expect(css).not.toMatch(/--font-/);
        // The focus ring is a separate shadow layer; the button keeps it.
        expect(css).not.toContain("[data-slot='button']");
    });
});
