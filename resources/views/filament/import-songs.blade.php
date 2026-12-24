<x-filament-panels::page>
    {{-- Inline styles: the panel's stylesheet only has the classes Filament itself uses. --}}
    @php
        $rows = $this->rows;
        $groups = $this->groups;
        $pending = count($groups['pending']);
        $total = count($rows);
        $chosen = count($this->chosen());
        $work = $data['work'] ?? null;
        $muted = 'margin: 0; font-size: 0.8125rem; opacity: 0.65;';
        $line = 'display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem;';
    @endphp

    <div
        x-data="{
            running: false,
            resumeAt: null,
            left: 0,
            playing: null,
            warnings: false,
            // The next step only leaves when the last one has answered.
            async search() {
                if (this.running) return;
                this.running = true;
                this.resumeAt = null;
                try {
                    while (this.running) {
                        const result = await $wire.step();
                        if (result === 'paused') {
                            this.wait();
                            break;
                        }
                        if (result !== 'more') break;
                    }
                } finally {
                    this.running = false;
                }
            },
            wait() {
                const until = Date.now() + 60000;
                this.resumeAt = until;
                const tick = () => {
                    if (this.resumeAt !== until) return;
                    this.left = Math.max(0, Math.ceil((until - Date.now()) / 1000));
                    this.left === 0 ? this.search() : setTimeout(tick, 1000);
                };
                tick();
            },
            // Leaving the page through the menu must not leave the song playing.
            destroy() {
                this.running = false;
                this.$refs.audio?.pause();
            },
            listen(url) {
                const audio = this.$refs.audio;
                if (this.playing === url) {
                    audio.pause();
                    this.playing = null;
                    return;
                }
                audio.src = url;
                audio.volume = 0.15;
                audio.play();
                this.playing = url;
            },
        }"
        style="display: flex; flex-direction: column; gap: 1.5rem;"
    >
        <audio x-ref="audio" x-on:ended="playing = null" preload="none" wire:ignore></audio>

        @if ($summary !== null)
            <x-filament::section :heading="$summary['saved'] === 1 ? '1 música adicionada' : $summary['saved'].' músicas adicionadas'">
                <p style="margin: 0;">
                    {{ $summary['playable'] }} já podem sair no modo infinito e nas salas, e aparecem na busca.
                    @if ($summary['saved'] > $summary['playable'])
                        {{ $summary['saved'] - $summary['playable'] }} ficaram de fora por falta de dado, como capa ou data.
                    @endif
                </p>
                <p style="{{ $muted }} margin-top: 0.5rem;">No desafio diário elas ganham dia quando você marca e usa “Colocar em dias” na lista, ou com “Gerar agenda”, depois do último dia.</p>
                <div style="{{ $line }} margin-top: 1rem;">
                    <x-filament::button tag="a" :href="static::getResource()::getUrl('index')">Ver as músicas</x-filament::button>
                    <x-filament::button color="gray" wire:click="$set('summary', null)">Começar outro lote</x-filament::button>
                </div>
            </x-filament::section>
        @elseif ($total === 0)
            <form x-on:submit.prevent="$wire.start().then((ok) => ok && search())" style="display: flex; flex-direction: column; gap: 1.5rem;">
                {{ $this->form }}
                <div><x-filament::button type="submit" wire:loading.attr="disabled">Buscar</x-filament::button></div>
            </form>
        @else
            {{-- While the search runs only its progress shows: choosing comes after. --}}
            <x-filament::section x-show="running" x-cloak>
                <div style="{{ $line }} justify-content: space-between;">
                    <strong>Buscando {{ $total - $pending }} de {{ $total }}</strong>
                    <x-filament::button color="gray" x-on:click="running = false">Parar</x-filament::button>
                </div>
                <progress value="{{ $total - $pending }}" max="{{ $total }}" style="width: 100%; margin-top: 0.75rem;" aria-label="{{ $total - $pending }} de {{ $total }}"></progress>
                <p style="{{ $muted }}">
                    @if ($pending > 0)
                        Agora: {{ \Illuminate\Support\Str::limit(reset($groups['pending'])['line'], 80) }}.
                    @endif
                    “Parar” mantém o que já foi achado.
                </p>
            </x-filament::section>

            {{-- x-show clears the display of its element, so the layout sits one level in. --}}
            <div x-show="!running">
            <div style="display: flex; flex-direction: column; gap: 1.5rem;">
                @if ($pending > 0)
                    <x-filament::section>
                        <div style="{{ $line }} justify-content: space-between;" role="status">
                            <div>
                                <strong>{{ $pending }} {{ $pending === 1 ? 'linha ainda não buscada' : 'linhas ainda não buscadas' }}.</strong>
                                <p x-show="resumeAt" x-cloak style="{{ $muted }}">O iTunes pediu uma pausa. A busca continua sozinha em <span x-text="left"></span> segundos. Nada foi perdido.</p>
                            </div>
                            <x-filament::button x-on:click="search()">Continuar a busca</x-filament::button>
                        </div>
                    </x-filament::section>
                @endif

                @if ($this->category() !== \App\Models\DailyChallenge::GENERAL)
                    <details>
                        <summary style="cursor: pointer; font-weight: 600;">Vão para {{ $work }} (abrir para mudar)</summary>
                        <div style="margin-top: 1rem;">{{ $this->form }}</div>
                    </details>
                @endif

                <div style="{{ $line }}">
                    @foreach (['ready' => 'prontas', 'check' => 'para conferir', 'repeated' => 'já no catálogo', 'missing' => 'não achadas'] as $group => $label)
                        <x-filament::link href="#batch-{{ $group }}" x-on:click.prevent="const el = document.getElementById('batch-{{ $group }}'); if (el) { el.open = true; el.scrollIntoView(); }">{{ count($groups[$group]) }} {{ $label }}</x-filament::link>
                    @endforeach
                    <label style="display: flex; align-items: center; gap: 0.375rem; font-size: 0.875rem;">
                        <x-filament::input.checkbox x-model="warnings" /> só com aviso
                    </label>
                </div>

                <x-filament::section id="batch-ready" :heading="'Prontas ('.count($groups['ready']).')'">
                    @if ($groups['ready'] === [])
                        <p style="{{ $muted }}">Nenhuma música nova para adicionar.</p>
                    @else
                        <x-filament::button color="gray" size="sm" wire:click="toggleAll">Marcar ou desmarcar todas</x-filament::button>
                        @foreach ($groups['ready'] as $index => $row)
                            @include('filament.import-song-row', ['index' => $index, 'row' => $row, 'doubtful' => false])
                        @endforeach
                    @endif
                </x-filament::section>

                @if ($groups['check'] !== [])
                    <details id="batch-check" wire:ignore.self>
                        <summary style="cursor: pointer; font-weight: 600;">Confira ({{ count($groups['check']) }}): não é certo que seja a mesma música</summary>
                        @foreach ($groups['check'] as $index => $row)
                            @include('filament.import-song-row', ['index' => $index, 'row' => $row, 'doubtful' => true])
                        @endforeach
                    </details>
                @endif

                @if ($groups['repeated'] !== [])
                    <details id="batch-repeated" wire:ignore.self>
                        <summary style="cursor: pointer; font-weight: 600;">Já no catálogo ou repetidas ({{ count($groups['repeated']) }})</summary>
                        <ul style="margin: 0.5rem 0 0; padding: 0; list-style: none; font-size: 0.875rem; overflow-wrap: anywhere;">
                            @foreach ($groups['repeated'] as $row)
                                <li style="padding: 0.25rem 0;">{{ $row['line'] }}</li>
                            @endforeach
                        </ul>
                    </details>
                @endif

                @if ($groups['missing'] !== [])
                    <x-filament::section id="batch-missing" :heading="'Não achadas ('.count($groups['missing']).')'" description="Corrija e busque de novo. O que achar entra nesta mesma lista.">
                        @php($failed = count(array_filter($groups['missing'], fn (array $row) => $row['state'] === 'failed')))
                        @if ($failed > 0)
                            <p style="margin: 0 0 0.75rem; font-size: 0.875rem;">{{ $failed === 1 ? '1 delas não foi achada porque a loja não respondeu: é só buscar de novo.' : $failed.' delas não foram achadas porque a loja não respondeu: é só buscar de novo.' }}</p>
                        @endif
                        <x-filament::input.wrapper>
                            <textarea wire:model="missingLines" rows="4" aria-label="Linhas não achadas" style="width: 100%; border: 0; background: transparent; padding: 0.5rem 0.75rem; font-size: 0.875rem;"></textarea>
                        </x-filament::input.wrapper>
                        <div style="margin-top: 0.75rem;">
                            <x-filament::button color="gray" x-on:click="$wire.searchMissing().then((ok) => ok && search())">Buscar estas de novo</x-filament::button>
                        </div>
                    </x-filament::section>
                @endif

                @if ($groups['ready'] !== [] || $groups['check'] !== [])
                    <div style="position: sticky; bottom: 0.5rem; z-index: 10; display: flex; justify-content: flex-end;">
                        <x-filament::button size="lg" wire:click="add" wire:loading.attr="disabled" :disabled="$chosen === 0">
                            Adicionar {{ $chosen }} {{ $chosen === 1 ? 'música' : 'músicas' }}{{ filled($work) ? ' a '.$work : '' }}
                        </x-filament::button>
                    </div>
                @endif

                <div x-data="{ sure: false }" style="{{ $line }}">
                    <x-filament::button color="gray" x-show="!sure" x-on:click="sure = true">Começar outro lote</x-filament::button>
                    <span x-show="sure" x-cloak role="alert">Descartar esta lista?</span>
                    <x-filament::button color="danger" x-show="sure" x-cloak wire:click="discard">Sim, descartar</x-filament::button>
                    <x-filament::button color="gray" x-show="sure" x-cloak x-on:click="sure = false">Manter</x-filament::button>
                </div>
            </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
