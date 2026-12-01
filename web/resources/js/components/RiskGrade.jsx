import cx from '../lib/cx';
import Tooltip from './Tooltip';

/** What each grade means, in words, so a grade never relies on its colour. */
export const GRADE_MEANINGS = {
    A: 'Lowest risk',
    B: 'Low risk',
    C: 'Moderate risk',
    D: 'High risk',
    E: 'Highest risk',
};

// Listed in full so Tailwind finds every class. Risk colours are shared by both modes.
// Design system v2 RiskGrade (bundle.css .amn-grade): the letter in ink on the grade's soft ground
// with a ring in the grade's 3:1 mark colour, and a 1 to 5 bar meter beside it.
const TINTED = {
    A: 'bg-risk-a-soft text-ink ring-risk-a',
    B: 'bg-risk-b-soft text-ink ring-risk-b',
    C: 'bg-risk-c-soft text-ink ring-risk-c',
    D: 'bg-risk-d-soft text-ink ring-risk-d',
    E: 'bg-risk-e-soft text-ink ring-risk-e',
};

const SOLID = {
    A: 'bg-ink text-surface ring-ink',
    B: 'bg-ink text-surface ring-ink',
    C: 'bg-ink text-surface ring-ink',
    D: 'bg-ink text-surface ring-ink',
    E: 'bg-ink text-surface ring-ink',
};

const METER_ON = { A: 'bg-risk-a', B: 'bg-risk-b', C: 'bg-risk-c', D: 'bg-risk-d', E: 'bg-risk-e' };
const LEVEL = { A: 1, B: 2, C: 3, D: 4, E: 5 };
const BAR_HEIGHTS = ['h-1.5', 'h-2', 'h-2.5', 'h-3', 'h-3.5'];

// v2: 22 / 28 / 44 px; the large one (risk cards) has no meter.
const SIZES = {
    sm: 'size-5.5 rounded-xs text-small font-semibold',
    md: 'size-7 rounded-xs text-small-strong font-semibold',
    lg: 'size-11 rounded-sm text-title',
};

/**
 * A risk grade, A to E (design system v2, RiskGrade): the letter on its grade colour plus a
 * 1 to 5 bar meter, so a grade is told apart by letter and bar count, never colour alone. The
 * meaning is read out ("Risk grade B, low risk"); `tooltip` also shows it on hover and focus.
 * Our grade words stay (GRADE_MEANINGS), not v2's sample ones.
 *
 *   <RiskGrade grade="B" />   <RiskGrade grade="D" size="lg" />   <RiskGrade grade="C" meter={false} />
 */
export default function RiskGrade({ grade, variant = 'tinted', size = 'md', tooltip = false, meter = true }) {
    if (!GRADE_MEANINGS[grade]) {
        return null;
    }

    const label = `Risk grade ${grade}, ${GRADE_MEANINGS[grade].toLowerCase()}`;
    const chip = (
        <span role="img" aria-label={label} tabIndex={tooltip ? 0 : undefined} className="inline-flex shrink-0 items-center gap-2">
            <span
                aria-hidden="true"
                className={cx('inline-grid place-items-center ring-[1.5px] ring-inset', (variant === 'solid' ? SOLID : TINTED)[grade], SIZES[size] ?? SIZES.md)}
            >
                {grade}
            </span>
            {meter && size !== 'lg' && (
                <span aria-hidden="true" className="inline-flex h-3.5 items-end gap-0.5">
                    {BAR_HEIGHTS.map((height, i) => (
                        <span key={height} className={cx('w-1 rounded-full', height, i < LEVEL[grade] ? METER_ON[grade] : 'bg-line')} />
                    ))}
                </span>
            )}
        </span>
    );

    return tooltip ? <Tooltip content={`Grade ${grade}: ${GRADE_MEANINGS[grade]}`}>{chip}</Tooltip> : chip;
}
