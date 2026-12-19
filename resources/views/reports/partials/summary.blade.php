<div class="report-body">
    <p class="report-head"><strong>{{ $report->typeLabel() }} de <x-profile-link :of="$report->profile">{{ $report->profile->nickname }}</x-profile-link></strong> <x-ui.badge tone="warning">{{ $report->reasonLabel() }}</x-ui.badge></p>
    @if($report->type === 'photo')
        @if($report->contentIsLive())<x-avatar :of="$report->profile" class="profile-avatar large" />@else<p class="muted small">A foto denunciada não está mais no perfil.</p>@endif
    @elseif($report->snapshot)
        <blockquote class="report-quote">{{ $report->snapshot }}</blockquote>
    @endif
    @if($report->details)<p class="report-details">{{ $report->details }}</p>@endif
    <p class="muted small">Enviada por {{ $report->reporter?->playerProfile?->nickname ?? 'conta removida' }} em {{ $report->created_at->timezone(config('app.timezone'))->format('d/m/Y') }}</p>
</div>
