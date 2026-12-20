// Ponte entre as páginas e o app (Capacitor). Só é carregado dentro do app (App\Support\NativeApp).
// Cada recurso confere se o plugin existe: sem ele a página continua funcionando como no navegador.
(function () {
    'use strict';

    function plugin(name) {
        var capacitor = window.Capacitor;
        return (capacitor && capacitor.Plugins && capacitor.Plugins[name]) || null;
    }

    function ignore() {}

    // O QR Code pode ter qualquer coisa: só abre endereço do próprio ManaLeague.
    function siteUrl(text, origin) {
        var url;
        try { url = new URL(String(text).trim()); } catch (e) { return null; }
        return url.origin === origin && !url.username && !url.password ? url.href : null;
    }

    function tap() {
        var haptics = plugin('Haptics');
        if (haptics) haptics.impact({ style: 'LIGHT' }).catch(ignore);
    }

    function scan() {
        var scanner = plugin('CapacitorBarcodeScanner');
        if (!scanner) return Promise.resolve();
        // hint 0 = QR Code; câmera 1 = traseira; orientação 3 = acompanha o aparelho.
        return scanner.scanBarcode({
            hint: 0, cameraDirection: 1, scanOrientation: 3, scanButton: false, scanText: ' ',
            scanInstructions: 'Aponte para o QR Code do evento ou da mesa',
            cancelButtonAccessibilityLabel: 'Cancelar', torchButtonOnAccessibilityLabel: 'Desligar lanterna', torchButtonOffAccessibilityLabel: 'Ligar lanterna'
        }).then(function (result) {
            var url = siteUrl(result.ScanResult, window.location.origin);
            if (url) window.location.assign(url);
            else window.alert('Este QR Code não é do ManaLeague.');
        }, function (error) {
            if (error && error.code === 'OS-PLUG-BARC-0006') return; // a pessoa fechou a câmera
            window.alert(error && error.code === 'OS-PLUG-BARC-0007'
                ? 'Libere a câmera em Ajustes > ManaLeague para ler o QR Code.'
                : 'Não foi possível ler o QR Code. Tente de novo.');
        });
    }

    // Hora e bateria: claras no tema escuro, escuras no tema claro.
    function syncStatusBar() {
        var bar = plugin('StatusBar');
        if (bar) bar.setStyle({ style: document.documentElement.dataset.theme === 'light' ? 'LIGHT' : 'DARK' }).catch(ignore);
    }

    window.ManaNative = { tap: tap, scan: scan, siteUrl: siteUrl };

    document.addEventListener('click', function (event) {
        if (event.target.closest && event.target.closest('[data-native-scan]')) scan();
    });

    function start() {
        var splash = plugin('SplashScreen');
        if (splash) splash.hide().catch(ignore);
        syncStatusBar();
        new MutationObserver(syncStatusBar).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
