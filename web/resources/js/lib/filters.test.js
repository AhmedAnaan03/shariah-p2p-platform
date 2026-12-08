import { describe, expect, it } from 'vitest';
import { filterParams, hasActiveFilters, resultLine } from './filters';

describe('filterParams', () => {
    it('keeps other parameters, such as the open tab', () => {
        expect(filterParams('?tab=live', { search: 'van' })).toEqual({ tab: 'live', search: 'van' });
    });

    it('drops blank, "all" and whitespace-only values', () => {
        expect(filterParams('?search=old&status=live', { search: '   ', status: 'all', contract: '' })).toEqual({});
    });

    it('starts again at page 1 when the search or a filter changes (PB-16)', () => {
        expect(filterParams('?page=3&sector=fisheries', { sector: 'retail' })).toEqual({ sector: 'retail' });
        expect(filterParams('?page=2', { search: '' })).toEqual({});
    });

    it('trims the search text and replaces an earlier value', () => {
        expect(filterParams('?status=live', { status: 'rejected', search: '  reef  ' })).toEqual({ status: 'rejected', search: 'reef' });
    });
});

describe('hasActiveFilters', () => {
    it('is true only when one of the bar’s filters is set', () => {
        expect(hasActiveFilters({ tab: 'live' }, ['search', 'status'])).toBe(false);
        expect(hasActiveFilters({ status: 'live' }, ['search', 'status'])).toBe(true);
        expect(hasActiveFilters({}, ['search'])).toBe(false);
    });
});

describe('resultLine', () => {
    it.each([
        // [count, noun, filtered, expected]
        [0, ['campaign', 'campaigns'], true, '0 matching campaigns.'],
        [1, ['campaign', 'campaigns'], true, '1 matching campaign.'],
        [2, ['campaign', 'campaigns'], true, '2 matching campaigns.'],
        [1, ['entry', 'entries'], true, '1 matching entry.'],
        [3, ['entry', 'entries'], true, '3 matching entries.'],
        [0, ['campaign', 'campaigns'], false, '0 campaigns.'],
        [1, ['campaign', 'campaigns'], false, '1 campaign.'],
        [16, ['campaign', 'campaigns'], false, '16 campaigns.'],
    ])('TC-70-17 %i of %j, filtered %s, reads "%s"', (count, noun, filtered, expected) => {
        expect(resultLine(count, noun, filtered)).toBe(expected);
    });
});
