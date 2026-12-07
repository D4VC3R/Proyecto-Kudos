<?php

return [
    'sitemap' => [
        // Minutos que se guarda el XML generado. Recorrer todo el catálogo en cada visita de un rastreador
        // sería caro, y que una ficha nueva tarde unas horas en aparecer no importa para el SEO.
        'cache_minutes' => 360,

        // Máximo de URL por archivo. El protocolo de sitemaps admite 50.000; por encima, /sitemap.xml
        // pasa a ser un índice que apunta a /sitemap.xml?page=N.
        'max_urls' => 50000,
    ],
];
