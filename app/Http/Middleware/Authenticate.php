<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\Authenticate as BaseAuthenticate;

/** O alias auth também protege módulos e broadcasting, sem depender de cada rota lembrar de verified. */
class Authenticate extends BaseAuthenticate
{
    public function handle($request, Closure $next, ...$guards)
    {
        $this->authenticate($request, $guards);

        if (! $request->routeIs('verification.notice', 'verification.send', 'verification.verify', 'logout', 'account.delete', 'account.destroy')
            && $request->user()->email_verification_required
            && ! $request->user()->hasVerifiedEmail()) {
            if ($request->expectsJson() && $request->header(AsyncFormRedirects::HEADER) !== '1') {
                abort(403, 'Confirme seu e-mail para continuar.');
            }

            // Guarda a página que a pessoa queria (ex.: o link de uma mesa): depois de confirmar o e-mail ela volta para lá.
            return $request->isMethod('GET') ? redirect()->guest(route('verification.notice')) : redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
