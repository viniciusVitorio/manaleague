// Sala da mesa Commander casual: copiar/compartilhar o link e, quando quem criou começa a mesa (a tela se atualiza sozinha
// por live-refresh.js), levar quem estava esperando direto para o contador de vida.
(function () {
    'use strict';

    document.addEventListener('click', function (e) {
        var copy = e.target.closest('[data-pod-copy]');
        if (copy) {
            var field = document.getElementById(copy.dataset.podCopy);
            var label = copy.textContent;
            var done = function () { copy.textContent = 'Copiado!'; setTimeout(function () { copy.textContent = label; }, 1500); };
            if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(field.value).then(done, function () { field.select(); });
            else { field.select(); try { if (document.execCommand('copy')) done(); } catch (err) { /* fica selecionado */ } }
            return;
        }
        var share = e.target.closest('[data-pod-share]');
        if (share && navigator.share) navigator.share({ title: share.dataset.title, url: share.dataset.url }).catch(function () {});
    });

    function setup() {
        if (navigator.share) document.querySelectorAll('[data-pod-share]').forEach(function (b) { b.hidden = false; });
    }

    // Só quem estava na sala quando a mesa começou é levado ao contador (quem abre a página depois vê o botão).
    document.addEventListener('manaleague:updated', function () {
        var started = document.querySelector('[data-pod-started]');
        if (started && started.dataset.href) window.location.assign(started.dataset.href);
        setup();
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', setup); else setup();
})();
