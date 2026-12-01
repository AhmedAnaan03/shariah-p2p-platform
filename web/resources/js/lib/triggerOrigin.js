import { useRef } from 'react';

/**
 * The control that opened a modal or sheet, for two jobs:
 *   - the modal scales in from its centre (2-Motion.md, pattern 7), as a transform-origin relative
 *     to the panel, so it grows out of the button that was pressed;
 *   - focus goes back to it when the modal closes. Radix only does that for its own
 *     Dialog.Trigger, and ours are opened from state, so Dialog and Sheet do it themselves.
 *
 * The trigger is the focused element as the modal opens. Safari doesn't focus a button on click,
 * so the control under the last pointer press is the fallback; with neither, the modal scales from
 * its own centre and focus is left where Radix puts it.
 */
let lastPress = null;
let listening = false;

/** Remembers where the pointer last pressed, and on what. Installed once, when the app loads. */
export function trackPresses(doc = globalThis.document) {
    if (listening || !doc) return;
    listening = true;
    doc.addEventListener(
        'pointerdown',
        (event) => (lastPress = { x: event.clientX, y: event.clientY, at: Date.now(), target: event.target?.closest?.('button, a, [tabindex]') ?? null }),
        true,
    );
}

trackPresses();

const recent = (press, now) => press && now - press.at < 1000;

/** The control that is opening a modal right now: the focused one, else the one just pressed, else null. */
export function captureTrigger(doc = globalThis.document, press = lastPress, now = Date.now()) {
    const active = doc?.activeElement;
    if (active && active !== doc.body) return active;
    return recent(press, now) ? (press.target ?? null) : null;
}

/** The point the modal grows from, in viewport px: the trigger's centre, else the press, else null (its own centre). */
export function triggerPoint(trigger, press = lastPress, now = Date.now()) {
    if (trigger && typeof trigger.getBoundingClientRect === 'function') {
        const r = trigger.getBoundingClientRect();
        if (r.width > 0 || r.height > 0) return { x: r.left + r.width / 2, y: r.top + r.height / 2 };
    }
    return recent(press, now) ? { x: press.x, y: press.y } : null;
}

/**
 * The trigger of a modal, captured as `open` turns true (during that render, before an autoFocus
 * field inside the modal or Radix takes focus). `.current` stays set while the modal leaves.
 */
export function useTrigger(open) {
    const trigger = useRef(null);
    const wasOpen = useRef(false);
    if (open && !wasOpen.current) trigger.current = captureTrigger();
    wasOpen.current = open;
    return trigger;
}

/** Focus back on the trigger when the modal has gone, if it is still on the page. */
export function returnFocus(trigger) {
    if (trigger?.isConnected && typeof trigger.focus === 'function') trigger.focus();
}

/**
 * The transform-origin for a panel centred in the viewport (Dialog's own position), from the
 * trigger's point. Its unscaled size is used, since the panel is mid-animation when measured.
 *
 *   originFor({ x: 100, y: 50 }, { width: 520, height: 300 }, { width: 1440, height: 900 })  → "-360px -250px"
 */
export function originFor(point, panel, viewport) {
    if (!point) return '50% 50%';
    const left = (viewport.width - panel.width) / 2;
    const top = (viewport.height - panel.height) / 2;
    return `${Math.round(point.x - left)}px ${Math.round(point.y - top)}px`;
}
