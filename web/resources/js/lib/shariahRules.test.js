import { describe, expect, it } from 'vitest';
import { changeRows, confirmConsequence, CONTRACT_SWITCHES, RULES_COPY, toggle, versionLine } from './shariahRules';

const SECTORS = [
    { value: 'agriculture', label: 'Agriculture' },
    { value: 'alcohol_tobacco', label: 'Alcohol and tobacco' },
    { value: 'tourism', label: 'Tourism and hospitality' },
];
const CURRENT = { prohibited_sectors: ['alcohol_tobacco'], allowed_contracts: ['murabahah', 'mudarabah'] };

// The design system's banned words, as whole words (3-Content.md).
const SHARIAH_BANNED = /\b(interest|guarantee[sd]?)\b/i;
const MUDARABAH_BANNED = /\b(owed?|owes|instalments?|installments?|late|repay\w*)\b/i;

/** PB-32: the admin's Shariah rules page. */
describe('changeRows', () => {
    it('TC-32-J01 gives no rows when nothing changed', () => {
        expect(changeRows(CURRENT, { ...CURRENT }, SECTORS)).toEqual([]);
    });

    it('TC-32-J02 names newly prohibited and allowed-again sectors by their labels', () => {
        const draft = { ...CURRENT, prohibited_sectors: ['tourism', 'agriculture'] };
        expect(changeRows(CURRENT, draft, SECTORS)).toEqual([
            ['Newly prohibited', 'Tourism and hospitality, Agriculture'],
            ['Allowed again', 'Alcohol and tobacco'],
        ]);
    });

    it('TC-32-J03 names contracts switched off and on', () => {
        expect(changeRows(CURRENT, { ...CURRENT, allowed_contracts: ['murabahah'] }, SECTORS)).toEqual([['Switched off', 'Mudarabah']]);
        expect(changeRows({ ...CURRENT, allowed_contracts: ['murabahah'] }, CURRENT, SECTORS)).toEqual([['Switched on', 'Mudarabah']]);
    });
});

describe('toggle', () => {
    const order = ['murabahah', 'mudarabah'];

    it('TC-32-J04 adds a value in list order, once', () => {
        expect(toggle(['mudarabah'], 'murabahah', true, order)).toEqual(['murabahah', 'mudarabah']);
        expect(toggle(['murabahah'], 'murabahah', true, order)).toEqual(['murabahah']);
    });

    it('TC-32-J05 removes a value', () => {
        expect(toggle(['murabahah', 'mudarabah'], 'murabahah', false, order)).toEqual(['mudarabah']);
    });
});

describe('versionLine and confirmConsequence', () => {
    it('TC-32-J22 the card subtitle names the version, date, time and who saved it (no one for version 1)', () => {
        expect(versionLine(3, '2 Dec 2026', '15:48', 'Aminath Nashwa')).toBe('Version 3, saved 2 Dec 2026 at 15:48 by Aminath Nashwa');
        expect(versionLine(1, '2 Dec 2026', '09:00', null)).toBe('Version 1, saved 2 Dec 2026 at 09:00');
    });

    it('TC-32-J23 the confirm dialog names the version the save creates', () => {
        expect(confirmConsequence(4)).toMatch(/^This creates version 4 of the rules\./);
    });
});

describe('wording', () => {
    it('TC-32-J06 never says interest or guaranteed, and the Mudarabah text never speaks of a debt', () => {
        const all = [...Object.values(RULES_COPY), confirmConsequence(4), ...Object.values(CONTRACT_SWITCHES).flatMap((c) => [c.label, c.description])];
        all.forEach((text) => expect(text).not.toMatch(SHARIAH_BANNED));
        expect(`${CONTRACT_SWITCHES.mudarabah.label} ${CONTRACT_SWITCHES.mudarabah.description}`).not.toMatch(MUDARABAH_BANNED);
    });
});
