@php
    $pick = (int) ($picked[$index] ?? 0);
    $version = \App\Support\BatchImport::version($row, $pick);
    $warnings = $this->warnings($version);
    if ($doubtful) {
        $warnings[] = 'confira se é a música certa';
    }
    $year = substr($version['release_date'], 0, 4);
    $muted = 'margin: 0; font-size: 0.8125rem; opacity: 0.65; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;';
@endphp

{{-- x-show clears the display of its element, so the layout sits one level in. --}}
<div wire:key="row-{{ $index }}" @if ($warnings === []) x-show="!warnings" @endif>
<div
    style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem; padding: 0.75rem 0; border-bottom: 1px solid rgb(128 128 128 / 0.2);"
>
    <x-filament::input.checkbox wire:model.live="ticked.{{ $index }}" :aria-label="'Adicionar '.$version['title']" />
    <img src="{{ $version['artwork_url'] }}" alt="" loading="lazy" style="width: 3.5rem; height: 3.5rem; border-radius: 0.5rem; object-fit: cover;">
    <div style="min-width: 0; flex: 1 1 12rem;">
        <p style="margin: 0; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $version['title'] }}">{{ $version['title'] }}</p>
        <p style="{{ $muted }}">{{ $version['artist'] }}</p>
        <p style="{{ $muted }}">{{ $version['album'] }} · {{ $year }}</p>
        @foreach ($warnings as $warning)
            <x-filament::badge color="warning" style="display: inline-flex;">{{ $warning }}</x-filament::badge>
        @endforeach
        @if (! $doubtful && $pick === 0 && ! $version['compared'])
            <p style="{{ $muted }}">popularidade não comparada</p>
        @endif
    </div>
    <x-filament::button color="gray" size="sm" x-on:click="listen({{ \Illuminate\Support\Js::from($version['preview_url']) }})" :aria-label="'Ouvir '.$version['title']">
        <span x-text="playing === {{ \Illuminate\Support\Js::from($version['preview_url']) }} ? 'Parar' : 'Ouvir'">Ouvir</span>
    </x-filament::button>
    @if (count($row['versions']) > 1)
        <x-filament::input.wrapper style="max-width: 16rem;">
            <x-filament::input.select wire:model.live="picked.{{ $index }}" :aria-label="'Trocar versão de '.$version['title']">
                @foreach ($row['versions'] as $i => $other)
                    <option value="{{ $i }}">{{ \Illuminate\Support\Str::limit($other['album'], 40) }} · {{ substr($other['release_date'], 0, 4) }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    @endif
    @if ($this->category() === \App\Models\DailyChallenge::ANIMES)
        <div style="display: flex; flex-basis: 100%; gap: 0.5rem; padding-left: 2rem;">
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model="openings.{{ $index }}.type" :aria-label="'Tipo de '.$version['title']">
                    <option value="">Tipo (opcional)</option>
                    @foreach (\App\Support\OpeningTag::TYPES as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            <x-filament::input.wrapper style="width: 6rem;">
                <x-filament::input type="number" min="1" placeholder="Nº" wire:model="openings.{{ $index }}.number" :aria-label="'Número de '.$version['title']" />
            </x-filament::input.wrapper>
        </div>
    @endif
</div>
</div>
