import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import {
    duration,
    ease,
    exit,
    fade,
    fillTransition,
    lift,
    liftProps,
    pageVariants,
    pressProps,
    rowExit,
    scale,
    settle,
    spring,
    staggerDelay,
    tileVariants,
} from './motion';

const tokens = JSON.parse(readFileSync(fileURLToPath(new URL('../../design/tokens.json', import.meta.url)), 'utf8'));
const token = (family, name) => tokens[family].tokens.find((t) => t.name === name)?.value;

/** REDESIGN-3: the motion tokens and the reduced-motion fallbacks of design system v2 (2-Motion.md). */
describe('motion tokens match tokens.json', () => {
    it.each(Object.keys(duration))('TC-R3-M01 duration.%s', (name) => {
        expect(`${Math.round(duration[name] * 1000)}ms`).toBe(token('duration', `duration-${name}`));
    });

    it.each(Object.keys(ease))('TC-R3-M02 ease.%s', (name) => {
        expect(`cubic-bezier(${ease[name].join(', ')})`).toBe(token('easing', `easing-${name}`));
    });

    it.each(Object.keys(spring))('TC-R3-M03 spring.%s has the visualDuration and bounce its CSS form was sampled from', (name) => {
        const usage = tokens.duration.tokens.find((t) => t.name === `duration-spring-${name}`).usage;
        const [, visual, bounce] = usage.match(/visualDuration ([\d.]+)s, bounce ([\d.]+)/);
        expect(spring[name]).toEqual({ type: 'spring', visualDuration: Number(visual), bounce: Number(bounce) });
        expect(`${settle[name]}ms`).toBe(token('duration', `duration-spring-${name}`));
        expect(token('easing', `easing-spring-${name}`)).toMatch(/^linear\(/);
    });

    it('TC-R3-M04 only snappy bounces, and only a little', () => {
        expect(Object.entries(spring).filter(([, s]) => s.bounce > 0)).toEqual([['snappy', spring.snappy]]);
        expect(spring.snappy.bounce).toBeLessThanOrEqual(0.12);
    });

    it('TC-R3-M05 scale-press and lift-hover', () => {
        expect(String(scale.press)).toBe(token('scale', 'scale-press'));
        expect(`${lift.hover}px`).toBe(token('scale', 'lift-hover'));
    });

    it('TC-R3-M06 every exit is duration-fast with easing-in, never a spring', () => {
        expect(exit).toEqual({ duration: 0.16, ease: [0.4, 0, 1, 1] });
        expect(fade).toEqual({ duration: 0.16, ease: [0.22, 1, 0.36, 1] });
        expect(rowExit(false).transition).toBe(exit);
        expect(pageVariants(false).leave.transition).toBe(exit);
    });
});

describe('patterns and their reduced-motion fallbacks', () => {
    it('TC-R3-M07 page entry: tiles rise 8 px on spring.smooth; reduced motion is an opacity fade over duration-fast', () => {
        expect(tileVariants(false).hidden).toEqual({ opacity: 0, y: 8 });
        expect(tileVariants(false).show.transition).toBe(spring.smooth);
        expect(tileVariants(true).hidden).toEqual({ opacity: 0 });
        expect(tileVariants(true).show.transition).toBe(fade);
    });

    it.each([
        [0, 0],
        [1, 0.03],
        [8, 0.24],
        [20, 0.24], // capped: a long page never drags
    ])('TC-R3-M08 tile %i waits %fs', (index, delay) => {
        expect(staggerDelay(index)).toBeCloseTo(delay, 5);
    });

    it('TC-R3-M09 reduced motion: no stagger, every tile at once', () => {
        expect(pageVariants(true).show.transition.delayChildren).toBe(0);
        expect(pageVariants(false).show.transition.delayChildren).toBe(staggerDelay);
    });

    it('TC-R3-M10 button press: 0.97 on spring.press; none with reduced motion or when disabled', () => {
        expect(pressProps(false)).toEqual({ whileTap: { scale: 0.97 }, transition: spring.press });
        expect(pressProps(true)).toEqual({});
        expect(pressProps(false, true)).toEqual({});
    });

    it('TC-R3-M11 card lift: -2 px and a 0.99 press on spring.smooth; none with reduced motion', () => {
        expect(liftProps(false)).toEqual({ whileHover: { y: -2 }, whileTap: { scale: 0.99 }, transition: spring.smooth });
        expect(liftProps(true)).toEqual({});
    });

    it('TC-R3-M12 fill: spring.fill the first time, spring.smooth after; reduced motion is instant', () => {
        expect(fillTransition(false, true)).toBe(spring.fill);
        expect(fillTransition(false, false)).toBe(spring.smooth);
        expect(fillTransition(true)).toEqual({ duration: 0 });
    });

    it('TC-R3-M13 a removed row keeps its height with reduced motion', () => {
        expect(rowExit(true)).not.toHaveProperty('height');
        expect(rowExit(false).height).toBe(0);
    });
});
