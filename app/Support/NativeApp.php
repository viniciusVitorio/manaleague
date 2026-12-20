<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * A página foi aberta dentro do app (Capacitor)? O app se identifica no User-Agent (mobile/capacitor.config.json).
 * Serve só para ajustar a tela: qualquer um pode forjar o User-Agent, então nunca use para liberar acesso.
 */
final class NativeApp
{
    public const USER_AGENT = 'ManaLeagueApp/';

    public static function active(?Request $request = null): bool
    {
        return str_contains((string) ($request ?? request())->userAgent(), self::USER_AGENT);
    }
}
