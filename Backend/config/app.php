<?php

// Laravel mezcla su configuración por defecto con estos archivos: en config/ solo va lo que Kudos cambia
// (docs/backend/arquitectura.md §4).
return [
    'locale' => env('APP_LOCALE', 'es'),

    // URL pública del frontend, para los enlaces del sitemap. FRONTEND_URL puede ser una lista separada por comas
    // (los orígenes CORS en desarrollo): aquí se toma solo el primero.
    'frontend_url' => rtrim(trim(explode(',', (string) env('FRONTEND_URL', 'http://localhost:5174'))[0]), '/'),
];
