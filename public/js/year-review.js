(() => {
    'use strict';
    // Retrospectiva do ano em modo stories: uma tela por vez, barra de progresso, toque nas laterais,
    // arrastar, setas do teclado e segurar para pausar. Sem este script as telas ficam empilhadas.
    const root = document.querySelector('[data-yir]');
    if (!root) return;

    const track = root.querySelector('.yir-track');
    const slides = [...track.querySelectorAll('.yir-slide')];
    const progress = root.querySelector('.yir-progress');
    const prevButton = root.querySelector('[data-yir-prev]');
    const nextButton = root.querySelector('[data-yir-next]');
    const pauseButton = root.querySelector('[data-yir-pause]');
    const restartButton = root.querySelector('[data-yir-restart]');
    const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const DURATION = 7000;
    let index = 0;
    let paused = false;

    root.classList.add('is-story');
    root.style.setProperty('--yir-time', `${DURATION}ms`);
    progress.replaceChildren(...slides.map(() => {
        const bar = document.createElement('span');
        bar.append(document.createElement('i'));
        return bar;
    }));
    const bars = [...progress.children];
    // Os itens de cada tela entram um depois do outro.
    slides.forEach(slide => [...slide.children].forEach((child, i) => child.style.setProperty('--i', String(i))));
    // Sem animação, sem avanço automático: a pessoa passa as telas no próprio ritmo.
    if (reduceMotion) pauseButton.hidden = true;

    function countUp(slide) {
        if (reduceMotion) return;
        slide.querySelectorAll('[data-yir-count]').forEach(el => {
            const target = Number(el.dataset.yirCount) || 0;
            const start = performance.now();
            const step = now => {
                const t = Math.min(1, (now - start) / 900);
                el.textContent = String(Math.round(target * (1 - Math.pow(1 - t, 3))));
                if (t < 1) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        });
    }

    function show(next) {
        index = Math.max(0, Math.min(slides.length - 1, next));
        slides.forEach((slide, i) => {
            const active = i === index;
            slide.classList.toggle('is-active', active);
            slide.inert = !active;
            slide.setAttribute('aria-hidden', active ? 'false' : 'true');
        });
        bars.forEach((bar, i) => {
            bar.classList.toggle('is-done', i < index);
            bar.classList.remove('is-active');
        });
        void bars[index].offsetWidth; // reinicia a animação da barra
        bars[index].classList.add('is-active');
        prevButton.disabled = index === 0;
        nextButton.disabled = index === slides.length - 1;
        countUp(slides[index]);
    }

    function setPaused(value) {
        paused = value;
        root.classList.toggle('is-paused', paused);
        pauseButton.setAttribute('aria-label', paused ? 'Continuar' : 'Pausar');
        pauseButton.title = paused ? 'Continuar' : 'Pausar';
    }

    progress.addEventListener('animationend', () => {
        if (!paused && index < slides.length - 1) show(index + 1);
    });

    prevButton.addEventListener('click', () => show(index - 1));
    nextButton.addEventListener('click', () => show(index + 1));
    pauseButton.addEventListener('click', () => setPaused(!paused));
    restartButton.addEventListener('click', () => { setPaused(false); show(0); });

    // Toque: lado esquerdo volta, o resto avança. Segurar pausa; arrastar para o lado troca de tela.
    let pointer = null;
    track.addEventListener('pointerdown', event => {
        if (event.target.closest('a, button')) return;
        pointer = { x: event.clientX, y: event.clientY, held: false, wasPaused: paused };
        pointer.timer = setTimeout(() => { pointer.held = true; setPaused(true); }, 220);
    });
    const release = event => {
        if (!pointer) return;
        clearTimeout(pointer.timer);
        const dx = event.clientX - pointer.x;
        const dy = event.clientY - pointer.y;
        const { held, wasPaused } = pointer;
        pointer = null;
        if (event.type === 'pointercancel') { if (held) setPaused(wasPaused); return; }
        if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) { if (held) setPaused(wasPaused); show(dx < 0 ? index + 1 : index - 1); return; }
        if (held) { setPaused(wasPaused); return; }
        const rect = track.getBoundingClientRect();
        show(event.clientX - rect.left < rect.width * 0.3 ? index - 1 : index + 1);
    };
    track.addEventListener('pointerup', release);
    track.addEventListener('pointercancel', release);

    document.addEventListener('keydown', event => {
        if (event.defaultPrevented || event.target.closest('input, textarea, select, [contenteditable]')) return;
        if (event.key === 'ArrowRight') show(index + 1);
        if (event.key === 'ArrowLeft') show(index - 1);
    });
    document.addEventListener('visibilitychange', () => { if (document.hidden) setPaused(true); });

    const start = slides.findIndex(slide => `#${slide.id}` === location.hash);
    show(start > 0 ? start : 0);

    // ---------- Imagem para os stories (1080×1920), desenhada no aparelho ----------
    const dataEl = document.getElementById('yir-data');
    const shareBox = root.querySelector('[data-yir-share]');
    if (!dataEl || !shareBox) return;
    const data = JSON.parse(dataEl.textContent);
    const feedback = root.querySelector('[data-yir-feedback]');
    const fileName = `manaleague-retrospectiva-${data.year}.png`;
    const MANA = { w: '#f8f6d8', u: '#7cb6e8', b: '#a59a9a', r: '#f08a6c', g: '#7fc495', c: '#c9c2bd' };
    shareBox.hidden = false;

    function loadArt(url) {
        return new Promise(resolve => {
            if (!url) return resolve(null);
            const img = new Image();
            img.crossOrigin = 'anonymous'; // a arte vem do Scryfall, que libera CORS; sem isso o canvas não exporta
            img.onload = () => resolve(img);
            img.onerror = () => resolve(null);
            img.src = url;
        });
    }

    function fit(ctx, text, width) {
        if (ctx.measureText(text).width <= width) return text;
        let cut = text;
        while (cut.length > 1 && ctx.measureText(`${cut}…`).width > width) cut = cut.slice(0, -1);
        return `${cut.trimEnd()}…`;
    }

    // Quebra o texto por palavra em até maxLines linhas; só a última leva reticências se ainda faltar espaço.
    function wrap(ctx, text, width, maxLines) {
        const lines = [];
        let line = '';
        for (const word of text.split(/\s+/).filter(Boolean)) {
            const next = line ? `${line} ${word}` : word;
            if (!line || ctx.measureText(next).width <= width) { line = next; continue; }
            lines.push(line);
            line = word;
        }
        if (line) lines.push(line);
        const kept = lines.slice(0, maxLines);
        if (lines.length > maxLines) kept[maxLines - 1] = fit(ctx, lines.slice(maxLines - 1).join(' '), width);
        return kept.map(item => fit(ctx, item, width));
    }

    function roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    async function render() {
        await document.fonts?.ready;
        const font = getComputedStyle(document.body).fontFamily || 'sans-serif';
        const canvas = document.createElement('canvas');
        canvas.width = 1080; canvas.height = 1920;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#111113';
        ctx.fillRect(0, 0, 1080, 1920);

        const art = await loadArt(data.deck?.art);
        let top = 560;
        if (art) {
            const scale = Math.max(1080 / art.width, 900 / art.height);
            const w = art.width * scale, h = art.height * scale;
            ctx.drawImage(art, (1080 - w) / 2, (900 - h) / 2.5, w, h);
            const fade = ctx.createLinearGradient(0, 200, 0, 900);
            fade.addColorStop(0, 'rgba(17,17,19,.15)');
            fade.addColorStop(1, '#111113');
            ctx.fillStyle = fade;
            ctx.fillRect(0, 0, 1080, 900);
            top = 760;
        }

        ctx.textBaseline = 'alphabetic';
        ctx.fillStyle = 'rgba(255,255,255,.75)';
        ctx.font = `600 34px ${font}`;
        ctx.fillText(`RETROSPECTIVA ${data.year}`, 80, 150);
        ctx.fillStyle = '#fafafa';
        ctx.font = `800 92px ${font}`;
        wrap(ctx, data.name, 920, 2).forEach((line, i) => ctx.fillText(line, 80, 250 + i * 100));

        ctx.fillStyle = MANA.u;
        ctx.font = `800 260px ${font}`;
        ctx.fillText(String(data.played), 64, top + 200);
        ctx.fillStyle = '#fafafa';
        ctx.font = `500 50px ${font}`;
        ctx.fillText(data.played === 1 ? 'partida confirmada' : 'partidas confirmadas', 80, top + 280);
        ctx.fillStyle = 'rgba(255,255,255,.7)';
        ctx.font = `500 40px ${font}`;
        ctx.fillText(`${data.winrate}% de aproveitamento · ${data.record}`, 80, top + 345);

        const tiles = [];
        if (data.deck) tiles.push({ label: 'Deck do ano', value: data.deck.name, wide: true });
        if (data.rival) tiles.push({ label: 'Rival do ano', value: `${data.rival.name} · ${data.rival.score}` });
        if (data.ranked) tiles.push({ label: 'Pico no Ranked', value: `${data.ranked.rating} · ${data.ranked.division}` });
        if (data.streak >= 2) tiles.push({ label: 'Maior sequência', value: `${data.streak} vitórias` });
        if (data.month) tiles.push({ label: 'Mês mais intenso', value: data.month });

        let y = top + 410, column = 0;
        for (const tile of tiles.slice(0, data.deck ? 5 : 4)) {
            const w = tile.wide ? 920 : 450;
            const x = tile.wide ? 80 : 80 + column * 470;
            if (y + 170 > 1760) break;
            ctx.fillStyle = '#1c1c1f';
            roundRect(ctx, x, y, w, 170, 24);
            ctx.fill();
            ctx.fillStyle = 'rgba(255,255,255,.6)';
            ctx.font = `500 30px ${font}`;
            ctx.fillText(tile.label, x + 36, y + 62);
            ctx.fillStyle = '#fafafa';
            ctx.font = `700 46px ${font}`;
            ctx.fillText(fit(ctx, tile.value, w - 72), x + 36, y + 128);
            if (tile.wide || column === 1) { y += 190; column = 0; } else { column = 1; }
        }

        // Assinatura: as cinco cores de mana e o endereço do site.
        ['w', 'u', 'b', 'r', 'g'].forEach((color, i) => {
            ctx.fillStyle = MANA[color];
            ctx.beginPath();
            ctx.arc(96 + i * 40, 1830, 13, 0, Math.PI * 2);
            ctx.fill();
        });
        ctx.fillStyle = 'rgba(255,255,255,.75)';
        ctx.font = `600 36px ${font}`;
        ctx.textAlign = 'right';
        ctx.fillText(data.site, 1000, 1843);

        return new Promise((resolve, reject) => canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('PNG indisponível')), 'image/png'));
    }

    function download(blob) {
        const url = URL.createObjectURL(blob);
        const anchor = document.createElement('a');
        anchor.href = url; anchor.download = fileName;
        document.body.append(anchor); anchor.click(); anchor.remove();
        setTimeout(() => URL.revokeObjectURL(url), 10000);
    }

    // A imagem fica pronta antes do toque: o Safari só abre o compartilhamento se ele vier logo depois do gesto.
    let image = null;
    const prepare = () => (image ??= render().catch(error => { image = null; throw error; }));
    if ('requestIdleCallback' in window) requestIdleCallback(() => prepare().catch(() => {}));
    else setTimeout(() => prepare().catch(() => {}), 1500);

    root.querySelector('[data-yir-download]').addEventListener('click', async () => {
        setPaused(true);
        try { download(await prepare()); feedback.textContent = 'Imagem baixada.'; }
        catch { feedback.textContent = 'Não foi possível gerar a imagem. Tente outro navegador.'; }
    });

    root.querySelector('[data-yir-share-story]').addEventListener('click', async () => {
        setPaused(true);
        try {
            const blob = await prepare();
            const file = new File([blob], fileName, { type: 'image/png' });
            if (navigator.canShare?.({ files: [file] }) && navigator.share) {
                await navigator.share({ files: [file], title: `Minha retrospectiva ${data.year}` });
                feedback.textContent = 'Imagem compartilhada.';
            } else {
                download(blob);
                feedback.textContent = 'Seu navegador não abre o compartilhamento. A imagem foi baixada para você postar.';
            }
        } catch (error) {
            feedback.textContent = error.name === 'AbortError' ? 'Compartilhamento cancelado.' : 'Falha ao compartilhar. Use Baixar imagem.';
        }
    });
})();
