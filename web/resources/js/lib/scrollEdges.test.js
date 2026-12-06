import { describe, expect, it } from 'vitest';
import { scrollEdges } from './scrollEdges';

/** PB-40: the rail's middle fades at an edge only while there is more to scroll that way. */
describe('scrollEdges', () => {
    it.each([
        ['content that fits', { scrollTop: 0, scrollHeight: 400, clientHeight: 400 }, { start: false, end: false }],
        ['at the top of a longer list', { scrollTop: 0, scrollHeight: 700, clientHeight: 400 }, { start: false, end: true }],
        ['part way down', { scrollTop: 120, scrollHeight: 700, clientHeight: 400 }, { start: true, end: true }],
        ['at the bottom', { scrollTop: 300, scrollHeight: 700, clientHeight: 400 }, { start: true, end: false }],
        ['a pixel of rounding at the bottom', { scrollTop: 299.5, scrollHeight: 700, clientHeight: 400 }, { start: true, end: false }],
    ])('TC-40-S01 %s', (_, box, expected) => {
        expect(scrollEdges(box)).toEqual(expected);
    });
});
