import { afterEach } from 'vitest';

/**
 * Warnings are failures, locally and in CI alike (both run `npm test` with vitest.config.js): a
 * test that makes React or a library call console.warn or console.error (a missing key, an
 * invalid prop, an act() warning) fails, with the message, instead of passing with noise in the
 * log. The messages are still printed.
 */
const logged = [];

for (const level of ['warn', 'error']) {
    const original = console[level];
    console[level] = (...args) => {
        logged.push(`console.${level}: ${args.map(String).join(' ')}`);
        original(...args);
    };
}

afterEach(() => {
    if (logged.length > 0) {
        const messages = logged.splice(0).join('\n');
        throw new Error(`This test logged a warning or error, which counts as a failure:\n${messages}`);
    }
});
