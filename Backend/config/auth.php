<?php

return [
    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
            // Minutos que dura la cookie de "Recordarme": 30 días. Sin esta clave serían 400.
            'remember' => 60 * 24 * 30,
        ],
    ],
];
