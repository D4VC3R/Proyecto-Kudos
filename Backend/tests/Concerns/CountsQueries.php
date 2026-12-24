<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

trait CountsQueries
{
    /**
     * Consultas que lanza $request. Al terminar, DB::getQueryLog() las conserva para mirar alguna en concreto.
     */
    protected function countQueries(callable $request): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /**
     * Lo mismo con la caché vacía, para que todas las mediciones sigan el mismo camino.
     */
    protected function countColdQueries(callable $request): int
    {
        Cache::flush();

        return $this->countQueries($request);
    }
}
