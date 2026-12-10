import { expect, test, vi } from 'vitest';

test('keeps the first page and campaign while the visitor moves on', async () => {
    vi.resetModules();
    const { rememberVisitStart, visitSource } = await import('./visit-source');

    window.history.replaceState(null, '', '/articles/prices?utm_source=ads');
    rememberVisitStart();
    window.history.replaceState(null, '', '/contact');
    rememberVisitStart();

    expect(visitSource()).toMatchObject({
        landing: '/articles/prices',
        utm_source: 'ads',
        page: '/contact',
    });
});
