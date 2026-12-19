<?php

namespace App\Services;

use App\Models\ClubPost;
use App\Models\ContentReport;
use App\Models\PlayerProfile;
use App\Models\User;
use App\Services\Community\ClubService;
use App\Services\Community\NotificationService;
use Illuminate\Support\Facades\DB;

/** Denúncias de perfil, foto e aviso de clube, e o que a moderação faz com elas. */
class ReportService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AvatarService $avatars,
        private readonly ClubService $clubs,
    ) {}

    /** A mesma pessoa denunciando a mesma coisa de novo não cria outra linha enquanto a primeira estiver aberta. */
    public function report(User $reporter, PlayerProfile $profile, string $type, string $reason, ?string $details, ?ClubPost $post = null): ContentReport
    {
        $snapshot = match ($type) {
            ContentReport::PHOTO => $profile->avatar_path,
            ContentReport::CLUB_POST => $post?->body,
            default => $profile->nickname,
        };

        return DB::transaction(function () use ($reporter, $profile, $type, $reason, $details, $post, $snapshot): ContentReport {
            $report = ContentReport::query()->firstOrCreate(
                ['reporter_id' => $reporter->id, 'player_profile_id' => $profile->id, 'type' => $type, 'club_post_id' => $post?->id, 'snapshot' => $snapshot, 'status' => ContentReport::OPEN],
                ['reason' => $reason, 'details' => $details],
            );
            if ($report->wasRecentlyCreated) {
                foreach (User::query()->where('is_admin', true)->whereKeyNot($reporter->id)->get() as $admin) {
                    $this->notifications->send($admin, 'moderation.report', 'Nova denúncia: '.$report->typeLabel(), '/moderation/reports', "report:{$report->id}:{$admin->id}");
                }
            }

            return $report;
        });
    }

    /** Encerra a denúncia. Com $remove, a foto ou o aviso denunciado sai do ar (só se ainda for o mesmo). */
    public function review(ContentReport $report, User $admin, string $status, bool $remove): void
    {
        DB::transaction(function () use ($report, $admin, $status, $remove): void {
            $report = ContentReport::query()->lockForUpdate()->findOrFail($report->id);
            abort_unless($report->status === ContentReport::OPEN, 409, 'Esta denúncia já foi revisada.');

            $same = collect([$report]);
            if ($remove && $report->contentIsLive()) {
                // O conteúdo sai do ar: as outras denúncias abertas sobre ele também terminam aqui.
                $same = ContentReport::query()->where('status', ContentReport::OPEN)->where('player_profile_id', $report->player_profile_id)
                    ->where('type', $report->type)->where('club_post_id', $report->club_post_id)->where('snapshot', $report->snapshot)->get();
            }
            $same->each->update(['status' => $status, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);

            if ($remove && $report->contentIsLive()) {
                $report->type === ContentReport::PHOTO ? $this->avatars->remove($report->profile) : $this->clubs->deletePost($report->post);
            }
        });
    }
}
