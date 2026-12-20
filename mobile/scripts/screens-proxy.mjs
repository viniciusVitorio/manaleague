// Só para os prints do simulador (screens.sh). Fica entre o app e o ManaLeague de teste:
// entra com o usuário de demonstração e leva /dashboard, a página inicial do app, para a tela da vez.
import http from 'node:http';
import { appendFileSync, readFileSync } from 'node:fs';

const [port, target, sceneFile, logFile] = process.argv.slice(2);
const upstream = new URL(target);
if (!['localhost', '127.0.0.1'].includes(upstream.hostname)) throw new Error('O ambiente dos prints precisa ser local.');
const host = `localhost:${port}`;
const user = { email: 'chandra@manaleague.test', password: 'manaleague123' };
const jar = new Map();

const cookies = () => [...jar].map(([name, value]) => `${name}=${value}`).join('; ');
const keep = headers => (headers['set-cookie'] ?? []).forEach(line => {
  const [, name, value] = /^([^=]+)=([^;]*)/.exec(line);
  jar.set(name, value);
});

function call(method, path, body = '') {
  return new Promise((resolve, reject) => {
    const headers = { host, cookie: cookies(), 'content-type': 'application/x-www-form-urlencoded', 'content-length': Buffer.byteLength(body) };
    http.request(new URL(path, upstream), { method, headers }, res => {
      keep(res.headers);
      let text = '';
      res.setEncoding('utf8').on('data', part => { text += part; }).on('end', () => resolve({ status: res.statusCode, location: res.headers.location ?? '', text }));
    }).on('error', reject).end(body);
  });
}

const form = await call('GET', '/login');
const token = /name="_token" value="([^"]+)"/.exec(form.text)?.[1];
const login = await call('POST', '/login', new URLSearchParams({ _token: token, ...user }).toString());
if (login.status !== 302 || login.location.endsWith('/login')) throw new Error(`Login de teste falhou (${login.status}).`);

http.createServer((req, res) => {
  // Cena: { "path": "/me/decks", "auth": true, "hold": 0 }
  const scene = JSON.parse(readFileSync(sceneFile, 'utf8'));
  appendFileSync(logFile, `${req.method} ${req.url} app=${/ManaLeagueApp\//.test(req.headers['user-agent'] ?? '')}\n`);
  if (req.url === '/dashboard' && scene.path !== '/dashboard') {
    setTimeout(() => res.writeHead(302, { location: scene.path }).end(), scene.hold ?? 0);
    return;
  }
  const headers = { ...req.headers };
  if (scene.auth) headers.cookie = cookies(); else delete headers.cookie;
  const forward = http.request(new URL(req.url, upstream), { method: req.method, headers }, answer => {
    if (scene.auth) keep(answer.headers);
    const sent = { ...answer.headers };
    delete sent['set-cookie'];
    res.writeHead(answer.statusCode, sent);
    answer.pipe(res);
  });
  forward.on('error', () => res.writeHead(502).end());
  req.pipe(forward);
}).listen(Number(port), '127.0.0.1', () => console.log('pronto'));
