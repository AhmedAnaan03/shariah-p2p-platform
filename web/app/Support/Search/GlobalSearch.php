<?php

namespace App\Support\Search;

use App\Models\User;
use App\Support\ListFilters;
use App\Support\Reference;
use Illuminate\Support\Str;

/**
 * The global search behind the command palette and the search page (PB-68, PB-71).
 *
 * The scope comes from the signed-in user, never from the request: an administrator searches
 * every record (AdminSearch); an Individual or SME only their own records and the marketplace
 * (UserSearch). Both get the pages they can open (SearchPages).
 *
 *   GlobalSearch::run($user, 'PLG-7K2Q9D', GlobalSearch::PALETTE)
 *     → ['query' => 'PLG-7K2Q9D', 'exact' => [the pledge], 'groups' => [...], 'total' => 1]
 *
 * Nothing here writes the text anywhere: no log, no audit entry, no table (PB-71: search terms
 * are never logged, and past searches never stored).
 */
final class GlobalSearch
{
    public const RECORDS = 'records';

    public const MARKETPLACE = 'marketplace';

    public const PAGES = 'pages';

    /** A few per group in the palette. */
    public const PALETTE = [self::RECORDS => 6, self::MARKETPLACE => 4, self::PAGES => 4];

    /** The search page's longer lists. */
    public const FULL = [self::RECORDS => 50, self::MARKETPLACE => 50, self::PAGES => 20];

    /** Shorter text is only searched when it is shaped like a reference. */
    public const MIN_LENGTH = 2;

    /** The text as searched: trimmed and capped like a list's search box, or '' for anything else. */
    public static function clean(mixed $text): string
    {
        return is_string($text) ? Str::limit(trim($text), ListFilters::MAX_SEARCH_LENGTH, '') : '';
    }

    /** Whether $text is long enough to search, or shaped like a reference. */
    public static function searchable(string $text): bool
    {
        return mb_strlen($text) >= self::MIN_LENGTH || Reference::normalise($text) !== null;
    }

    /**
     * @param  array<string, int>  $limits  PALETTE or FULL
     * @return array{query: string, exact: array<string, mixed>|null, groups: list<array{key: string, label: string, results: list<array<string, mixed>>}>, total: int}
     */
    public static function run(User $user, string $text, array $limits): array
    {
        $text = self::clean($text);

        if ($text === '') {
            // The empty palette's quick links: the portal's main pages. Never past searches.
            return self::answer($text, [self::PAGES => SearchPages::find($user, '', SearchPages::QUICK_LINKS)], $user);
        }
        if (! self::searchable($text)) {
            return self::answer($text, [], $user);
        }

        if ($user->isAdmin()) {
            $groups = [
                self::RECORDS => AdminSearch::records($text, $limits[self::RECORDS]),
                self::PAGES => SearchPages::find($user, $text, $limits[self::PAGES]),
            ];
        } else {
            $search = new UserSearch($user);
            $groups = [
                self::RECORDS => $search->records($text, $limits[self::RECORDS]),
                self::MARKETPLACE => $search->marketplace($text, $limits[self::MARKETPLACE]),
                self::PAGES => SearchPages::find($user, $text, $limits[self::PAGES]),
            ];
        }

        return self::answer($text, $groups, $user);
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $groups
     * @return array{query: string, exact: array<string, mixed>|null, groups: list<array{key: string, label: string, results: list<array<string, mixed>>}>, total: int}
     */
    private static function answer(string $text, array $groups, User $user): array
    {
        // An exact reference is the one record found: shown at the top, ready to open with Enter.
        $ref = Reference::normalise($text);
        $first = $groups[self::RECORDS][0] ?? null;
        $exact = $ref !== null && $first !== null && $first['ref'] === $ref ? $first : null;

        $labels = [
            self::RECORDS => $user->isAdmin() ? 'Records' : 'Your records',
            self::MARKETPLACE => 'Marketplace',
            self::PAGES => 'Pages',
        ];
        $list = [];
        foreach ($groups as $key => $results) {
            if ($results !== []) {
                $list[] = ['key' => $key, 'label' => $labels[$key], 'results' => $results];
            }
        }

        return [
            'query' => $text,
            'exact' => $exact,
            'groups' => $list,
            'total' => array_sum(array_map(fn (array $group) => count($group['results']), $list)),
        ];
    }
}
