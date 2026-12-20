<!doctype html>
@php($theme = \App\Support\Theme::current())
@php($inApp = \App\Support\NativeApp::active())
<html lang="pt-BR" data-theme="{{ $theme }}" @class(['is-app' => $inApp])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1{{ $inApp ? ', viewport-fit=cover, maximum-scale=1' : '' }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'ManaLeague' }}</title>
    {{-- Prévia de link (WhatsApp, Telegram, redes): páginas podem definir $og = ['title' => ..., 'description' => ...]. --}}
    @php($og = ($og ?? []) + ['title' => $title ?? 'ManaLeague', 'description' => 'Decks, coleção, desafios valendo ELO, campeonatos e torneios de Magic. Seu Magic inteiro num lugar só.'])
    <meta name="description" content="{{ $og['description'] }}">
    <meta property="og:site_name" content="ManaLeague">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:title" content="{{ $og['title'] }}">
    <meta property="og:description" content="{{ $og['description'] }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ ($og['image'] ?? null) ?: asset('android-chrome-512x512.png') }}">
    <meta name="twitter:card" content="{{ ! empty($og['image']) ? 'summary_large_image' : 'summary' }}">
    <link rel="stylesheet" href="{{ \App\Support\VersionedAsset::url('css/app.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\VersionedAsset::url('css/ui.css') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <meta name="theme-color" content="{{ $theme === 'light' ? '#fafafa' : '#09090b' }}">
    @if($inApp)<script src="{{ \App\Support\VersionedAsset::url('js/native-app.js') }}" defer></script>@endif

    <script src="{{ \App\Support\VersionedAsset::url('js/nav.js') }}" defer></script>
    <script src="{{ \App\Support\VersionedAsset::url('js/password-toggle.js') }}" defer></script>
    <script src="{{ \App\Support\VersionedAsset::url('js/release-notice.js') }}" defer></script>
    <script src="{{ \App\Support\VersionedAsset::url('js/vendor/idiomorph.min.js') }}" defer></script>
    <script src="{{ \App\Support\VersionedAsset::url('js/async-forms.js') }}" defer></script>
    @unless($__env->hasSection('verification-pending'))
    @include('partials.realtime')
    @endunless
    @stack('head')
</head>
<body>
<div id="release-notice" class="alert alert-success" role="status" hidden data-async-keep data-release="{{ \App\Support\VersionedAsset::coreRelease() }}" data-check-url="{{ route('home') }}">
    Nova versão do ManaLeague disponível. Salve suas alterações antes de atualizar.
    <button type="button" class="btn btn-small btn-secondary" data-release-reload>Atualizar página</button>
    <button type="button" class="btn btn-small btn-ghost" data-release-dismiss>Depois</button>
</div>
@if(auth()->check() && ! $__env->hasSection('verification-pending'))
@include('partials.site-header')
@else
<nav class="topbar">
    <div class="container nav-inner">
        <a class="brand" href="{{ route('home') }}"><span class="brand-mark">M</span><span>ManaLeague</span></a>
        @guest
        <div class="nav-actions"><a class="btn btn-ghost btn-small" href="{{ route('login') }}">Entrar</a><a class="btn btn-primary btn-small nav-create" href="{{ route('register') }}">Criar conta</a></div>
        @endguest
    </div>
</nav>
@endif
<main class="container page">
    @if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
    @if($errors->any())
        <div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @yield('content')
</main>
@hasSection('live-scope')
@php($liveScope = trim($__env->yieldContent('live-scope')))
@php($liveVersion = app(\App\Services\LiveVersionService::class)->versionOrNull(auth()->user(), $liveScope))
@if($liveVersion)
{{-- Tela ao vivo: live-refresh.js compara esta versão com a atual e atualiza a página quando muda. --}}
<div id="live-refresh" hidden data-url="{{ route('live.version', ['scope' => $liveScope]) }}" data-version="{{ $liveVersion }}" data-channels="{{ implode(' ', app(\App\Services\LiveVersionService::class)->channels(auth()->user(), $liveScope)) }}"></div>
<script src="{{ \App\Support\VersionedAsset::url('js/live-refresh.js') }}" defer></script>
@endif
@endif
@auth
@if(config('reverb.client.enabled') && ! $__env->hasSection('verification-pending'))
{{-- Canal pessoal: notificação nova aparece no sino e num aviso, em qualquer página. --}}
<div id="live-user" hidden data-channel="{{ \App\Services\Realtime\LiveChannels::user(auth()->id()) }}"></div>
<script src="{{ \App\Support\VersionedAsset::url('js/live-notify.js') }}" defer></script>
@endif
@endauth
<footer class="footer">ManaLeague &middot; Decks, coleção, partidas, campeonatos e torneios de Magic. &middot; <a href="{{ route('privacy') }}">Privacidade</a></footer>
</body>
</html>
