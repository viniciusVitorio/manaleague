# App iOS

O app é uma casca nativa (Capacitor) que abre o ManaLeague em tela cheia e dá às páginas acesso a recursos do iPhone.
Telas, regras e dados continuam no servidor: um deploy do site atualiza o app sem passar pela loja.

Os diagramas fazem parte da entrega: mudou o app, atualize o diagrama junto.

## Onde estamos

| Parte | Situação |
|---|---|
| Projeto nativo, ícone, abertura e tela sem conexão | pronto, falta testar no aparelho |
| Área segura, gesto de voltar, vibração e leitor de QR Code | pronto, falta testar no aparelho |
| Compilação e prints no simulador, pelo GitHub | pronto |
| Assinatura, TestFlight e App Store | depende da conta na Apple Developer; passo a passo em [app-store.md](app-store.md) |
| Notificações push | depende da conta na Apple Developer |
| Abrir links do site direto no app (Universal Links) | depende da conta na Apple Developer |

## Contexto

```mermaid
flowchart LR
    jogador([Jogador com iPhone])
    app["App ManaLeague<br/>Capacitor"]
    site["ManaLeague<br/>manaleague.com.br"]
    scryfall["Scryfall<br/>imagens das cartas"]
    s3["Amazon S3<br/>fotos de perfil"]
    safari["Safari"]

    jogador --> app
    app -->|"HTTPS e WebSocket"| site
    app -->|"imagens"| scryfall
    app -->|"URL assinada"| s3
    app -->|"links de outros sites"| safari
```

## Componentes

```mermaid
flowchart TB
    laravel["Laravel no servidor<br/>NativeApp::active() reconhece o app"]
    subgraph iphone["App no iPhone"]
        subgraph web["WebView"]
            paginas["Páginas do site<br/>com a classe is-app"]
            offline["offline.html<br/>arquivo dentro do app"]
            js["native-app.js<br/>window.ManaNative"]
        end
        subgraph nativo["Parte nativa: mobile/ios"]
            ponte["Ponte do Capacitor"]
            plugins["Haptics · BarcodeScanner<br/>StatusBar · SplashScreen"]
        end
    end

    laravel -->|"HTML"| paginas
    laravel -.->|"não respondeu"| offline
    paginas --> js
    js --> ponte
    offline -->|"esconde a abertura"| ponte
    ponte --> plugins
```

| Arquivo | Papel |
|---|---|
| `mobile/capacitor.config.json` | endereço do site, página inicial, página de erro e User-Agent |
| `mobile/ios/App/App/CapacitorView.swift` | liga o gesto de voltar |
| `mobile/www/offline.html` e `offline.js` | tela sem conexão |
| `app/Support/NativeApp.php` | diz se a página foi aberta no app |
| `public/js/native-app.js` | vibração, leitor de QR Code, barra de status e fim da abertura |
| `public/css/ui.css` (`.is-app`) | desvia da Dynamic Island e da barra de baixo |

## Abertura e falta de internet

```mermaid
sequenceDiagram
    actor J as Jogador
    participant A as App
    participant S as Site
    participant O as offline.html

    J->>A: abre o app
    A->>A: mostra a tela de abertura
    A->>S: GET /dashboard
    alt site respondeu
        S-->>A: painel, ou login se não entrou
        A->>A: native-app.js esconde a abertura
    else sem conexão
        A->>O: abre a página local
        loop a cada 10 s, ou quando a internet volta
            O->>S: testa a conexão
        end
        S-->>O: respondeu
        O->>S: volta para /dashboard
    end
```

O Capacitor abre a página local em qualquer falha de carregamento, até numa navegação interrompida. Por isso ela testa
a conexão ao abrir e volta sozinha. O intervalo de 10 segundos evita ficar pulando entre as duas telas.

## Leitura de QR Code

```mermaid
sequenceDiagram
    actor J as Jogador
    participant P as Página
    participant N as native-app.js
    participant C as Câmera (plugin)
    participant S as Site

    J->>P: toca em "Ler QR Code"
    P->>N: scan()
    N->>C: scanBarcode()
    C-->>N: texto do QR Code
    alt endereço do ManaLeague
        N->>S: abre o convite ou a mesa
        S-->>J: página pede a confirmação
    else qualquer outro conteúdo
        N-->>J: "Este QR Code não é do ManaLeague."
    end
```

Ler o código só abre a página. Entrar no evento ou na mesa continua exigindo o toque de confirmação.

## Limites de confiança

```mermaid
flowchart LR
    subgraph confiavel["Pode usar a ponte nativa"]
        site["manaleague.com.br<br/>página principal"]
        local["arquivos dentro do app"]
    end
    subgraph fora["Não pode"]
        iframe["iframes"]
        outros["outros sites"]
    end
    ponte["Ponte nativa"]

    site --> ponte
    local --> ponte
    iframe -. "recusado pelo Capacitor" .-> ponte
    outros -. "abrem no Safari" .-> safari["Safari"]
```

- O User-Agent pode ser forjado: `NativeApp` só muda a aparência, nunca libera acesso.
- Um XSS no site alcançaria os plugins instalados. Mantenha a lista curta e não instale plugin de arquivos ou de HTTP sem rever o
  [modelo de ameaças](threat-model.md).
- O app não guarda senha nem token próprio: a sessão é o cookie do site, dentro do WebView.

## Compilação e publicação

```mermaid
flowchart LR
    pr["PR que muda mobile/"] --> sim["ios.yml no macOS<br/>compila e abre no simulador"]
    sim --> merge["merge na main"]
    merge -.-> assina["assinar com a conta Apple"]
    assina -.-> tf["TestFlight<br/>teste no iPhone"]
    tf -.-> loja["revisão e App Store"]
```

Linha tracejada: ainda não existe. O app só compila no macOS, por isso usamos os Macs do GitHub.

### Prints no simulador

Cada PR que muda `mobile/` abre o app compilado em um iPhone 15 simulado e guarda os prints por 7 dias, no arquivo `prints-simulador` da execução.

```mermaid
flowchart LR
    subgraph mac["Mac do GitHub, sem usar produção"]
        app["App no simulador<br/>endereço trocado na cópia"]
        proxy["screens-proxy.mjs<br/>entra com o usuário de teste<br/>e escolhe a tela"]
        site["ManaLeague de teste<br/>SQLite com dados de demonstração"]
    end
    prints["prints-simulador"]

    app --> proxy --> site
    app --> prints
```

- A execução falha se a página não abrir no app ou se a ponte nativa não responder nela.
- Para o print sem internet, o script desliga o intermediário e espera o app cair sozinho na tela local.
- O login não é digitado no simulador, e câmera, vibração e gesto só dá para testar no iPhone.

## Decisões

### O app abre o site remoto

As telas são geradas pelo Laravel, então não há um front-end para empacotar no app.

| Opção | Por que sim ou não |
|---|---|
| **Abrir o site (`server.url`)**, escolhida | uma base de código só, e a correção chega no deploy |
| Front-end próprio com API | refazer todas as telas e criar uma API inteira |
| App nativo em Swift | o mesmo, e só para iPhone |

**Riscos aceitos:**

- A documentação do Capacitor diz que `server.url` não é para produção. Funciona, mas cada atualização do Capacitor pede um
  teste completo de abertura, login, falta de internet e QR Code.
- A Apple pode recusar um app que seja só um site (regra 4.2). Vibração, leitor de QR Code e push reduzem o risco, sem eliminar.
- Se o site responder com erro (por exemplo, 503 durante um deploy), o app mostra a página de erro do servidor, sem tentar de novo
  sozinho. A tela sem conexão só cobre falha de rede.
- Sem internet o app não mostra dados. O contador de vida já aberto continua funcionando.

### Sem zoom na página dentro do app

O iPhone dá zoom sozinho ao focar um campo com letra menor que 16px, e a tela fica cortada. No app a página usa `maximum-scale=1`, e o
login não abre o teclado sozinho. O preço é perder o zoom com os dedos dentro do app; no navegador ele continua.

### Só iPhone, com iOS 16 ou mais novo

O iOS 16 é o mínimo do Capacitor 9. O iPad roda o app em modo de compatibilidade.

### Ícone só com o "M"

A chama dourada do logo do site é marca da Wizards e não vai no app. A origem é `mobile/resources/icon.svg`.

### Identificador `br.com.manaleague.app`

Não pode ser trocado depois que o app for criado na App Store.

## Como mexer

Precisa do Node 24. Pelo Docker, sem instalar nada:

```bash
cd mobile
docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD":/w -w /w node:24-bookworm-slim sh -c "npm ci && npx cap sync ios"
```

`ios/App/App/public`, `symlinks/` e `node_modules/` são recriados por esse comando e ficam fora do Git.
