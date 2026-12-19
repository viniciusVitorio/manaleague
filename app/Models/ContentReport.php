<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Denúncia feita por um jogador. Só admins veem (ContentReportPolicy). */
class ContentReport extends Model
{
    public const PROFILE = 'profile';

    public const PHOTO = 'photo';

    public const CLUB_POST = 'club_post';

    public const OPEN = 'open';

    public const DISMISSED = 'dismissed';

    public const ACTIONED = 'actioned';

    public const TYPES = [self::PROFILE => 'Perfil', self::PHOTO => 'Foto', self::CLUB_POST => 'Aviso de clube'];

    public const REASONS = [
        'offensive' => 'Ofensa ou discurso de ódio',
        'harassment' => 'Assédio ou ameaça',
        'sexual' => 'Conteúdo sexual ou violento',
        'impersonation' => 'Finge ser outra pessoa',
        'spam' => 'Spam ou golpe',
        'other' => 'Outro motivo',
    ];

    protected $fillable = ['reporter_id', 'player_profile_id', 'club_post_id', 'type', 'reason', 'details', 'snapshot', 'status', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PlayerProfile::class, 'player_profile_id');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(ClubPost::class, 'club_post_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }

    /** A foto ou o aviso denunciado ainda está no ar (e pode ser removido pela moderação). */
    public function contentIsLive(): bool
    {
        return match ($this->type) {
            self::PHOTO => $this->snapshot !== null && $this->profile->avatar_path === $this->snapshot,
            self::CLUB_POST => $this->post !== null,
            default => false,
        };
    }
}
