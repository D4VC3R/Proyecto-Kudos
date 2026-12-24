<?php

namespace App\Services\Media;

/**
 * Resolución DNS real con gethostbyname() (separada de RemoteImageDownloader para poder falsearla en los tests).
 */
class DnsHostResolver
{
    public function resolve(string $host): string
    {
        // Con un nombre demasiado largo avisa y lo devuelve tal cual, igual que si no resolviera.
        return @gethostbyname($host);
    }
}
