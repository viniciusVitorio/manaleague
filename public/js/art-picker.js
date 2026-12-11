// Preferências: escolher a carta cuja arte vai no fundo do seu lado do contador de vida (Commander/Brawl).
// Busca pelo mesmo endpoint do deck builder; só o id da carta vai para o servidor (a URL da arte vem do Scryfall lá).
(function () {
    'use strict';

    function setup(box) {
        if (box.dataset.ready) return;
        box.dataset.ready = '1';
        const id = box.querySelector('[data-art-id]');
        const search = box.querySelector('[data-art-search]');
        const list = box.querySelector('[data-art-results]');
        const thumb = box.querySelector('[data-art-thumb]');
        const name = box.querySelector('[data-art-name]');
        const clear = box.querySelector('[data-art-clear]');
        let timer = null, seq = 0;

        function show(card) {
            id.value = card ? card.scryfall_id : 'none';
            thumb.style.backgroundImage = card ? 'url("' + card.art_url + '")' : '';
            name.textContent = card ? card.name + ' (salve as preferências)' : 'Nenhuma (salve as preferências)';
            clear.hidden = !card;
            list.hidden = true;
            list.textContent = '';
            search.value = '';
        }

        clear.addEventListener('click', () => show(null));
        search.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
        search.addEventListener('input', () => {
            clearTimeout(timer);
            const q = search.value.trim();
            if (q.length < 2) { list.hidden = true; return; }
            timer = setTimeout(async () => {
                const mine = ++seq;
                try {
                    const res = await fetch(box.dataset.searchUrl + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                    const data = res.ok ? await res.json() : { data: [] };
                    if (mine !== seq) return;
                    list.textContent = '';
                    (data.data || []).filter((c) => c.art_url && !c.is_token).slice(0, 8).forEach((card) => {
                        const li = document.createElement('li');
                        const b = document.createElement('button');
                        b.type = 'button';
                        const t = document.createElement('span');
                        t.className = 'art-pick-thumb';
                        t.style.backgroundImage = 'url("' + card.art_url + '")';
                        const n = document.createElement('span');
                        n.textContent = card.name;
                        b.append(t, n);
                        b.addEventListener('click', () => show(card));
                        li.append(b);
                        list.append(li);
                    });
                    if (!list.children.length) { const li = document.createElement('li'); li.className = 'art-pick-empty'; li.textContent = 'Nenhuma carta encontrada.'; list.append(li); }
                    list.hidden = false;
                } catch (e) { /* sem conexão: tenta de novo ao digitar */ }
            }, 300);
        });
    }

    const run = () => document.querySelectorAll('[data-art-picker]').forEach(setup);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
    document.addEventListener('manaleague:updated', run);
})();
