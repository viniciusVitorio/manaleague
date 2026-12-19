@extends('layouts.app')
@section('content')
@push('head')<script src="{{ \App\Support\VersionedAsset::url('js/emoji-input.js') }}" defer></script><script src="{{ \App\Support\VersionedAsset::url('js/crop-core.js') }}" defer></script><script src="{{ \App\Support\VersionedAsset::url('js/image-crop.js') }}" defer></script><script src="{{ \App\Support\VersionedAsset::url('js/art-picker.js') }}" defer></script>@endpush
@php($me = auth()->user())
<header class="hero compact"><div><a class="back-link" href="{{ route('profiles.index') }}">← Meu perfil</a><span class="eyebrow">Configurações</span><h1>Editar perfil</h1><p>Gerencie sua identidade, sua senha e suas preferências.</p></div></header>

{{-- Configurações no padrão "menu de seções + uma coluna": cada cartão tem título, explicação, campos e um rodapé com a ação. --}}
<div class="settings-layout">
<nav class="settings-nav" aria-label="Seções das configurações">
    <a href="#foto"><x-icon name="image" />Foto de perfil</a>
    <a href="#dados"><x-icon name="pencil" />Dados pessoais</a>
    <a href="#endereco"><x-icon name="link" />Nome de usuário</a>
    <a href="#preferencias"><x-icon name="settings" />Preferências</a>
    <a href="#notificacoes"><x-icon name="bell" />Notificações</a>
    <a href="#senha"><x-icon name="lock" />Senha</a>
    <a href="#conta"><x-icon name="trash" />Excluir conta</a>
</nav>

<div class="settings-main">
    <section class="card settings-card" id="foto">
        <div class="settings-card-body">
            <h2>Foto de perfil</h2>
            <p class="settings-card-desc">Aparece no seu perfil, nas partidas e nos eventos.</p>
            @error('photo')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
            <div class="avatar-upload">
                <x-avatar :of="$profile" class="profile-avatar large" id="photo-preview" />
                <form class="avatar-upload-actions" method="POST" action="{{ route('profiles.photo.update') }}" enctype="multipart/form-data">@csrf
                    <label for="photo">Escolher foto <small>JPG, PNG ou WebP até {{ intdiv((int) config('avatars.max_kilobytes'), 1024) }} MB. Você escolhe o recorte antes de enviar; guardamos em {{ config('avatars.size') }}×{{ config('avatars.size') }} e removemos os metadados (como localização).</small></label>
                    <div class="settings-inline">
                        <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" required data-crop="cover" data-crop-shape="circle" data-crop-size="512" data-crop-preview="#photo-preview" data-crop-title="Recortar foto de perfil">
                        <button class="ui-btn ui-btn-outline"><x-icon name="upload" />Enviar foto</button>
                    </div>
                    <small class="crop-note" data-crop-note role="status" aria-live="polite"></small>
                </form>
            </div>
        </div>
        <div class="settings-card-foot">
            <p class="muted small-note">Sem foto, usamos o emoji dos dados pessoais (ou a inicial do apelido).</p>
            @if($profile->avatar_path)
                <form method="POST" action="{{ route('profiles.photo.destroy') }}" data-confirm="Remover a foto de perfil?">@csrf @method('DELETE')<button class="ui-btn ui-btn-ghost ui-btn-sm"><x-icon name="trash" />Remover foto</button></form>
            @endif
        </div>
    </section>

    <section class="card settings-card" id="dados">
        <form method="POST" action="{{ route('profiles.update') }}">@csrf @method('PATCH')
            <div class="settings-card-body">
                <h2>Dados pessoais</h2>
                <p class="settings-card-desc">Como os outros jogadores veem você.</p>
                <div class="settings-fields settings-fields-emoji">
                    <label>Nome de exibição <small>Aparece no perfil, nos eventos e no ranking. Pode ter espaços e acentos.</small><input name="nickname" value="{{ old('nickname', $profile->nickname) }}" maxlength="80" required></label>
                    <label>Avatar <small>Só 1 emoji. Digitar outro troca o atual.</small><input class="emoji-input" name="avatar" value="{{ old('avatar', $profile->emoji()) }}" maxlength="20" placeholder="🧙" autocomplete="off" spellcheck="false" data-single-emoji></label>
                </div>
            </div>
            <div class="settings-card-foot">
                <p class="muted small-note">O nome de exibição não muda o link do seu perfil.</p>
                <button class="ui-btn ui-btn-primary">Salvar perfil</button>
            </div>
        </form>
    </section>

    <section class="card settings-card" id="endereco">
        @php($nextHandleChange = $profile->nextHandleChangeAt())
        <form method="POST" action="{{ route('profiles.handle.update') }}">@csrf @method('PATCH')
            <div class="settings-card-body">
                <h2>Nome de usuário</h2>
                <p class="settings-card-desc">É o link do seu perfil. 3 a 30 caracteres: letras minúsculas, números e hífen.</p>
                <label for="handle" class="sr-only">Usuário</label>
                <div class="handle-input">
                    <span aria-hidden="true">{{ request()->getHost() }}/p/</span>
                    <input id="handle" name="handle" value="{{ old('handle', $profile->handle) }}" minlength="3" maxlength="30" pattern="[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?" autocomplete="off" autocapitalize="none" spellcheck="false" required @disabled($nextHandleChange) aria-describedby="handle-help">
                </div>
            </div>
            <div class="settings-card-foot">
                <p class="muted small-note" id="handle-help">
                    @if($nextHandleChange)
                        Você trocou o nome de usuário recentemente. Poderá trocar de novo em {{ $nextHandleChange->format('d/m/Y') }}.
                    @else
                        Você pode trocar o usuário uma vez a cada {{ \App\Models\PlayerProfile::HANDLE_COOLDOWN_DAYS }} dias; o link antigo continua levando ao seu perfil por {{ \App\Models\PlayerProfile::HANDLE_HOLD_DAYS }} dias.
                    @endif
                </p>
                <button class="ui-btn ui-btn-outline" @disabled($nextHandleChange)>Salvar usuário</button>
            </div>
        </form>
    </section>

    <section class="card settings-card" id="preferencias">
        <form method="POST" action="{{ route('preferences.update') }}">@csrf @method('PATCH')
            <div class="settings-card-body">
                <h2>Preferências</h2>
                <p class="settings-card-desc">Aparência do site e do contador de vida.</p>
                <fieldset class="pref-group">
                    <legend>Tema</legend>
                    <div class="theme-options">
                        @foreach(['dark' => 'Escuro', 'light' => 'Claro'] as $value => $label)
                            <label class="theme-option theme-option-{{ $value }}">
                                <input type="radio" name="theme" value="{{ $value }}" @checked(\App\Support\Theme::current() === $value)>
                                <span class="theme-swatch" aria-hidden="true"><span></span><span></span></span>
                                <span>{{ $label }}{{ $value === 'dark' ? ' (padrão)' : '' }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset class="pref-group">
                    <legend>Cor no contador de vida</legend>
                    <p class="muted small-note">O fundo do seu lado da mesa no contador. Se o adversário escolher a mesma cor, um dos dois fica com uma cor automática.</p>
                    <div class="life-color-options">
                        <label class="life-color-option" title="Automática"><input type="radio" name="life_color" value="" @checked(! \App\Support\LifeColor::of($me))><span class="life-color-dot is-auto" aria-hidden="true">A</span><span class="sr-only">Automática</span></label>
                        @foreach(\App\Support\LifeColor::ALL as $hex => $colorName)
                            <label class="life-color-option" title="{{ $colorName }}"><input type="radio" name="life_color" value="{{ $hex }}" @checked(\App\Support\LifeColor::of($me) === $hex)><span class="life-color-dot" style="--c: {{ $hex }}" aria-hidden="true"></span><span class="sr-only">{{ $colorName }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset class="pref-group" data-art-picker data-search-url="{{ route('cards.search') }}">
                    <legend>Arte de comandante no contador</legend>
                    <p class="muted small-note">Nas mesas de Commander e Brawl, a arte desta carta aparece no fundo do seu lado (no lugar da cor). Na mesa dá para trocar só para aquela partida.</p>
                    @php($art = is_array($me->life_art) ? $me->life_art : null)
                    <input type="hidden" name="life_art_id" value="" data-art-id>
                    <div class="art-pick-current" data-art-current>
                        <span class="art-pick-thumb" data-art-thumb @if($art) style="background-image:url('{{ $art['url'] }}')" @endif aria-hidden="true"></span>
                        <span class="art-pick-name" data-art-name>{{ $art['name'] ?? 'Nenhuma (fica a cor)' }}</span>
                        <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" data-art-clear @if(! $art) hidden @endif>Tirar</button>
                    </div>
                    <input type="search" class="art-pick-search" placeholder="Buscar comandante (ex.: Atraxa)" aria-label="Buscar carta para a arte" autocomplete="off" data-art-search>
                    <ul class="art-pick-results" data-art-results hidden></ul>
                </fieldset>
                <fieldset class="pref-group">
                    <legend>Decks</legend>
                    <input type="hidden" name="show_deck_ownership" value="0">
                    <label class="check-label"><input type="checkbox" name="show_deck_ownership" value="1" @checked($me->show_deck_ownership !== false)> Mostrar nos meus decks quantas cópias tenho na coleção</label>
                    <p class="muted small-note">O contador “2/4” ao lado de cada carta. Só aparece se você tiver cartas cadastradas na coleção.</p>
                </fieldset>
            </div>
            <div class="settings-card-foot">
                <p class="muted small-note">O tema também troca pelo botão de sol e lua no topo.</p>
                <button class="ui-btn ui-btn-outline">Salvar preferências</button>
            </div>
        </form>
    </section>

    {{-- Cada categoria tem uma chave por canal. Ligado = recebe; desligar habilita o hidden que envia a categoria como silenciada (nav.js). --}}
    <section class="card settings-card" id="notificacoes">
        <form method="POST" action="{{ route('notifications.preferences') }}">@csrf @method('PATCH')
            @php($notify = $notificationPreference)
            <div class="settings-card-body">
                <h2>Notificações</h2>
                <p class="settings-card-desc">Escolha o que chega no app e o que chega por e-mail.</p>
                <div class="notify-prefs" role="group" aria-label="Notificações por categoria e canal">
                    <div class="notify-prefs-head" aria-hidden="true"><span></span><span>App</span><span>E-mail</span></div>
                    <div class="notify-prefs-row is-master">
                        <span class="ui-option-text"><span class="ui-option-title">Todas as notificações</span><span class="ui-option-desc">Desligar pausa o canal inteiro.</span></span>
                        <span class="notify-prefs-cell"><input type="hidden" name="enabled" value="0"><input type="checkbox" class="ui-switch" role="switch" name="enabled" value="1" aria-label="Todas as notificações no app" data-channel-master="app" @checked($notify->enabled)></span>
                        <span class="notify-prefs-cell"><input type="hidden" name="email_enabled" value="0"><input type="checkbox" class="ui-switch" role="switch" name="email_enabled" value="1" aria-label="Todas as notificações por e-mail" data-channel-master="email" @checked($notify->email_enabled ?? true)></span>
                    </div>
                    @php($appChannel = (bool) $notify->enabled)
                    @php($emailChannel = (bool) ($notify->email_enabled ?? true))
                    @foreach(\App\Models\NotificationPreference::CATEGORIES as $type => [$label, $desc])
                        @php($appOn = ! in_array($type, $notify->muted_types ?? []))
                        @php($emailOn = ! in_array($type, $notify->email_muted_types ?? []))
                        <div class="notify-prefs-row">
                            <span class="ui-option-text"><span class="ui-option-title">{{ $label }}</span><span class="ui-option-desc">{{ $desc }}</span></span>
                            <span class="notify-prefs-cell">
                                <input type="checkbox" class="ui-switch" role="switch" aria-label="{{ $label }} no app" data-mute="{{ $type }}" data-channel="app" data-saved="{{ $appOn ? 1 : 0 }}" @checked($appChannel && $appOn) @disabled(! $appChannel)>
                                <input type="hidden" name="muted_types[]" value="{{ $type }}" @disabled(! in_array($type, $notify->muted_types ?? [])) data-mute-field="{{ $type }}">
                            </span>
                            <span class="notify-prefs-cell">
                                @if(in_array($type, \App\Models\NotificationPreference::EMAIL_CATEGORIES, true))
                                    <input type="checkbox" class="ui-switch" role="switch" aria-label="{{ $label }} por e-mail" data-mute="email.{{ $type }}" data-channel="email" data-saved="{{ $emailOn ? 1 : 0 }}" @checked($emailChannel && $emailOn) @disabled(! $emailChannel)>
                                    <input type="hidden" name="email_muted_types[]" value="{{ $type }}" @disabled(! in_array($type, $notify->email_muted_types ?? [])) data-mute-field="email.{{ $type }}">
                                @else
                                    <span class="notify-prefs-none">Só no app</span>
                                @endif
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="settings-card-foot">
                <p class="muted small-note">Confirmação de conta e troca de senha são sempre enviadas por e-mail.</p>
                <button class="ui-btn ui-btn-outline">Salvar notificações</button>
            </div>
        </form>
    </section>

    <section class="card settings-card" id="senha">
        <form method="POST" action="{{ route('password.change') }}">@csrf @method('PUT')
            <div class="settings-card-body">
                <h2>Alterar senha</h2>
                <p class="settings-card-desc">Mínimo de 8 caracteres, com letras e números.</p>
                @if($errors->password->any())<div class="alert alert-danger"><ul>@foreach($errors->password->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
                <label>Senha atual<input type="password" name="current_password" required autocomplete="current-password"></label>
                <div class="settings-fields">
                    <label>Nova senha<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
                    <label>Confirmar nova senha<input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
                </div>
            </div>
            <div class="settings-card-foot">
                <p class="muted small-note">Você receberá um e-mail de confirmação e as outras sessões serão encerradas.</p>
                <button class="ui-btn ui-btn-outline">Alterar senha</button>
            </div>
        </form>
    </section>

    <section class="card settings-card" id="conta">
        <div class="settings-card-body">
            <h2>Excluir conta</h2>
            <p class="settings-card-desc">Apaga seus dados pessoais, decks e coleção para sempre.</p>
        </div>
        <div class="settings-card-foot">
            <p class="muted small-note">Antes de confirmar, você vê o que é apagado e o que continua.</p>
            <a class="ui-btn ui-btn-outline settings-danger" href="{{ route('account.delete') }}"><x-icon name="trash" />Excluir conta</a>
        </div>
    </section>
</div>
</div>
@endsection
