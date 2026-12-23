<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Versões para aprovar</title>
<style>
    body { font: 15px/1.5 system-ui, sans-serif; margin: 0; background: #0e1f19; color: #f3efe2; }
    header { position: sticky; top: 0; background: #142a21; padding: 12px 16px; display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; }
    input[type=search] { font: inherit; padding: 8px; min-width: 16ch; }
    button { font: inherit; padding: 8px 14px; cursor: pointer; }
    main { max-width: 960px; margin: 0 auto; padding: 16px; display: grid; gap: 10px; }
    article { border: 1px solid #2c4a3d; border-radius: 8px; padding: 12px; }
    label { display: flex; gap: 8px; font-weight: 600; cursor: pointer; }
    .versions { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px; margin-top: 8px; }
    .versions small { display: block; color: #a9bfb4; }
    audio { width: 100%; margin-top: 4px; }
    .doubt { color: #f2c14e; margin: 6px 0 0; }
    [hidden] { display: none; }
</style>
</head>
<body>
<header>
    <strong id="chosen"></strong>
    <input type="search" id="filter" placeholder="Filtrar artista ou música" aria-label="Filtrar">
    <label><input type="checkbox" id="doubtful"> só as duvidosas</label>
    <button type="button" id="download">Baixar aprovadas.json</button>
    <small>{{ $counts['checked'] }} conferidas · {{ $counts['proposed'] }} propostas · {{ $counts['same'] }} sem mudança · {{ $counts['unmatched'] }} sem correspondência segura · {{ $counts['live_leads'] }} em que a mais tocada é ao vivo</small>
</header>
<main id="list"></main>
<script>
const rows = {{ Js::from($rows) }};
// Ticks survive a reload, keyed by the swap itself.
const KEY = 'versions-ticks';
let saved = {};
try { saved = JSON.parse(localStorage.getItem(KEY)) ?? {}; } catch {}
const id = (row) => `${row.change.id}:${row.change.itunes_id ?? 'nome'}`;
const ticked = (row) => saved[id(row)] ?? row.doubts.length === 0;
const list = document.getElementById('list');
const element = (tag, text, className) => {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
};
const clock = (seconds) => `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
const version = (heading, album, year, length, rank, url) => {
    const box = element('div');
    box.append(element('strong', heading), element('div', album),
        element('small', [year, clock(length), rank ? `popularidade ${rank.toLocaleString('pt-BR')}` : null].filter(Boolean).join(' · ')));
    const audio = element('audio');
    audio.controls = true;
    audio.preload = 'none';
    audio.volume = 0.2;
    audio.src = url;
    box.append(audio);
    return box;
};
const count = () => document.getElementById('chosen').textContent = `${rows.filter(ticked).length} marcadas de ${rows.length}`;
const cards = rows.map((row) => {
    const card = element('article');
    const label = element('label');
    const box = element('input');
    box.type = 'checkbox';
    box.checked = ticked(row);
    box.onchange = () => {
        saved[id(row)] = box.checked;
        try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch {}
        count();
    };
    const renamed = row.change.title !== row.current.title ? ` → "${row.change.title}"` : '';
    label.append(box, element('span', `${row.current.artist} — ${row.current.title}${renamed}`));
    card.append(label);
    if (row.change.itunes_id) {
        const versions = element('div', undefined, 'versions');
        versions.append(
            version('Hoje', row.current.album, row.current.year, row.current.length, row.current_rank, row.current.preview_url),
            version(row.remaster ? 'Nova (remaster)' : 'Nova', row.change.album, row.change.release_date.slice(0, 4), row.change.length, row.rank, row.change.preview_url),
        );
        card.append(versions);
    } else {
        card.append(element('small', 'Só o nome muda.'));
    }
    if (row.doubts.length) card.append(element('p', `Confira: ${row.doubts.join('; ')}.`, 'doubt'));
    list.append(card);
    return card;
});
const filter = () => {
    const text = document.getElementById('filter').value.toLowerCase();
    const doubtful = document.getElementById('doubtful').checked;
    rows.forEach((row, i) => {
        cards[i].hidden = !`${row.current.artist} ${row.current.title}`.toLowerCase().includes(text) || (doubtful && !row.doubts.length);
    });
};
document.getElementById('filter').oninput = filter;
document.getElementById('doubtful').onchange = filter;
document.getElementById('download').onclick = () => {
    const link = element('a');
    link.href = URL.createObjectURL(new Blob([JSON.stringify(rows.filter(ticked).map((row) => row.change))], { type: 'application/json' }));
    link.download = 'aprovadas.json';
    link.click();
};
count();
</script>
</body>
</html>
