<?php

return [

    /*
    | Segundos que os agregados do Dashboard e dos Relatórios financeiros ficam em cache (0 = sem cache).
    | Os relatórios juntam dados de vários domínios; a cache curta mantém o painel rápido.
    */
    'cache_seconds' => (int) env('RELATORIOS_CACHE_SECONDS', 300),

];
