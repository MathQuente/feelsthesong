<?php

namespace App\Filament\Concerns;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Filament keeps the search, the filters and the sort in the session, but not the page: leaving a
 * list to edit a song, or searching and then clearing the box, both went back to the first one.
 */
trait RemembersTablePage
{
    public function mountRemembersTablePage(): void
    {
        // A page in the address wins: that is the browser's own back button, or a link. The table does
        // not exist yet, so its page name is not asked for: the panel's lists all use the default one.
        if (! request()->query->has('page')) {
            $this->paginators['page'] = session($this->pageKey('page'), 1);
        }
    }

    public function dehydrateRemembersTablePage(): void
    {
        session()->put($this->pageKey('page'), $this->getTablePage());
    }

    public function updatedTableSearch(): void
    {
        $key = $this->pageKey('page_before_search');
        $page = $this->getTablePage();

        parent::updatedTableSearch();

        if (blank($this->tableSearch)) {
            $this->setPage(session()->pull($key, 1), $this->getTablePaginationPageName());
        } elseif (! session()->has($key)) {
            session()->put($key, $page);
        }
    }

    /**
     * @param  Builder<Model>  $query
     * @return Paginator<int, Model>|CursorPaginator<int, Model>
     */
    protected function paginateTableQuery(Builder $query): Paginator|CursorPaginator
    {
        $records = parent::paginateTableQuery($query);

        // Songs may have been removed since the page was remembered.
        if ($records instanceof LengthAwarePaginator && $records->isEmpty() && $records->currentPage() > 1) {
            $this->setPage($records->lastPage(), $this->getTablePaginationPageName());

            return parent::paginateTableQuery($query);
        }

        return $records;
    }

    private function pageKey(string $name): string
    {
        // Each tab has its own length, so a page remembered on one means nothing on another.
        $tab = filled($this->activeTab) ? ".{$this->activeTab}" : '';

        return 'tables.'.static::class."{$tab}.{$name}";
    }
}
