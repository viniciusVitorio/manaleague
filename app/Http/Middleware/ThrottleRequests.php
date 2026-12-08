<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests as BaseThrottleRequests;

/**
 * "throttle:N,M" contando cada rota à parte.
 *
 * O do Laravel usa só a pessoa (ou o IP) como chave: todas as rotas com limite somavam no mesmo contador, e cada uma
 * comparava esse total com o próprio máximo. Assim, buscas de carta (40/min) gastavam o limite de "adicionar à
 * coleção" (10/min) e a pessoa via "muitas tentativas" sem ter adicionado quase nada.
 */
class ThrottleRequests extends BaseThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();
        $scope = $route ? ($route->getName() ?? implode('|', $route->methods()).' '.$route->uri()) : $request->path();

        return parent::resolveRequestSignature($request).'|'.$scope;
    }
}
