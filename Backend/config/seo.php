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

    'index' => [
        // Votos de la comunidad que necesita una ficha para entrar en el sitemap y ser indexable. Sin
        // votos, la ficha solo repite la descripción de Wikipedia, TMDB o IGDB: Google prefiere la fuente,
        // no la indexa y gasta en ella el rastreo del dominio. Las fichas por debajo siguen accesibles,
        // pero la respuesta para rastreadores les pone noindex. Tiene que coincidir con INDEX_MIN_VOTES
        // de Frontend/api/_lib/seo.js (un test del frontend lo comprueba): una URL con noindex que siga
        // en el sitemap sale como error en Search Console.
        'min_votes' => 3,
    ],
];
