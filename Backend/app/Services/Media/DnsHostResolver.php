<?php

namespace App\Services\Media;


/**
 * Resolución DNS real con gethostbyname() (separada de RemoteImageDownloader::assertSafeUrl() para poder falsearla en los tests).
 */
class DnsHostResolver
{
    public function resolve(string $host): string
    {
        return gethostbyname($host);
    }
}
