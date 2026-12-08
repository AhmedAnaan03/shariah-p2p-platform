import { useEffect, useRef, useState } from 'react';
import cx from '../lib/cx';
import { formatBytes } from '../lib/format';
import { cancelRemoval, checkFile, deleteFile, fileTypeLabel, progressAnnouncement, runRemoval, scheduleRemoval, sendFile, UNDO_MS } from '../lib/uploads';
import Button from './Button';
import { describedBy, FieldError } from './Field';
import Icon from './Icon';
import StatusBadge from './StatusBadge';
import { linkClasses } from './TextLink';
import { useToasts } from './Toast';

/**
 * One upload slot (component-api.d.ts, FileDropzone), the same everywhere a document is uploaded
 * (PB-69 hand-test fix): account setup, Update KYC, the KYC review, Apply for financing and a
 * Mudarabah period report.
 *
 *   <FileDropzone id="credit_report" label="MMA credit report" documentName="credit report"
 *       purpose="credit_report" accept=".pdf,application/pdf" hint="PDF only, 5 MB or smaller."
 *       maxBytes={5242880} tooLargeMessage="Files must be 5 MB or smaller." required
 *       value={form.data.credit_report_file} onChange={(file) => ...} error={form.errors.credit_report} />
 *
 * Empty, it is only the drop area (click, tap or drop a file), with the allowed types and the
 * largest size. Choosing a file uploads it at once to POST /uploads, with a progress bar that a
 * screen reader hears at each quarter; there is no Upload button. The file is checked first
 * (type, size) with the server's own sentences, and the server checks it again. A refused or
 * failed upload leaves the slot empty with the reason under it, and Try again for a failure.
 *
 * Uploaded (`value`: { id, name, size, type, url }), the drop area goes and the file shows with
 * View, Replace (opens the file picker at once) and Remove. Remove empties the slot at once and
 * offers Undo in a toast; the file is deleted from the server when the Undo has passed
 * (`onRemove` deletes a file the page attached itself, else DELETE /uploads/{id}). Replace
 * deletes the earlier file once the new one is up. Focus goes to Replace after an upload and to
 * the drop area after Remove; every button names the document ("Remove credit report").
 *
 * `status`: a document's review status, shown beside the file (pending, approved, rejected).
 * `locked`: the file is shown with View only (a document already sent for verification).
 * `removable={false}`: Replace but no Remove (a verified document only changes by replacement).
 */
export default function FileDropzone({
    id,
    label,
    documentName,
    hint,
    error,
    accept,
    purpose,
    maxBytes,
    tooLargeMessage,
    wrongTypeMessage,
    value = null,
    onChange,
    onRemove,
    removable = true,
    status = null,
    locked = false,
    required = false,
    disabled = false,
    className = '',
}) {
    const name = documentName ?? label;
    const [sending, setSending] = useState(null); // { name, progress }
    const [problem, setProblem] = useState(null); // { message, retry: File | null }
    const [announcement, setAnnouncement] = useState('');
    const [dragging, setDragging] = useState(false);
    const input = useRef(null);
    const replaceButton = useRef(null);
    const focusNext = useRef(null);
    const { push, dismiss } = useToasts();
    const shownError = problem?.message ?? error;

    // A new message from the form (a required slot left empty) replaces this slot's own one.
    useEffect(() => {
        if (error) setProblem(null);
    }, [error]);

    // Focus after the parent has the new value: Replace after an upload, the drop area after Remove.
    useEffect(() => {
        if (focusNext.current === 'replace' && value) replaceButton.current?.focus();
        if (focusNext.current === 'drop' && !value) input.current?.focus();
        focusNext.current = null;
    }, [value]);

    async function upload(file) {
        if (!file || disabled) return;
        const refused = checkFile(file, { accept, maxBytes, tooLargeMessage, wrongTypeMessage });
        if (input.current) input.current.value = '';
        if (refused) {
            setProblem({ message: refused, retry: null });
            setAnnouncement('');
            return;
        }

        setProblem(null);
        let last = -1;
        setSending({ name: file.name, progress: 0 });
        const result = await sendFile(file, purpose, (progress) => {
            setSending({ name: file.name, progress });
            const said = progressAnnouncement(name, progress, last);
            if (said && said.quarter < 100) {
                last = said.quarter;
                setAnnouncement(said.text);
            }
        });
        setSending(null);

        if (result.error) {
            setProblem({ message: result.error, retry: result.retry ? file : null });
            setAnnouncement('');
            return;
        }

        const previous = value;
        setAnnouncement(`${capitalise(name)} uploaded: ${result.file.name}.`);
        focusNext.current = 'replace';
        onChange?.(result.file);
        // Replace: the earlier file goes once the new one is safely up.
        if (previous?.id && !previous.attached) deleteFile(previous.url);
    }

    function remove() {
        const removed = value;
        const key = `${id}:${removed.id ?? removed.url}`;
        focusNext.current = 'drop';
        onChange?.(null);
        setAnnouncement(`${capitalise(name)} removed.`);

        scheduleRemoval(key, () => (onRemove ? onRemove(removed) : deleteFile(removed.url)), UNDO_MS);
        const toastId = push({
            tone: 'neutral',
            title: `${capitalise(name)} removed.`,
            duration: UNDO_MS,
            onClosed: () => runRemoval(key),
            action: (
                <Button
                    variant="secondary"
                    size="sm"
                    iconLeft="arrow-counter-clockwise"
                    onClick={() => {
                        if (cancelRemoval(key)) {
                            focusNext.current = 'replace';
                            onChange?.(removed);
                            setAnnouncement(`${capitalise(name)} restored.`);
                        }
                        dismiss(toastId);
                    }}
                >
                    Undo<span className="sr-only"> removing {name}</span>
                </Button>
            ),
        });
    }

    function drop(event) {
        event.preventDefault();
        setDragging(false);
        if (!disabled && !locked) upload(event.dataTransfer.files[0]);
    }

    const picker = (
        <input
            ref={input}
            id={id}
            type="file"
            accept={accept}
            disabled={disabled || Boolean(sending)}
            aria-required={required && !value ? true : undefined}
            onChange={(event) => upload(event.target.files[0] ?? null)}
            {...describedBy(id, { hint: !value && hint, error: shownError })}
            className={value ? 'sr-only' : 'absolute inset-0 size-full cursor-pointer opacity-0'}
            tabIndex={value ? -1 : undefined}
        />
    );

    return (
        <div className={cx('flex flex-col gap-2', className)} data-upload-slot={purpose}>
            <p className="text-small-strong text-ink">
                {/* Always the picker's label: kept out of sight for Replace once a file is in. */}
                <label htmlFor={id}>{label}</label>
                {required && !value && <span className="sr-only"> (required)</span>}
            </p>

            {value ? (
                <div className="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-lg bg-surface-sunken px-4 py-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-pill bg-surface text-ink-muted">
                        <Icon name={/png|jpg/i.test(value.type ?? '') ? 'file-image' : 'file-pdf'} size={24} />
                    </span>
                    <div className="min-w-0 flex-1 basis-40">
                        <p className="truncate font-medium text-ink" title={value.name}>
                            {value.name}
                        </p>
                        <p className="mt-0.5 text-small text-ink-muted">
                            {value.type ?? fileTypeLabel(value.name)} · <span className="tabular-nums">{formatBytes(value.size)}</span>
                        </p>
                        {sending && <Progress id={id} name={name} sending={sending} />}
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {status && <StatusBadge status={status} />}
                        <a
                            href={value.url}
                            target="_blank"
                            rel="noopener"
                            className="inline-flex h-(--control-sm) items-center gap-2 rounded-pill px-3 text-small-strong font-semibold text-ink-muted hover:bg-surface hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring pointer-coarse:min-h-(--touch-target)"
                        >
                            <Icon name="eye" size={16} />
                            View<span className="sr-only"> {name} (opens in a new tab)</span>
                        </a>
                        {!locked && (
                            <Button ref={replaceButton} variant="secondary" size="sm" iconLeft="arrows-clockwise" disabled={disabled || Boolean(sending)} onClick={() => input.current?.click()}>
                                Replace<span className="sr-only"> {name}</span>
                            </Button>
                        )}
                        {!locked && removable && (
                            <Button variant="ghost" size="sm" iconLeft="trash" disabled={disabled || Boolean(sending)} onClick={remove}>
                                Remove<span className="sr-only"> {name}</span>
                            </Button>
                        )}
                    </div>
                    {picker}
                </div>
            ) : (
                // The fill never changes on hover: the hover colour used to be the icon circle's, so a
                // hovered box lost its circle and looked unlike the one beside it. Only the border reacts.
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
                        dragging ? 'border-accent-strong bg-accent' : shownError ? 'border-danger bg-surface' : 'border-control-border bg-surface hover:border-ink',
                        (disabled || locked) && 'pointer-events-none opacity-(--opacity-disabled)',
                    )}
                >
                    <span className="flex size-12 items-center justify-center rounded-full bg-surface-sunken text-ink-muted">
                        <Icon name="upload-simple" size={24} />
                    </span>
                    {sending ? (
                        <div className="w-full max-w-sm text-left">
                            <p className="truncate text-body text-ink">{sending.name}</p>
                            <Progress id={id} name={name} sending={sending} />
                        </div>
                    ) : (
                        <p className="text-body text-ink">
                            <span className={cx('font-semibold', linkClasses('inline'))}>Choose a file</span> or drag it here
                        </p>
                    )}
                    {hint && (
                        <p id={`${id}-hint`} className="text-small text-ink-muted">
                            {hint}
                        </p>
                    )}
                    {picker}
                </div>
            )}

            <FieldError id={id} error={shownError} />
            {problem?.retry && !sending && (
                <div>
                    <Button variant="secondary" size="sm" iconLeft="arrows-clockwise" onClick={() => upload(problem.retry)}>
                        Try again<span className="sr-only"> uploading {name}</span>
                    </Button>
                </div>
            )}
            {/* What a screen reader hears: the upload starting, each quarter, done, removed. */}
            <p className="sr-only" aria-live="polite" aria-atomic="true">
                {announcement}
            </p>
        </div>
    );
}

function Progress({ id, name, sending }) {
    return (
        <div className="mt-1.5 flex items-center gap-3">
            <div
                role="progressbar"
                id={`${id}-progress`}
                aria-label={`Uploading ${name}`}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={sending.progress}
                className="h-1.5 flex-1 overflow-hidden rounded-pill bg-chart-track"
            >
                <div
                    className="h-full rounded-pill bg-accent-strong transition-[width] duration-(--duration-spring-smooth) ease-spring-smooth reduce-motion:transition-none"
                    style={{ width: `${sending.progress}%` }}
                />
            </div>
            <span className="tabular-nums text-small text-ink-muted">{sending.progress}%</span>
        </div>
    );
}

const capitalise = (text) => text.charAt(0).toUpperCase() + text.slice(1);
