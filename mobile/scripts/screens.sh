#!/usr/bin/env bash
# Abre o app compilado no simulador e tira prints contra um ManaLeague de teste, nesta mesma máquina.
# Nunca usa produção: o endereço é trocado só na cópia compilada. Roda no macOS (.github/workflows/ios.yml).
# Uso: screens.sh <App.app> <pasta dos prints> <iPhone simulado, já ligando>
set -euo pipefail

app=$1 out=$2 device=$3
root=$(cd "$(dirname "$0")/../.." && pwd)
work=$(mktemp -d)
bundle=br.com.manaleague.app
site=http://localhost:8123
scene=$work/scene.json requests=$work/requests.log
php_pid='' proxy_pid=''
mkdir -p "$out"
: > "$requests"

cleanup() {
  cp "$requests" "$work"/*.log "$out/" 2>/dev/null || true
  [ -z "$proxy_pid" ] || kill "$proxy_pid" 2>/dev/null || true
  [ -z "$php_pid" ] || kill "$php_pid" 2>/dev/null || true
}
trap cleanup EXIT

wait_for() { # descrição, segundos, comando...
  local what=$1 limit=$2 end; shift 2
  end=$((SECONDS + limit))
  until "$@" >/dev/null 2>&1; do
    [ "$SECONDS" -lt "$end" ] || { echo "Tempo esgotado: $what" >&2; return 1; }
    sleep 0.5
  done
}

# ManaLeague de teste, com banco novo e dados de demonstração.
export APP_ENV=local APP_DEBUG=false APP_URL=$site DB_CONNECTION=sqlite DB_DATABASE=$work/app.sqlite
export SESSION_DRIVER=database CACHE_STORE=database QUEUE_CONNECTION=sync BROADCAST_CONNECTION=null MAIL_MAILER=log LOG_CHANNEL=stderr PHP_CLI_SERVER_WORKERS=4
APP_KEY="base64:$(openssl rand -base64 32)"; export APP_KEY
touch "$DB_DATABASE"
(cd "$root" && php artisan migrate --force --quiet && php artisan db:seed --class=DemoSeeder --force)
life=$(sqlite3 "$DB_DATABASE" "select '/tournaments/' || m.tournament_id || '/matches/' || m.id || '/life' from matches m join players p on p.id in (m.player_one_id, m.player_two_id) where m.status = 'pending' and m.player_one_id is not null and m.player_two_id is not null and p.name = 'Chandra' order by m.id limit 1")
[ -n "$life" ]
(cd "$root/public" && exec php -S 127.0.0.1:8124 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) > "$work/php.log" 2>&1 & php_pid=$!
site_ready() { curl -sf http://127.0.0.1:8124/login | grep -q 'name="_token"'; }
wait_for 'site de teste' 60 site_ready
echo '{"path":"/login","auth":false}' > "$scene"
node "$root/mobile/scripts/screens-proxy.mjs" 8123 http://127.0.0.1:8124 "$scene" "$requests" > "$work/proxy.log" 2>&1 & proxy_pid=$!
wait_for 'login de teste' 60 grep -q pronto "$work/proxy.log"

# O mesmo app compilado, apontando para o ambiente de teste.
cp -R "$app" "$work/App.app"; app=$work/App.app
plutil -replace server.url -string "$site" -r "$app/capacitor.config.json"
sed -i '' "s#https://manaleague.com.br#$site#" "$app/public/offline.js"
plutil -replace NSAppTransportSecurity -json '{"NSAllowsLocalNetworking":true}' "$app/Info.plist"

xcrun simctl bootstatus "$device" -b > "$work/boot.log" # a primeira vez leva alguns minutos
xcrun simctl ui "$device" appearance dark
xcrun simctl status_bar "$device" override --time 9:41 --batteryState charged --batteryLevel 100 --wifiBars 3 --cellularBars 4
xcrun simctl install "$device" "$app"

open_app() { # nome
  xcrun simctl terminate "$device" "$bundle" 2>/dev/null || true
  xcrun simctl launch --console-pty "$device" "$bundle" > "$work/app-$1.log" 2>&1 &
}
shot() { xcrun simctl io "$device" screenshot "$out/$1.png"; }
page_ready() { tail -n "+$2" "$requests" | grep -qF "GET $1 app=true"; }
native_ready() { grep -q 'SplashScreen hide' "$work/app-$1.log"; }

page() { # nome, endereço, com login?
  local from=$(($(wc -l < "$requests") + 1))
  echo "{\"path\":\"$2\",\"auth\":$3}" > "$scene"
  open_app "$1"
  wait_for "$1: página" 60 page_ready "$2" "$from"
  # O script do app escondeu a abertura: a ponte nativa funciona nesta página.
  wait_for "$1: ponte nativa" 60 native_ready "$1"
  sleep 3 # imagens e animações
  shot "$1"
}

page 02-login /login false
page 03-painel /dashboard true
# A resposta demora de propósito: o print sai com a página pedida e a abertura ainda na tela.
from=$(($(wc -l < "$requests") + 1))
echo '{"path":"/login","auth":false,"hold":8000}' > "$scene"
open_app 01-abertura
wait_for 'abertura' 60 page_ready /dashboard "$from"
shot 01-abertura
page 04-decks /me/decks true
page 05-contador "$life" true

# Sem servidor, o app tem que cair sozinho na tela local.
kill "$proxy_pid"; wait "$proxy_pid" 2>/dev/null || true; proxy_pid=''
open_app 06-sem-internet
wait_for 'sem internet' 60 native_ready 06-sem-internet
sleep 2
shot 06-sem-internet
