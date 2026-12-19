@extends('layouts.app')
@section('content')
<a class="back-link" href="{{ $back }}">← {{ $post ? 'Clube' : 'Perfil' }}</a>
<header class="page-head">
    <div><h1>Denunciar {{ $post ? 'aviso' : $profile->nickname }}</h1><p>Só a moderação vê a denúncia. {{ $profile->nickname }} não fica sabendo.</p></div>
</header>

<div class="settings-main">
<section class="card settings-card">
    <form method="POST" action="{{ $action }}">@csrf
        <div class="settings-card-body">
            @if($post)
                <blockquote class="report-quote">{{ $post->body }}</blockquote>
            @elseif($profile->avatar_path)
                <fieldset class="report-choices"><legend>O que você quer denunciar?</legend>
                    <label class="radio-label"><input type="radio" name="type" value="profile" @checked(old('type', 'profile') === 'profile')> <span>O perfil (apelido, emoji ou comportamento)</span></label>
                    <label class="radio-label"><input type="radio" name="type" value="photo" @checked(old('type') === 'photo')> <span>A foto</span></label>
                </fieldset>
            @else
                <input type="hidden" name="type" value="profile">
            @endif
            <fieldset class="report-choices"><legend>Qual é o motivo?</legend>
                @foreach(\App\Models\ContentReport::REASONS as $value => $label)
                    <label class="radio-label"><input type="radio" name="reason" value="{{ $value }}" required @checked(old('reason') === $value)> <span>{{ $label }}</span></label>
                @endforeach
            </fieldset>
            <label>Conte o que aconteceu (opcional)<textarea name="details" rows="3" maxlength="500">{{ old('details') }}</textarea></label>
        </div>
        <div class="settings-card-foot report-foot">
            <a class="ui-btn ui-btn-ghost" href="{{ $back }}">Cancelar</a>
            <button class="ui-btn ui-btn-primary"><x-icon name="flag" />Enviar denúncia</button>
        </div>
    </form>
</section>
</div>
@endsection
