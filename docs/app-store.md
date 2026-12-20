# Publicação na App Store

Tudo o que é preciso para publicar o app: identidade, textos, privacidade, riscos da revisão e o passo a passo da conta.
A arquitetura do app está em [ios-app.md](ios-app.md).

Situação em 19/12/2026: inscrição Individual paga, aguardando o e-mail de ativação da Apple.

## Identidade do app

| Item | Valor | Onde | Situação |
|---|---|---|---|
| Bundle ID | `br.com.manaleague.app` | `capacitor.config.json` e `project.pbxproj` | **aguarda confirmação do dono** |
| Nome no iPhone | ManaLeague | `Info.plist` | definido |
| Nome na loja | ManaLeague | App Store Connect | só se sabe se está livre ao criar o app |
| Versão | 1.0 | `MARKETING_VERSION` | definido |
| Número do build | 1 | `CURRENT_PROJECT_VERSION` | o envio vai usar o número da execução no GitHub, porque não pode repetir |
| Ícone | "M" claro em fundo escuro, 1024×1024, sem transparência | `Assets.xcassets/AppIcon` | definido |
| Abertura | mesmo "M", centralizado | `Assets.xcassets/Splash` | definido |
| Aparelhos | iPhone, iOS 16 ou mais novo | `project.pbxproj` | definido |

O bundle ID ainda pode mudar: nada foi registrado na Apple. Ele fica definitivo ao registrar o App ID e enviar o primeiro build
(passos 2 e 4 abaixo).

## Textos da loja (rascunho)

Magic é marca da Wizards. Por isso ela aparece só na descrição, com o aviso de conteúdo de fã, e nunca no nome, no subtítulo ou
nas palavras-chave.

**Nome** (até 30 caracteres)

```text
ManaLeague
```

**Subtítulo** (até 30)

```text
Torneios e duelos entre amigos
```

**Texto promocional** (até 170; muda sem nova versão)

```text
Monte o torneio da sua mesa, desafie os amigos e acompanhe cada partida pelo celular, do primeiro turno ao pódio.
```

**Palavras-chave** (até 100, separadas por vírgula, sem espaço)

```text
tcg,card game,campeonato,liga,suíço,chaveamento,commander,pauper,deck,contador de vida,elo,ranking
```

**Descrição** (até 4000)

```text
O ManaLeague organiza as partidas de Magic: The Gathering do seu grupo: torneios, desafios, decks e histórico em um só lugar.

TORNEIOS E LIGAS
• Liga, suíço, eliminação simples ou dupla e mesas de Commander
• Inscrição por link ou QR Code e check-in no dia
• Rodadas, cronômetro e classificação em tempo real
• Cada jogador envia o placar pelo próprio celular

DESAFIOS E RANKED
• Desafie um amigo para um duelo casual ou ranqueado
• Suba de posição a cada temporada
• Veja suas rivalidades e o resumo de cada partida

CONTADOR DE VIDA
• Compartilhado entre os celulares da mesa
• Vibra a cada toque
• Continua contando se a internet cair no meio da partida

DECKS E COLEÇÃO
• Monte decks com busca de cartas, importe e exporte listas
• Simule a mão inicial e compare versões
• Importe sua coleção e veja o que falta para cada deck

PERFIL E COMUNIDADE
• Conquistas, troféus e retrospectiva do ano
• Amigos e clubes
• Bloqueie e denuncie quem não joga limpo

O ManaLeague é gratuito e não tem anúncios.

ManaLeague é conteúdo de fã não oficial, permitido pela Política de Conteúdo de Fãs da Wizards of the Coast. Não é aprovado nem endossado pela Wizards. Partes do material usado são propriedade da Wizards of the Coast. © Wizards of the Coast LLC. Dados e imagens de cartas via Scryfall.
```

**Endereços**

| Campo | Valor | Situação |
|---|---|---|
| Política de privacidade | `https://manaleague.com.br/privacidade` | no ar |
| Suporte | `https://manaleague.com.br/suporte` | **a página não existe**; precisa ter um jeito de falar com você |
| Site (opcional) | `https://manaleague.com.br` | no ar |

**Outros campos:** categoria Esportes ou Jogos (Cartas), preço grátis, disponível só no Brasil no começo.

**Nota para quem revisa** (em inglês, junto com uma conta de teste criada em produção)

```text
ManaLeague helps groups of friends run trading card game events. Please sign in with the demo account below.
- QR scanner: tap the scan icon in the header and point it at an event QR code (attached).
- Life counter: open Desafios, then the accepted challenge, then the life counter. Each tap gives haptic feedback.
- Account deletion: Editar perfil > Excluir conta.
- Report and block: open any player profile and use the menu.
The app is free, with no purchases, ads or tracking.
```

## Privacidade na App Store

Conferido no código em 19/12/2026. A Apple considera "coletado" o que sai do aparelho e fica guardado.

**Você coleta dados? Sim. Usa para rastreamento? Não**, em nenhum item.

| Tipo na Apple | O que é no ManaLeague | Ligado à pessoa | Finalidade |
|---|---|---|---|
| Name (nome) | nome do cadastro | sim | App Functionality |
| Email Address | e-mail do cadastro | sim | App Functionality e Developer's Advertising or Marketing |
| Photos or Videos | foto de perfil e imagem de prêmio | sim | App Functionality |
| Gameplay Content | partidas, placares, contador de vida, Ranked, conquistas | sim | App Functionality |
| Other User Content | decks, coleção, clubes e avisos, apelido, denúncias e bloqueios | sim | App Functionality |
| User ID | nome de usuário e número da conta | sim | App Functionality |
| Other Data Types | endereço IP e navegador, em sessões e registros de segurança | sim | App Functionality (inclui segurança e prevenção de fraude) |

- **E-mail como marketing:** o cadastro pergunta se a pessoa aceita "avisos, novidades e estatísticas". Hoje só sai o e-mail de pódio,
  mas o texto permite novidades, então é mais seguro declarar.
- **IP:** a Apple não tem uma categoria própria para ele. Não o usamos para descobrir a localização.

**Marque como não coletado:** localização, contatos da agenda, telefone, endereço, saúde, pagamentos, compras, histórico de navegação, áudio,
identificador do aparelho, dados de uso para análise e relatórios de falha.

A câmera lê o QR Code no próprio aparelho e a imagem não é enviada. Os amigos são contas do ManaLeague, não a agenda do telefone.

Quando as notificações push entrarem, o identificador do aparelho no APNs passa a ser guardado: inclua **Device ID** aqui e atualize
`/privacidade` na mesma entrega.

## Risco de recusa

### Regra 4.2, "é só um site"

**Avaliação: risco alto se enviar hoje, médio com os três primeiros itens da lista abaixo.** É uma estimativa: a decisão é de
quem revisa. O app abre um site remoto, e é isso que a regra mira. A favor dele, é uma ferramenta usada durante a partida, com conta,
interação e tempo real.

| Nativo hoje | Peso |
|---|---|
| Leitor de QR Code pela câmera | bom: resolve a entrada no evento |
| Vibração no contador de vida | pequeno |
| Tela sem conexão que volta sozinha | pequeno: a Apple espera isso de qualquer app |
| Gesto de voltar, área segura, barra de status, abertura | pequeno: evita cara de site, não conta como recurso |

| O que falta, em ordem | Por quê |
|---|---|
| 1. Notificações push (rodada começou, desafio recebido, placar a confirmar) | é o melhor argumento e o mais útil para o jogador |
| 2. Contador de vida avulso dentro do app, sem internet e sem conta | dá uma função que existe sem o site |
| 3. Links do ManaLeague abrindo no app (Universal Links) | o convite recebido no WhatsApp abre direto no evento |
| 4. Cronômetro da rodada na tela bloqueada (Live Activity) | forte, mas pede código em Swift; deixe para depois |

Recomendação: usar o TestFlight assim que a conta ativar e enviar para revisão só com os itens 1 a 3.

### Outros motivos possíveis

| Regra | Situação | O que fazer |
|---|---|---|
| 1.2, conteúdo de usuários | denúncia, bloqueio e contato existem. **Faltam termos de uso** que proíbam conteúdo ofensivo e um filtro para esse conteúdo | criar `/termos`, com aceite no cadastro, e um filtro básico de palavras |
| 2.1, app completo | quem revisa precisa entrar | criar uma conta de teste em produção, com evento e desafio prontos |
| 5.1.1, excluir conta | existe dentro do app | nada |
| 5.2, marca de terceiros | o ícone não usa a chama do Planeswalker, mas o logo do site ainda usa. As artes das cartas são da Wizards | trocar o logo e evitar arte de carta nos prints da loja |
| 1.5, suporte | não há página de suporte | criar `/suporte` |

## Passo a passo quando a conta ativar

Tudo funciona do Linux: os sites da Apple abrem no navegador, e compilar, assinar e enviar ficam com o GitHub Actions.

```mermaid
sequenceDiagram
    actor D as Dono (Linux)
    participant A as Apple Developer
    participant C as App Store Connect
    participant G as GitHub Secrets
    participant M as GitHub Actions (Mac)

    D->>A: registra o App ID com push e links
    D->>D: gera a chave privada e o pedido (CSR)
    D->>A: envia o CSR
    A-->>D: certificado e perfil
    D->>A: cria a chave de push (APNs)
    D->>C: cria o app e a chave da API
    D->>G: guarda chaves e certificado
    D->>M: dispara o envio
    M->>G: lê os segredos
    M->>M: compila e assina
    M->>C: envia o build
    C-->>D: TestFlight no iPhone
```

Nunca coloque esses arquivos no repositório nem no chat. Guarde uma cópia em um gerenciador de senhas: as chaves `.p8` só podem ser
baixadas uma vez.

### 1. Conferir a conta

1. Em [developer.apple.com/account](https://developer.apple.com/account), confira se aparece "Apple Developer Program" e aceite os contratos
   pendentes.
2. Anote o **Team ID** (10 caracteres), em Membership details.

### 2. Registrar o bundle ID

1. Em Certificates, Identifiers & Profiles > **Identifiers** > **+** > App IDs > App.
2. Description `ManaLeague`; Bundle ID **Explicit**, `br.com.manaleague.app`.
3. Marque **Push Notifications** e **Associated Domains**. Faça isso agora: mudar depois obriga a refazer o perfil do passo 3.

### 3. Certificado e perfil

Numa pasta fora do projeto:

```bash
mkdir -p ~/manaleague-apple && chmod 700 ~/manaleague-apple && cd ~/manaleague-apple
openssl req -new -newkey rsa:2048 -nodes -keyout distribuicao.key -out distribuicao.csr -subj "/CN=ManaLeague Distribution/C=BR"
```

1. Em **Certificates** > **+** > **Apple Distribution**, envie o `distribuicao.csr` e baixe o `distribution.cer` para a mesma pasta.
2. Junte o certificado com a chave. O comando pede uma senha nova:

   ```bash
   openssl x509 -inform DER -in distribution.cer -out distribuicao.pem
   openssl pkcs12 -export -legacy -inkey distribuicao.key -in distribuicao.pem -out distribuicao.p12
   ```

3. Em **Profiles** > **+** > **App Store Connect**, escolha o App ID e o certificado. Dê o nome `ManaLeague App Store` e baixe como
   `manaleague.mobileprovision`.

O certificado e o perfil valem um ano.

### 4. Criar o app e a chave da API

1. Em [appstoreconnect.apple.com](https://appstoreconnect.apple.com) > Apps > **+**: iOS, nome `ManaLeague`, idioma Português (Brasil), o
   bundle ID do passo 2 e SKU `manaleague-ios`.
2. Em Users and Access > Integrations > App Store Connect API > **Team Keys**, peça o acesso se ele for solicitado e gere uma chave
   `GitHub Actions` com a função **App Manager**.
3. Anote o **Key ID** e o **Issuer ID** e baixe o arquivo `.p8`.

### 5. Chave de push (APNs)

1. No site de desenvolvedor, em **Keys** > **+**: nome `ManaLeague Push`, marque **Apple Push Notifications service (APNs)**.
2. Se pedir, configure para os ambientes Sandbox e Production.
3. Anote o **Key ID** e baixe o `.p8`.

Quem usa essa chave é o servidor, para enviar as notificações. Ela não entra no app.

### 6. Guardar no GitHub Secrets

Rode na pasta `~/manaleague-apple`. Os comandos sem arquivo pedem o valor sem mostrá-lo na tela:

```bash
R=viniciusVitorio/manaleague
base64 -w0 distribuicao.p12 | gh secret set IOS_DIST_P12_BASE64 -R $R
gh secret set IOS_DIST_P12_PASSWORD -R $R
base64 -w0 manaleague.mobileprovision | gh secret set IOS_PROFILE_BASE64 -R $R
gh secret set APPLE_TEAM_ID -R $R
gh secret set ASC_KEY_ID -R $R
gh secret set ASC_ISSUER_ID -R $R
gh secret set ASC_KEY_P8 -R $R < AuthKey_DA_API.p8
gh secret set APNS_KEY_ID -R $R
gh secret set APNS_KEY_P8 -R $R < AuthKey_DO_PUSH.p8
gh secret list -R $R
```

São segredos do repositório, e não do ambiente `production`, para continuarem funcionando se o repositório virar privado no plano gratuito.

### 7. Enviar para o TestFlight

O workflow de envio ainda não existe: ele só pode ser testado com os segredos acima. Será disparado só à mão. Depois do primeiro envio:

1. Em App Store Connect > TestFlight, espere o build terminar de processar.
2. Crie um grupo de teste **interno** e adicione o seu e-mail. Teste interno não passa pela revisão da Apple.
3. Instale o app **TestFlight** no iPhone e aceite o convite.

**Testar no iPhone 15:** abertura, login e continuar conectado, QR Code (evento, outro conteúdo, câmera negada), vibração, gesto de
voltar, modo avião, foto de perfil pela câmera, compartilhar a retrospectiva, girar a tela no contador e links externos.

### 8. Antes da revisão

Textos, prints, privacidade, classificação etária (responda que há conteúdo criado por usuários), conta de teste e os itens de
"Risco de recusa". Se a Apple perguntar sobre **trader status**, regra da União Europeia, responda conforme a sua situação; com o app
disponível só no Brasil, isso não deve afetar a venda.
