import Badge from './Badge';
import { formatDate, formatTime } from '../lib/format';

/**
 * Notes people have written, newest first (PB-27: an administrator's notes on a campaign's risk
 * assessment). Each shows who wrote it and when, an optional context tag (the grade it was
 * written against) and the text as typed, line breaks kept. Notes are append-only, so there is
 * nothing to edit or delete here.
 *
 *   <NoteList notes={[{ id, author, created_at, body, tag: 'Grade C · model v1.0.0' }]} label="Reviewer notes" />
 */
export default function NoteList({ notes, label }) {
    return (
        <ol aria-label={label} className="divide-y divide-line">
            {notes.map((note) => (
                <li key={note.id} className="py-4 first:pt-0 last:pb-0">
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-body">
                        <span className="font-semibold text-ink">{note.author}</span>
                        <time dateTime={note.created_at} className="text-ink-muted tabular-nums">
                            {formatDate(note.created_at)}, {formatTime(note.created_at)}
                        </time>
                        {note.tag && (
                            <Badge tone="neutral" size="sm">
                                {note.tag}
                            </Badge>
                        )}
                    </div>
                    <p className="mt-1.5 max-w-prose text-body whitespace-pre-line text-ink">{note.body}</p>
                </li>
            ))}
        </ol>
    );
}
