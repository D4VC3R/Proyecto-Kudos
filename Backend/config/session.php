<?php

use Illuminate\Support\Str;

return [
    // En producción, «kudos-session» (el framework la llamaría «kudos_session»): si cambia, se cierran todas las
    // sesiones y dejan de ser ciertos /privacidad y docs/legal/cumplimiento.md, que la nombran.
    'cookie' => env('SESSION_COOKIE', Str::slug((string) env('APP_NAME', 'laravel')).'-session'),
];
