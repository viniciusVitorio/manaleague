// Página local do app, aberta pelo Capacitor quando o site não carrega (server.errorPath).
// Também aparece quando uma navegação é só interrompida, então ela testa a conexão e volta sozinha.
(function () {
    'use strict';

    var SITE = 'https://manaleague.com.br';
    var AUTO_GAP = 10000; // Intervalo mínimo entre voltas automáticas: evita ficar pulando entre o site e esta tela.
    var busy = false;

    // no-cors: basta saber se o servidor respondeu. O conteúdo não é lido.
    function reachable() {
        var abort = new AbortController();
        var timer = setTimeout(function () { abort.abort(); }, 8000);
        return fetch(SITE + '/favicon.ico', { mode: 'no-cors', cache: 'no-store', signal: abort.signal })
            .then(function () { return true; }, function () { return false; })
            .finally(function () { clearTimeout(timer); });
    }

    function attempt(auto) {
        if (busy) return Promise.resolve();
        if (auto && Date.now() - Number(sessionStorage.getItem('last-auto') || 0) < AUTO_GAP) return Promise.resolve();
        var button = document.getElementById('retry');
        busy = true;
        button.disabled = true;
        return reachable().then(function (ok) {
            busy = false;
            button.disabled = false;
            if (ok) {
                if (auto) sessionStorage.setItem('last-auto', String(Date.now()));
                location.replace(SITE + '/dashboard');
            } else if (!auto) {
                document.getElementById('message').textContent = 'Ainda sem conexão com o ManaLeague. Tente de novo em instantes.';
            }
        });
    }

    var splash = window.Capacitor && window.Capacitor.Plugins && window.Capacitor.Plugins.SplashScreen;
    if (splash) splash.hide().catch(function () {});
    document.getElementById('retry').addEventListener('click', function () { attempt(false); });
    window.addEventListener('online', function () { attempt(true); });
    setInterval(function () { attempt(true); }, AUTO_GAP);
    attempt(true);
})();
