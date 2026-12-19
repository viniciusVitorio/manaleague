@extends('layouts.app')
@php($title = 'Política de privacidade · ManaLeague')
@php($email = 'contato@manaleague.com.br')
@section('content')
<header class="page-head">
    <div><h1>Política de privacidade</h1><p>Quais dados o ManaLeague guarda, para quê, e como você controla isso. Atualizada em 19/12/2026.</p></div>
</header>

{{-- Cada afirmação daqui descreve o que o código faz. Mudou coleta, terceiro, cookie ou exclusão? Atualize o texto e a data. --}}
<article class="card privacy-text">
    <section>
        <h2>Quem cuida dos seus dados</h2>
        <p>O <strong>ManaLeague</strong> é um projeto de fã, gratuito. O responsável pelo tratamento dos dados (controlador) é Vinicius Vitório Rodrigues, pessoa física. Fale com a gente: <a href="mailto:{{ $email }}">{{ $email }}</a>.</p>
    </section>
    <section>
        <h2>O que guardamos e para quê</h2>
        <ul>
            <li><strong>Conta:</strong> nome, e-mail e senha (guardada só em formato embaralhado, que não permite lê-la). Servem para você entrar e recuperar o acesso.</li>
            <li><strong>Perfil:</strong> apelido, nome de usuário, emoji, preferências e, se você enviar, sua foto. Removemos da foto os metadados, como a localização.</li>
            <li><strong>O que você cria e joga:</strong> decks, coleção, amizades, clubes, avisos, desafios, eventos, placares, conquistas e pontuação do Ranked. São o próprio funcionamento do ManaLeague.</li>
            <li><strong>Denúncias e bloqueios:</strong> quem você bloqueou e as denúncias que enviou. Só a moderação vê as denúncias, e a pessoa denunciada ou bloqueada não é avisada. Servem para manter a comunidade segura.</li>
            <li><strong>Registros de acesso e segurança:</strong> endereço IP, navegador, tentativas de login e o IP de quem envia placar ranqueado, que apagamos depois de {{ config('ranked.ip_retention_days') }} dias. Servem para proteger as contas e investigar fraude.</li>
        </ul>
        <p>Não pedimos documento, telefone, localização nem dados de pagamento. Não vendemos seus dados e não usamos anúncios nem ferramentas de rastreamento.</p>
    </section>
    <section>
        <h2>O que outras pessoas veem</h2>
        <ul>
            <li><strong>Jogadores com conta</strong> podem abrir seu perfil. Em Amigos, escolha "Só com código" para limitar isso a quem já tem vínculo com você, como amigos e organizadores dos seus eventos.</li>
            <li><strong>Amigos</strong> veem também sua lista de amigos, as cartas que você marcou para troca e os decks que você deixou visíveis.</li>
            <li><strong>Qualquer pessoa com o link</strong> da página pública de um evento vê os participantes e os resultados, mesmo sem conta. O mesmo vale para um deck que você compartilhar por link, que pode ser desligado quando quiser.</li>
        </ul>
    </section>
    <section>
        <h2>Serviços que usamos</h2>
        <ul>
            <li><strong>Amazon Web Services (AWS):</strong> servidor, fotos de perfil e envio de e-mails.</li>
            <li><strong>Scryfall:</strong> dados e imagens das cartas. Seu navegador baixa as imagens direto de lá, então o Scryfall recebe seu IP, mas não sabe qual é a sua conta.</li>
        </ul>
        <p>Parte desses serviços funciona fora do Brasil, inclusive nos Estados Unidos. Também podemos entregar dados quando a lei ou uma ordem judicial exigir.</p>
    </section>
    <section>
        <h2>Cookies e dados no aparelho</h2>
        <p>Usamos cookies só para manter você conectado, proteger os formulários e lembrar o tema claro ou escuro. O contador de vida guarda a partida no próprio aparelho para continuar funcionando sem internet.</p>
    </section>
    <section>
        <h2>E-mails</h2>
        <p>Confirmação de conta, senha e exclusão são sempre enviados, por segurança. Os avisos de eventos são opcionais: desligue em Editar perfil, na seção Notificações.</p>
    </section>
    <section id="excluir">
        <h2>Por quanto tempo, e como excluir</h2>
        <p>Guardamos seus dados enquanto a conta existir. Para excluir, abra <a href="{{ route('account.delete') }}">Editar perfil, Excluir conta</a> e confirme com a senha. É imediato e não tem volta.</p>
        <ul>
            <li><strong>Apagamos</strong> e-mail, senha, foto, decks, coleção, amizades, conquistas, notificações, avisos em clubes, bloqueios e as denúncias sobre você. As denúncias que você fez ficam sem o seu nome.</li>
            <li><strong>Continuam sem o seu nome</strong> as partidas, os eventos, a pontuação do Ranked e as cópias das listas usadas em eventos, porque fazem parte do histórico dos outros jogadores. No lugar do nome aparece "Jogador removido".</li>
            <li><strong>Podem restar por mais tempo</strong> registros de segurança, cópias de segurança feitas antes da exclusão e textos antigos com um apelido que você já tinha trocado. Se encontrar algum, escreva para nós.</li>
        </ul>
    </section>
    <section>
        <h2>Seus direitos</h2>
        <p>Pela Lei Geral de Proteção de Dados (LGPD), você pode pedir confirmação de uso, acesso, cópia, correção ou exclusão dos seus dados, e retirar um consentimento. Boa parte você mesmo faz em Editar perfil; para o resto, escreva para <a href="mailto:{{ $email }}">{{ $email }}</a>. Você também pode reclamar à Autoridade Nacional de Proteção de Dados (ANPD).</p>
    </section>
    <section>
        <h2>Mudanças nesta política</h2>
        <p>Quando algo mudar, atualizamos esta página e a data no topo.</p>
    </section>
</article>
@endsection
