import { useRef, useState } from 'react';
import cx from '../lib/cx';
import { formatBytes } from '../lib/format';
import { describedBy, FieldError } from './Field';
import Icon from './Icon';
import { linkClasses } from './TextLink';

/**
 * A labelled file picker you can also drop a file on (component-api.d.ts, FileDropzone;
 * replaces FileUpload). Calls onChange(file) with the chosen File, or null.
 *
 *   <FileDropzone id="file" label="File" hint="PDF, JPG or PNG. Files must be 5 MB or smaller."
 *       accept=".pdf,.jpg,.jpeg,.png" maxBytes={5 * 1024 * 1024} progress={form.progress?.percentage}
 *       onChange={(file) => form.setData('file', file)} error={form.errors.file} />
 *
 * A real <input type="file"> sits under the whole zone, so clicking, tapping, keyboard focus
 * and screen readers all work as for a normal file input. `maxBytes` stops a file that is too
 * big before it is sent, with a message naming its size ("This file is 7.2 MB. Files must be
 * 5 MB or smaller."); `tooLargeMessage` is the server's own sentence for the rule, so the two
 * always agree. The server still checks type and size on every upload. `progress`
 * (0–100) shows the upload bar while sending.
 *
 * To clear it after a successful upload, change its `key`.
 */
export default function FileDropzone({ id, label, hint, error, accept, maxBytes, tooLargeMessage, progress, disabled = false, onChange, className = '' }) {
    const [file, setFile] = useState(null);
    const [localError, setLocalError] = useState(null);
    const [dragging, setDragging] = useState(false);
    const input = useRef(null);
    const shownError = localError ?? error;

    function choose(chosen) {
        if (chosen && maxBytes && chosen.size > maxBytes) {
            const rule = tooLargeMessage ?? `Files must be ${formatBytes(maxBytes).replace('.0 ', ' ')} or smaller.`;
            setLocalError(`This file is ${formatBytes(chosen.size)}. ${rule}`);
            setFile(null);
            if (input.current) input.current.value = '';
            onChange?.(null);
            return;
        }
        setLocalError(null);
        setFile(chosen);
        onChange?.(chosen);
    }

    function drop(event) {
        event.preventDefault();
        setDragging(false);
        const dropped = event.dataTransfer.files[0];
        if (dropped && !disabled) {
            // Put the dropped file into the real input too, so it behaves like a picked file.
            const transfer = new DataTransfer();
            transfer.items.add(dropped);
            input.current.files = transfer.files;
            choose(dropped);
        }
    }

    const sending = typeof progress === 'number';

    return (
        <div className={cx('flex flex-col gap-2', className)}>
            <label htmlFor={id} className="text-small-strong text-ink">
                {label}
            </label>
            <div
                onDragOver={(event) => {
                    event.preventDefault();
                    setDragging(true);
                }}
                onDragLeave={() => setDragging(false)}
                onDrop={drop}
                className={cx(
                    'relative flex flex-col items-center gap-2 rounded-lg border border-dashed px-6 py-8 text-center transition-colors duration-(--duration-fast)',
                    'focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-focus-ring',
                    dragging ? 'border-accent-strong bg-accent' : shownError ? 'border-danger bg-surface' : 'border-control-border bg-surface hover:bg-surface-sunken',
                    disabled && 'pointer-events-none opacity-(--opacity-disabled)',
                )}
            >
                <span className="flex size-12 items-center justify-center rounded-full bg-surface-sunken text-ink-muted">
                    <Icon name="upload-simple" size={24} />
                </span>
                <p className="text-body text-ink">
                    <span className={cx('font-semibold', linkClasses('inline'))}>Choose a file</span> or drag it here
                </p>
                {hint && (
                    <p id={`${id}-hint`} className="text-small text-ink-muted">
                        {hint}
                    </p>
                )}
                <input
                    ref={input}
                    id={id}
                    name={id}
                    type="file"
                    accept={accept}
                    disabled={disabled}
                    onChange={(event) => choose(event.target.files[0] ?? null)}
                    {...describedBy(id, { hint, error: shownError })}
                    className="absolute inset-0 cursor-pointer opacity-0"
                />
            </div>

            {file && (
                <div className="flex items-center gap-3 rounded-lg bg-surface-sunken px-4 py-3">
                    <Icon name="file-text" className="text-ink-muted" />
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-body text-ink">{file.name}</p>
                        {sending ? (
                            <div
                                role="progressbar"
                                aria-label={`Uploading ${file.name}`}
                                aria-valuemin={0}
                                aria-valuemax={100}
                                aria-valuenow={Math.round(progress)}
                                className="mt-1.5 h-1.5 overflow-hidden rounded-pill bg-chart-track"
                            >
                                <div
                                    className="h-full rounded-pill bg-accent-strong transition-[width] duration-(--duration-spring-smooth) ease-spring-smooth motion-reduce:transition-none"
                                    style={{ width: `${progress}%` }}
                                />
                            </div>
                        ) : (
                            <p className="tabular-nums text-small text-ink-muted">{formatBytes(file.size)}</p>
                        )}
                    </div>
                    {sending && <span className="tabular-nums text-small text-ink-muted">{Math.round(progress)}%</span>}
                </div>
            )}

            <FieldError id={id} error={shownError} />
        </div>
    );
}
