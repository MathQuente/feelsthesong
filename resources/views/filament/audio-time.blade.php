{{-- The upload preview has a play button and a bar, no clock. The seconds are what "Começar no segundo" takes. --}}
<script>
    (() => {
        const clock = (seconds) => `${Math.floor(seconds / 60)}:${String(Math.floor(seconds % 60)).padStart(2, '0')}`

        const show = ({ target }) => {
            const player = target instanceof HTMLAudioElement && target.closest('.filepond--media-preview')?.querySelector('.audioplayer')

            if (! player || ! Number.isFinite(target.duration)) {
                return
            }

            let time = player.querySelector('[data-audio-time]')

            if (! time) {
                time = document.createElement('span')
                time.dataset.audioTime = ''
                // In one row: below the bar, the preview cuts it off.
                player.style.cssText = 'display: flex; align-items: center'
                player.querySelector('.playpausebtn').style.flex = 'none'
                player.querySelector('.timeline').style.cssText = 'flex: 1; min-width: 0'
                time.style.cssText = 'flex: none; margin-inline-start: 0.75rem; color: white; font-size: 0.75rem; font-variant-numeric: tabular-nums; white-space: nowrap'
                player.append(time)
            }

            time.textContent = `${clock(target.currentTime)} / ${clock(target.duration)} · ${Math.floor(target.currentTime)} s`
        }

        // Media events do not bubble, so they are caught on the way down, for players added later too.
        for (const event of ['loadedmetadata', 'durationchange', 'timeupdate']) {
            document.addEventListener(event, show, true)
        }
    })()
</script>
