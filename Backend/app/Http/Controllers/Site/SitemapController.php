<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\Site\SitemapService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /api/sitemap.xml: sitemap público para los buscadores. Vercel lo sirve como /sitemap.xml.
 */
class SitemapController extends Controller
{
    /** @operationId seo.sitemap */
    public function __invoke(Request $request, SitemapService $sitemap): Response
    {
        $page = $request->query('page');

        if ($page !== null && (! is_string($page) || ! ctype_digit($page) || (int) $page < 1)) {
            abort(404);
        }

        $xml = $sitemap->render($page === null ? null : (int) $page);

        if ($xml === null) {
            abort(404);
        }

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600, s-maxage=3600',
        ]);
    }
}
