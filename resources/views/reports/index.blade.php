@extends('layouts.app')
@section('content')
<header class="page-head">
    <div><span class="eyebrow">Moderação</span><h1>Denúncias</h1><p>Só admins veem esta página.</p></div>
</header>

<div class="settings-main">
<x-ui.card title="Para analisar" icon="flag" :meta="$open->count() === 1 ? '1 denúncia' : $open->count().' denúncias'">
    @forelse($open as $report)
        <article class="report-item">
            @include('reports.partials.summary', ['report' => $report])
            <div class="report-actions">
                <form method="POST" action="{{ route('reports.review', $report) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="dismissed"><button class="ui-btn ui-btn-ghost ui-btn-sm">Arquivar</button></form>
                @if($report->contentIsLive())
                    <form method="POST" action="{{ route('reports.review', $report) }}" data-confirm="{{ $report->type === 'photo' ? 'Remover esta foto?' : 'Apagar este aviso do clube?' }}">@csrf @method('PATCH')<input type="hidden" name="status" value="actioned"><input type="hidden" name="remove" value="1"><button class="ui-btn ui-btn-outline ui-btn-sm settings-danger"><x-icon name="trash" />{{ $report->type === 'photo' ? 'Remover foto' : 'Apagar aviso' }}</button></form>
                @else
                    <form method="POST" action="{{ route('reports.review', $report) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="actioned"><button class="ui-btn ui-btn-outline ui-btn-sm">Marcar como resolvida</button></form>
                @endif
            </div>
        </article>
    @empty
        <x-ui.empty icon="circle-check" title="Nada para analisar." text="Denúncias de perfil, foto e aviso de clube aparecem aqui." />
    @endforelse
</x-ui.card>

@if($reviewed->isNotEmpty())
<x-ui.card title="Já analisadas" icon="clock" meta="últimas 20">
    @foreach($reviewed as $report)
        <article class="report-item">
            @include('reports.partials.summary', ['report' => $report])
            <x-ui.badge>{{ $report->status === 'dismissed' ? 'Arquivada' : 'Resolvida' }}</x-ui.badge>
        </article>
    @endforeach
</x-ui.card>
@endif
</div>
@endsection
