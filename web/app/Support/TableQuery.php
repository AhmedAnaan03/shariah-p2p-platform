<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;

/**
 * Sorting and page size for a dense table (PB-68), next to ListFilters' search and filters:
 *
 *   $table = TableQuery::from($request, ['ref' => 'ref', 'amount' => 'amount_requested'], default: 'submitted');
 *   $page = $table->paginate($query, fn (Campaign $c) => [...]);   // sorted, 25, 50 or 100 a page
 *   return Inertia::render('...', ['campaigns' => $page, 'table' => $table->toArray()]);
 *
 * `sort` must be one of the table's own keys and `dir` asc or desc; anything else in the URL
 * falls back to the default, like a filter. A sort is a column name or a closure that orders the
 * query itself (a related value). The id breaks ties, so a page never repeats or skips a row.
 */
final class TableQuery
{
    public const PER_PAGE = [25, 50, 100];

    public const SORT = 'sort';

    public const DIR = 'dir';

    public const PER_PAGE_PARAM = 'per_page';

    /**
     * @param  array<string, string|Closure>  $sorts
     */
    private function __construct(
        private readonly array $sorts,
        private readonly string $sort,
        private readonly string $dir,
        private readonly int $perPage,
        private readonly bool $chosen,
    ) {}

    /**
     * @param  array<string, string|Closure>  $sorts  sort key => column, or fn ($query, $dir)
     */
    public static function from(Request $request, array $sorts, string $default, string $defaultDir = 'desc'): self
    {
        $sort = $request->query(self::SORT);
        $dir = $request->query(self::DIR);
        $chosen = is_string($sort) && array_key_exists($sort, $sorts);
        $perPage = ListFilters::wholeNumber($request->query(self::PER_PAGE_PARAM));

        return new self(
            $sorts,
            $chosen ? $sort : $default,
            in_array($dir, ['asc', 'desc'], true) && $chosen ? $dir : $defaultDir,
            in_array($perPage, self::PER_PAGE, true) ? $perPage : self::PER_PAGE[0],
            $chosen,
        );
    }

    public function sort(): string
    {
        return $this->sort;
    }

    public function dir(): string
    {
        return $this->dir;
    }

    public function perPage(): int
    {
        return $this->perPage;
    }

    public function applySort(Builder $query): Builder
    {
        $by = $this->sorts[$this->sort];
        if ($by instanceof Closure) {
            $by($query, $this->dir);
        } else {
            $query->orderBy($by, $this->dir);
        }

        return $query->orderBy($query->getModel()->getQualifiedKeyName(), $this->dir);
    }

    /**
     * Sort, take one page, and shape it for the Table and Pagination components.
     *
     * @return array<string, mixed>
     */
    public function paginate(Builder $query, Closure $row): array
    {
        $page = $this->applySort($query)->paginate($this->perPage)->withQueryString();

        return self::shape($page, $row) + ['per_page' => $this->perPage];
    }

    /**
     * The same for a list worked out in PHP rather than one query (the verification queue,
     * whose "ready for review" check isn't SQL): here a sort key names a field of each row.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function paginateRows(Collection $rows, Request $request): array
    {
        $field = $this->sorts[$this->sort];
        $sorted = $rows->sortBy([[$field, $this->dir], ['id', $this->dir]])->values();
        $current = max(1, (int) ListFilters::wholeNumber($request->query('page')));
        $page = new Paginator($sorted->forPage($current, $this->perPage)->values(), $sorted->count(), $this->perPage, $current,
            ['path' => $request->url(), 'query' => $request->query()]);

        return self::shape($page, fn (array $row) => $row) + ['per_page' => $this->perPage];
    }

    /**
     * A page of rows in the shape Pagination.jsx reads (PB-16): rows, totals and the links.
     *
     * @return array<string, mixed>
     */
    public static function shape(LengthAwarePaginator $page, Closure $row): array
    {
        return [
            'data' => $page->getCollection()->map($row)->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
            'prev_url' => $page->previousPageUrl(),
            'next_url' => $page->nextPageUrl(),
            'pages' => collect($page->onEachSide(1)->linkCollection())->slice(1, -1)
                ->map(fn (array $link) => ['label' => $link['label'], 'url' => $link['url'], 'active' => $link['active']])->values(),
        ];
    }

    /**
     * What the table shows as sorted and the page size, for the page: { sort, dir, per_page }.
     *
     * @return array{sort: string, dir: string, per_page: int}
     */
    public function toArray(): array
    {
        return ['sort' => $this->sort, 'dir' => $this->dir, 'per_page' => $this->perPage];
    }
}
