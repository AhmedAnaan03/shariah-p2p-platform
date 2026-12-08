import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formatBytes, formatDate } from '../lib/format';
import { deleteFile } from '../lib/uploads';
import DocumentRow from './DocumentRow';
import FileDropzone from './FileDropzone';
import Icon from './Icon';

/**
 * One fixed document slot (PB-53): in account setup and in Update KYC. What the slot needs, then
 * the shared upload slot (FileDropzone): the drop area while it is empty, or the file with View,
 * Replace and Remove.
 *
 *   <DocumentSlot slot={{ type: 'national_id', label: 'National ID card', description: '...', document: null }}
 *                 uploadUrl="/individual/onboarding/documents" maxBytes={5242880} tooLargeMessage="..." />
 *
 * PB-69 (hand-test fix): a chosen file uploads at once (no Upload button) and is saved to the
 * slot straight away (POST uploadUrl with the upload's id), as account setup and Update KYC save
 * as you go. Remove, offered while the server allows it (`document.removeUrl`: a document not yet
 * sent for verification, or a new file waiting in a KYC update), empties the slot, with Undo; the
 * document is deleted when the Undo has passed. Replace saves the new file in its place.
 *
 * Account setup: `locked` (sent and verified) shows the file with View only. A rejected document
 * shows the administrator's reason and asks for a replacement.
 *
 * Update KYC (PB-62): `slot.pendingDocument` is a new file waiting with the user's KYC update.
 * The verified document stays current until an administrator approves it, so it is shown above
 * the waiting one; with nothing waiting, Replace on the verified document starts the update.
 * `slot.pdfOnly` (PB-69) limits a credit report to PDFs, and `slot.receivedLabel` ("Credit report
 * received") heads it: all its owner is told, as its checks are for administrators.
 */
export default function DocumentSlot({ slot, uploadUrl, maxBytes, tooLargeMessage, locked = false }) {
    const waiting = slot.pendingDocument ?? null;
    const current = slot.document ?? null;
    const shown = waiting ?? current;
    const [chosen, setChosen] = useState(undefined); // a file being saved, or null after Remove
    const [error, setError] = useState(null);
    const mounted = useRef(true);
    useEffect(() => () => (mounted.current = false), []);

    // A new document from the server replaces what was chosen here.
    useEffect(() => setChosen(undefined), [shown?.id]);

    const rejected = current?.status === 'rejected' && !waiting;
    const id = `file-${slot.type}`;
    const name = slot.label.charAt(0).toLowerCase() + slot.label.slice(1);
    const value = chosen === undefined ? asFile(shown) : chosen;

    function change(file) {
        setError(null);
        // Undo after Remove: the document was never deleted, so it simply shows again.
        if (file?.attached) return setChosen(undefined);
        setChosen(file);
        if (!file) return;
        router.post(
            uploadUrl,
            { document_type: slot.type, upload: file.id },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => {
                    setChosen(undefined);
                    setError(errors.upload ?? errors.document_type ?? Object.values(errors)[0]);
                },
            },
        );
    }

    // After the Undo has passed: delete it on the server, then show the page as it now is. A file
    // removed before the slot had saved it is still only an upload, deleted as one.
    function remove(file) {
        return deleteFile(file.removeUrl ?? file.url).then(() => mounted.current && router.reload({ preserveScroll: true }));
    }

    const filled = Boolean(value) && !rejected;

    return (
        <li className="rounded-lg bg-surface-sunken p-5 @bp-sm/shell:p-6">
            <div className="flex items-start gap-3">
                <span
                    className={
                        filled
                            ? 'flex size-8 shrink-0 items-center justify-center rounded-full bg-accent-strong text-surface'
                            : 'flex size-8 shrink-0 items-center justify-center rounded-full border-2 border-control-border text-ink-muted'
                    }
                >
                    <Icon name={filled ? 'check' : 'file-text'} size={16} weight={filled ? 'bold' : 'regular'} />
                </span>
                <div className="min-w-0 flex-1">
                    <h3 className="text-heading text-ink">{slot.label}</h3>
                    <p className="mt-1 text-small text-ink-muted">{slot.description}</p>
                    <p className="sr-only">{filled ? 'Uploaded.' : rejected ? 'Rejected, upload a replacement.' : 'Not uploaded yet.'}</p>
                </div>
            </div>

            {/* Update KYC: the verified document stays in force while the new one waits. */}
            {waiting && current && (
                <div className="mt-2">
                    <DocumentRow
                        title={slot.receivedLabel ?? `Verified ${name}`}
                        name={current.original_name}
                        size={formatBytes(current.size_bytes)}
                        uploaded={formatDate(current.uploaded_at)}
                        status={current.status}
                        href={current.url}
                    />
                </div>
            )}

            <div className="mt-4">
                <FileDropzone
                    id={id}
                    label={waiting ? 'New file, waiting for review' : current && !rejected ? (slot.receivedLabel ?? 'Uploaded file') : `${slot.label} file`}
                    documentName={name}
                    purpose={slot.type}
                    hint={slot.pdfOnly ? 'PDF only, as downloaded. Files must be 5 MB or smaller.' : 'PDF, JPG or PNG. Files must be 5 MB or smaller.'}
                    accept={slot.pdfOnly ? '.pdf,application/pdf' : '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png'}
                    wrongTypeMessage={slot.pdfOnly ? 'Upload your credit report as the PDF from the MMA Credit Information System, not a photo.' : undefined}
                    maxBytes={maxBytes}
                    tooLargeMessage={tooLargeMessage}
                    value={rejected ? null : value}
                    status={value?.attached ? shown?.status : null}
                    onChange={change}
                    onRemove={remove}
                    removable={Boolean(value?.removeUrl) || Boolean(value && !value.attached)}
                    locked={locked}
                    required
                    error={error ?? (rejected ? `Rejected: ${current.rejection_reason ?? 'see the reason above'}. Upload a replacement.` : null)}
                />
            </div>
        </li>
    );
}

/** A document from the server, in the shape the upload slot shows. */
function asFile(document) {
    if (!document) return null;
    return {
        id: `document-${document.id}`,
        name: document.original_name,
        size: document.size_bytes,
        type: document.file_type,
        url: document.url,
        removeUrl: document.removeUrl ?? null,
        attached: true,
    };
}
