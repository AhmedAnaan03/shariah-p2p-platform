import { motion } from 'motion/react';
import cx from '../lib/cx';
import { tileVariants, useReducedMotion } from '../lib/motion';

/**
 * A tile (design system v2, Card; README, "Canvas and tiles"): surface, radius-xl (24 px),
 * shadow-card and no border, with an optional heading, description and actions (top right).
 * 28 px padding, 20 on phones. Static tiles never react to hover.
 *
 *   <Card title="Personal details" description="..." actions={<Button ...>Edit</Button>}>...</Card>
 *
 * The page's h1 is in the page header, so a card's title is an h2 by default (`titleAs` to change
 * it); it always looks like the v2 `title` style (20/26). Give every card a job.
 *
 * A tile of the page entry (REDESIGN-3): inside PageTransition it fades and rises 8 px in turn
 * with the other tiles; anywhere else it simply renders.
 *
 * PB-32: `footer` sits below the content, after a hairline `line` divider (the README allows
 * `line` for dividers inside a card), e.g. a form's reason field and save button.
 *
 * PB-65: `fill` makes the tile as tall as its grid cell (h-full) with the content top-aligned in a
 * column that takes the rest of the height, so cards side by side in a row always match and a
 * card can push a link to its bottom (mt-auto). Stacked on a phone, each is as tall as its content.
 */
export default function Card({ title, titleAs: Heading = 'h2', description, actions, footer, fill = false, className = '', children }) {
    const hasHeader = title || description || actions;
    const reduced = useReducedMotion();

    return (
        <motion.section variants={tileVariants(reduced)} className={cx('min-w-0 rounded-xl bg-surface p-5 shadow-card @bp-sm/shell:p-7', fill && 'flex h-full flex-col', className)}>
            {hasHeader && (
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0 max-w-prose">
                        {title && <Heading className={Heading === 'h1' ? 'text-title-lg text-ink' : 'text-title text-ink'}>{title}</Heading>}
                        {description && <p className="mt-1 text-small text-ink-muted">{description}</p>}
                    </div>
                    {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                </div>
            )}
            {children && <div className={cx(hasHeader && 'mt-5', fill && 'flex flex-1 flex-col')}>{children}</div>}
            {footer && <div className="mt-6 border-t border-line pt-6">{footer}</div>}
        </motion.section>
    );
}
