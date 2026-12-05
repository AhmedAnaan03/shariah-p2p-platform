import { router } from '@inertiajs/react';
import { useState } from 'react';
import Button from './Button';
import Icon from './Icon';
import Input from './Input';
import Popover from './Popover';

/**
 * The administrator's global search in the page header (PB-68): a round tile like the bell that
 * opens a small form. A reference number of any type (CMP-7K2Q9D) opens its record straight
 * away; a name, email or business name opens the only match, or lists them all.
 */
export default function AdminSearchBox({ action = '/admin/search' }) {
    const [query, setQuery] = useState('');

    function submit(event) {
        event.preventDefault();
        if (query.trim() !== '') {
            router.get(action, { q: query.trim() });
        }
    }

    return (
        <Popover
            label="Search"
            width={360}
            trigger={
                <button
                    type="button"
                    aria-label="Search by reference, name or email"
                    className="grid size-14 place-items-center rounded-full bg-surface text-ink shadow-card transition-colors duration-(--duration-fast) ease-out hover:bg-surface-hover"
                >
                    <Icon name="magnifying-glass" />
                </button>
            }
        >
            <form role="search" onSubmit={submit} className="space-y-3 p-4">
                <Input
                    id="admin-search"
                    type="search"
                    label="Search by reference, name or email"
                    hint="For example CMP-7K2Q9D, Aishath, or aishath@example.com."
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    autoComplete="off"
                    autoFocus
                />
                <Button type="submit" size="sm" iconLeft="magnifying-glass">
                    Search
                </Button>
            </form>
        </Popover>
    );
}
