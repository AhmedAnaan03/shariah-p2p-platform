import cx from '../lib/cx';

/**
 * PB-65: the shared layout for form fields: two columns on desktop, one on phones (from 640 px of
 * shell width, like the profile fields). Pages put their fields in it instead of writing their
 * own grid, so every form lines up the same way.
 *
 *   <FormGrid>
 *       <Input ... />                  one column
 *       <FormGrid.Full><Textarea /></FormGrid.Full>   both columns
 *       <FormGrid.NewRow><Input /></FormGrid.NewRow>  starts a new row (the left column)
 *   </FormGrid>
 */
export default function FormGrid({ children, className = '' }) {
    return <div className={cx('grid gap-5 @bp-sm/shell:grid-cols-2', className)}>{children}</div>;
}

/** A field that spans both columns. */
FormGrid.Full = function FormGridFull({ children }) {
    return <div className="@bp-sm/shell:col-span-2">{children}</div>;
};

/** A field that starts a new row, leaving the right column of the row above empty. */
FormGrid.NewRow = function FormGridNewRow({ children }) {
    return <div className="@bp-sm/shell:col-start-1">{children}</div>;
};
