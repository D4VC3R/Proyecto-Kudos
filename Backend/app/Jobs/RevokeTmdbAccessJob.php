<?php

namespace App\Jobs;

use App\Catalog\Clients\TmdbClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use SensitiveParameter;

/**
 * Retira en TMDB el permiso de una importación. Va en su propio job para que un fallo de TMDB se reintente sin repetir
 * la lectura.
 */
class RevokeTmdbAccessJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Más de tres días de intentos: si TMDB está caído mucho tiempo, el permiso no puede quedarse activo. */
    public int $tries = 8;

    /** El último valor se repite. */
    public array $backoff = [60, 600, 3600, 21600, 86400];

    public function __construct(#[SensitiveParameter] private readonly string $accessToken) {}

    public function handle(TmdbClient $tmdb): void
    {
        $tmdb->revokeAccessToken($this->accessToken);
    }
}
