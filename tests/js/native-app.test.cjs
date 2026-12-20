const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const ORIGIN = 'https://manaleague.com.br';

function load(file, plugins, extra = {}) {
  const calls = [];
  const listeners = {};
  const plugin = (name, impl) => new Proxy(impl, { get: (target, method) => options => { calls.push([name, method, options]); return target[method] ? target[method](options) : Promise.resolve(); } });
  const button = { disabled: false, addEventListener: (type, fn) => { listeners.retry = fn; } };
  const message = { textContent: '' };
  const store = new Map();
  const window = {
    Capacitor: plugins && { Plugins: Object.fromEntries(Object.entries(plugins).map(([name, impl]) => [name, plugin(name, impl)])) },
    location: { origin: ORIGIN, assign: url => calls.push(['assign', url]) },
    alert: text => calls.push(['alert', text]),
    addEventListener: (type, fn) => { listeners[type] = fn; },
  };
  const context = vm.createContext({
    window, URL, AbortController, setTimeout, clearTimeout, setInterval: () => 0, Date, Promise, String, Number,
    MutationObserver: class { observe() {} },
    location: { replace: url => calls.push(['replace', url]) },
    sessionStorage: { getItem: key => store.get(key) ?? null, setItem: (key, value) => store.set(key, value) },
    document: { readyState: 'complete', documentElement: { dataset: { theme: 'dark' } }, addEventListener: (type, fn) => { listeners[type] = fn; }, getElementById: id => (id === 'retry' ? button : message) },
    ...extra,
  });
  vm.runInContext(fs.readFileSync(path.join(root, file), 'utf8'), context);
  return { calls, listeners, message, native: window.ManaNative };
}
const settle = () => new Promise(resolve => setTimeout(resolve, 5));
const scanner = ScanResult => ({ CapacitorBarcodeScanner: { scanBarcode: () => Promise.resolve({ ScanResult }) } });

test('QR Code opens only ManaLeague addresses', async () => {
  const { native } = load('public/js/native-app.js', {});
  assert.equal(native.siteUrl(` ${ORIGIN}/join/abc `, ORIGIN), `${ORIGIN}/join/abc`);
  for (const bad of ['https://manaleague.com.br.evil.com/join/a', 'https://manaleague.com.br@evil.com/', 'https://user@manaleague.com.br/', 'http://manaleague.com.br/', 'javascript:alert(1)', 'texto', '']) {
    assert.equal(native.siteUrl(bad, ORIGIN), null, bad);
  }

  const good = load('public/js/native-app.js', scanner(`${ORIGIN}/mesa/ABCDEF`));
  await good.native.scan();
  assert.ok(good.calls.some(([type, url]) => type === 'assign' && url === `${ORIGIN}/mesa/ABCDEF`));

  const evil = load('public/js/native-app.js', scanner('https://evil.com'));
  await evil.native.scan();
  assert.ok(!evil.calls.some(([type]) => type === 'assign'));
  assert.ok(evil.calls.some(([type]) => type === 'alert'));
});

test('closing the camera is silent and a denied camera explains what to do', async () => {
  const failing = code => ({ CapacitorBarcodeScanner: { scanBarcode: () => Promise.reject({ code }) } });
  const closed = load('public/js/native-app.js', failing('OS-PLUG-BARC-0006'));
  await closed.native.scan();
  assert.ok(!closed.calls.some(([type]) => type === 'alert'));
  const denied = load('public/js/native-app.js', failing('OS-PLUG-BARC-0007'));
  await denied.native.scan();
  assert.match(denied.calls.find(([type]) => type === 'alert')[1], /Ajustes/);
});

test('startup hides the splash and matches the status bar; missing plugins do not break the page', async () => {
  const { calls, native } = load('public/js/native-app.js', { SplashScreen: {}, StatusBar: {}, Haptics: {} });
  native.tap();
  assert.ok(calls.some(([name, method]) => name === 'SplashScreen' && method === 'hide'));
  assert.equal(calls.find(([name]) => name === 'StatusBar')[2].style, 'DARK');
  assert.equal(calls.find(([name]) => name === 'Haptics')[1], 'impact');
  const bare = load('public/js/native-app.js', null);
  bare.native.tap();
  await bare.native.scan();
  assert.deepEqual(bare.calls, []);
});

test('offline page returns by itself once, without bouncing, and the button always retries', async () => {
  const online = load('mobile/www/offline.js', null, { fetch: () => Promise.resolve({}) });
  await settle();
  const back = () => online.calls.filter(([type]) => type === 'replace').length;
  assert.deepEqual(online.calls, [['replace', `${ORIGIN}/dashboard`]]);
  online.listeners.online();
  await settle();
  assert.equal(back(), 1);
  online.listeners.retry();
  await settle();
  assert.equal(back(), 2);

  const offline = load('mobile/www/offline.js', null, { fetch: () => Promise.reject(new Error('offline')) });
  await settle();
  offline.listeners.retry();
  await settle();
  assert.deepEqual(offline.calls, []);
  assert.match(offline.message.textContent, /Ainda sem conexão/);
});
