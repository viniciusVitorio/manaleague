<?php

return [

    /*
    | Amazon SES — envio de e-mails transacionais (redefinicao e alteracao de senha).
    |
    | Em producao NAO configure AWS_ACCESS_KEY_ID/AWS_SECRET_ACCESS_KEY: a EC2 recebe uma
    | IAM Role (terraform/ses.tf) e o SDK obtem credenciais temporarias via IMDSv2.
    | As chaves estaticas existem apenas como alternativa para desenvolvimento.
    */
    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_SES_REGION', env('AWS_DEFAULT_REGION', 'us-east-1')),
        'options' => array_filter([
            // Configuration set: metricas de entrega e supressao automatica de bounces/reclamacoes.
            'ConfigurationSetName' => env('AWS_SES_CONFIGURATION_SET'),
        ]),
    ],

    /*
    | Scryfall — fill_tokens_on_view: ao abrir um deck com cartas ainda sem os tokens (deck antigo ou carta que
    | entrou com o Scryfall fora do ar), preenche na hora. Desligado nos testes (phpunit.xml) para nenhuma página
    | de deck chamar o Scryfall de verdade; os testes de tokens ligam quando precisam.
    */
    'scryfall' => [
        'fill_tokens_on_view' => (bool) env('SCRYFALL_FILL_TOKENS_ON_VIEW', true),
    ],

];
