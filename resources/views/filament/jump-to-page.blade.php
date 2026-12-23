@php
    $records = $table->getTableRecords();
    $last = $records instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $records->lastPage() : 1;
@endphp

@if ($last > 1)
    {{-- Filament's page links only reach the neighbours, the first and the last. min and max keep the browser from submitting others. --}}
    <form
        x-data="{ page: '' }"
        x-on:submit.prevent="
            if (page) {
                $wire.gotoPage(Number(page), @js($table->getTablePaginationPageName()))
                page = ''
            }
        "
        style="display: flex; align-items: center; justify-content: flex-end; gap: 0.5rem; padding: 0.75rem 1.5rem"
    >
        <label for="jump-to-page" class="fi-fo-field-label-content">Pular para a página</label>

        <x-filament::input.wrapper style="width: 6rem">
            <x-filament::input id="jump-to-page" type="number" min="1" max="{{ $last }}" placeholder="1–{{ $last }}" inputmode="numeric" x-model="page" />
        </x-filament::input.wrapper>

        <x-filament::button type="submit" color="gray">Ir</x-filament::button>
    </form>
@endif
