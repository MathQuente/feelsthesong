{{-- Inline styles: the panel's stylesheet only has the classes Filament itself uses. --}}
@if (filled($url))
    {{-- The modal only hides its content when closed, so the audio is paused when it leaves the screen or the DOM. --}}
    <div
        x-data="{ destroy() { $refs.audio.pause() } }"
        {{-- Starts paused and quiet (15%): it only plays when the person presses play. --}}
        x-init="$refs.audio.volume = 0.15"
        style="display: flex; align-items: center; gap: 1rem;">
        @if (filled($cover ?? null))
            <img src="{{ $cover }}" alt="" style="width: 5rem; height: 5rem; flex-shrink: 0; border-radius: 0.5rem; object-fit: cover;" />
        @endif
        <div style="min-width: 0; flex: 1;">
            @if (filled($title ?? null))
                <p style="margin: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 0.875rem; font-weight: 500;">{{ $title }}</p>
            @endif
            <audio x-ref="audio" x-intersect:leave="$el.pause()" controls preload="none" src="{{ $url }}" style="margin-top: 0.25rem; width: 100%;"></audio>
        </div>
    </div>
@else
    <p style="margin: 0; font-size: 0.875rem; color: #6b7280;">Sem link de áudio.</p>
@endif
