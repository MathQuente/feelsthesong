{{-- Inline styles: the panel's stylesheet only has the classes Filament itself uses. --}}
@php($line = 'rgba(128, 128, 128, 0.25)')
<div style="margin-top: -0.5rem;">
    <div wire:loading wire:target="data.itunes_search" style="padding: 0.5rem 0; font-size: 0.875rem; opacity: 0.7;">Pesquisando…</div>

    <div wire:loading.remove wire:target="data.itunes_search">
        @if ($results === [])
            <p style="margin: 0; padding: 0.25rem 0; font-size: 0.875rem; opacity: 0.7;">Nada encontrado. Tente outro nome ou cole o link abaixo.</p>
        @else
            <div x-data="{ playing: null, audio: null, toggle(url) {
                    if (this.audio && this.playing === url && ! this.audio.paused) { this.audio.pause(); this.playing = null; return; }
                    this.audio?.pause();
                    this.audio = new Audio(url);
                    this.audio.volume = 0.15;
                    this.audio.play();
                    this.playing = url;
                 },
                 {{-- The player is not in the page: it goes on when the list leaves unless stopped here. --}}
                 destroy() { this.audio?.pause(); } }"
                 x-on:livewire:navigating.window="audio?.pause()"
                 style="max-height: 22rem; overflow-y: auto; border: 1px solid {{ $line }}; border-radius: 0.5rem;">
                @foreach ($results as $key => $song)
                    @php($isTaken = in_array($key, $taken, true))
                    <div style="display: flex; align-items: center; gap: 0.75rem; padding: 0.5rem 0.75rem; {{ ! $loop->first ? "border-top: 1px solid {$line};" : '' }} {{ $isTaken ? 'opacity: 0.45;' : '' }}">
                        <button type="button" x-on:click="toggle(@js($song['preview']))" title="Ouvir (volume 15%)"
                            style="flex-shrink: 0; width: 2rem; height: 2rem; border-radius: 9999px; border: 1px solid {{ $line }}; background: transparent; color: inherit; cursor: pointer; font-size: 0.75rem;">
                            <span x-text="playing === @js($song['preview']) ? '❚❚' : '▶'">▶</span>
                        </button>
                        @if ($song['cover'])
                            <img src="{{ $song['cover'] }}" alt="" style="width: 2.5rem; height: 2.5rem; flex-shrink: 0; border-radius: 0.25rem; object-fit: cover;" />
                        @endif
                        <button type="button" @disabled($isTaken) @unless ($isTaken) wire:click="pickItunes('{{ $key }}')" @endunless
                            style="min-width: 0; flex: 1; padding: 0; border: 0; background: transparent; color: inherit; text-align: left; {{ $isTaken ? 'cursor: not-allowed;' : 'cursor: pointer;' }}">
                            <span style="display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 0.875rem; font-weight: 500;">{{ $song['title'] }}@if ($song['explicit']) <abbr title="Explícita" style="margin-left: 0.25rem; padding: 0 0.3rem; border: 1px solid {{ $line }}; border-radius: 0.25rem; font-size: 0.6875rem; text-decoration: none; opacity: 0.7;">E</abbr>@endif</span>
                            <span style="display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 0.75rem; opacity: 0.65;">
                                {{ $song['artist'] }}@if ($song['album']) · {{ $song['album'] }}@endif @if ($isTaken) · já cadastrada @endif
                            </span>
                        </button>
                        <span title="Loja do iTunes" style="flex-shrink: 0; padding: 0.125rem 0.375rem; border: 1px solid {{ $line }}; border-radius: 0.25rem; font-size: 0.6875rem; opacity: 0.7;">{{ strtoupper($song['country']) }}</span>
                    </div>
                @endforeach
            </div>
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem; margin-top: 0.5rem;">
                <span style="font-size: 0.75rem; opacity: 0.65;">{{ count($results) }} de {{ $total }}</span>
                @if (count($results) < $total)
                    <x-filament::button color="gray" size="sm" wire:click="showMoreItunes" wire:loading.attr="disabled">Ver mais</x-filament::button>
                @endif
            </div>
        @endif
    </div>
</div>
