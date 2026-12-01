import { animate } from 'motion';
import { useEffect, useRef, useState } from 'react';
import { spring, useReducedMotion } from './motion';

/**
 * A figure that rolls to its new value when it changes (2-Motion.md, pattern 5: a top-up lands,
 * a payment arrives), on spring.number. The first render shows the value as it is: nothing
 * counts up when a page opens. With reduced motion, or with `enabled` false, the new value is
 * shown at once. Never use it for a number the user is typing.
 *
 *   const shown = useRollingNumber(balance);   // 12500, then 12500 → 17500 after a top-up
 */
export function useRollingNumber(target, enabled = true) {
    const reduced = useReducedMotion();
    const value = Number(target);
    const [shown, setShown] = useState(value);
    const current = useRef(value);
    const mounted = useRef(false);

    useEffect(() => {
        if (!mounted.current) {
            mounted.current = true;
            return undefined;
        }
        if (!enabled || reduced || !Number.isFinite(value) || !Number.isFinite(current.current)) {
            current.current = value;
            setShown(value);
            return undefined;
        }
        const controls = animate(current.current, value, {
            ...spring.number,
            onUpdate: (latest) => {
                current.current = latest;
                setShown(latest);
            },
        });
        return () => controls.stop();
    }, [value, reduced, enabled]);

    return shown;
}
