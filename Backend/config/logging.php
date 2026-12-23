<?php

return [
    'channels' => [
        'moderation' => [
            'driver' => 'daily',
            'path' => storage_path('logs/moderation/moderation.log'),
            'level' => env('LOG_LEVEL', 'info'),
            'days' => 30,
            'replace_placeholders' => true,
        ],
    ],
];
