<?php

namespace App\Services\Media;

use App\Contracts\Media\HostResolverInterface;

/**
 * Resolución DNS real con gethostbyname() (separada de RemoteImageDownloader::assertSafeUrl() para poder falsearla en los tests).
 */
class DnsHostResolver implements HostResolverInterface
{
    public function resolve(string $host): string
    {
        return gethostbyname($host);
    }
}
