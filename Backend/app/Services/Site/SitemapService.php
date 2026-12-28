<?php

namespace App\Services\Site;

use App\Models\Category;
use App\Models\Item;
use App\Models\Person;
use App\Models\User;
use App\Models\UserList;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use XMLWriter;

/**
 * Genera el sitemap.xml con todo lo público del sitio: portada, «Cómo funciona», categorías, fichas con
 * votos, personas con biografía, listas y perfiles.
 *
 * Las URL apuntan al frontend (config app.frontend_url), no a la API. El XML se cachea porque recorrer el
 * catálogo entero es caro; las fichas se leen con lazyById para no cargar todo en memoria y sin consultas
 * por URL (el slug de la categoría sale de un mapa en memoria).
 */
class SitemapService
{
    private const XMLNS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    /** Portada y «Cómo funciona». */
    private const STATIC_PATHS = ['/', '/como-funciona'];

    /**
     * XML de la página pedida. Sin página, el sitemap entero o, si no cabe en un archivo, el índice.
     * Devuelve null si la página no existe.
     */
    public function render(?int $page): ?string
    {
        $max = max(1, (int) config('seo.sitemap.max_urls'));
        $pages = (int) ceil($this->countUrls() / $max);

        if ($page > max(1, $pages)) {
            return null;
        }

        return Cache::remember(
            'seo:sitemap:'.($page ?? 'root'),
            now()->addMinutes((int) config('seo.sitemap.cache_minutes')),
            function () use ($page, $pages, $max) {
                if ($page === null && $pages > 1) {
                    return $this->renderIndex($pages);
                }

                return $this->renderUrlset((($page ?? 1) - 1) * $max, $max);
            }
        );
    }

    /**
     * Todas las URL públicas como [loc, lastmod].
     *
     * @return Generator<int, array{0: string, 1: CarbonInterface|null}>
     */
    public function urls(): Generator
    {
        $base = $this->baseUrl();

        foreach (self::STATIC_PATHS as $path) {
            yield [$base.$path, null];
        }

        $slugs = [];
        $categories = Category::query()->listed()->get(['id', 'slug', 'updated_at']);
        foreach ($categories as $category) {
            $slugs[$category->id] = $category->slug;
            yield [$base.'/'.rawurlencode($category->slug), $category->updated_at];
        }

        foreach ($this->itemsQuery()->select(['id', 'category_id', 'updated_at'])->lazyById(1000) as $item) {
            // Una categoría desactivada tras cargar el mapa no debería salir; si falta, se omite la ficha.
            if (! isset($slugs[$item->category_id])) {
                continue;
            }
            yield [$base.'/'.rawurlencode($slugs[$item->category_id]).'/item/'.rawurlencode($item->id), $item->updated_at];
        }

        foreach ($this->peopleQuery()->select(['id', 'slug', 'updated_at'])->lazyById(1000) as $person) {
            yield [$base.'/persona/'.rawurlencode($person->slug), $person->updated_at];
        }

        foreach ($this->listsQuery()->select(['id', 'slug', 'updated_at'])->lazyById(1000) as $list) {
            yield [$base.'/listas/'.rawurlencode($list->slug), $list->updated_at];
        }

        foreach (User::query()->withPublicProfile()->select(['id', 'username', 'updated_at'])->lazyById(1000) as $user) {
            yield [$base.'/u/'.rawurlencode($user->username), $user->updated_at];
        }
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('app.frontend_url'), '/');
    }

    private function countUrls(): int
    {
        return count(self::STATIC_PATHS)
            + Category::query()->active()->count()
            + $this->itemsQuery()->count()
            + $this->peopleQuery()->count()
            + $this->listsQuery()->count()
            + User::query()->withPublicProfile()->count();
    }

    /**
     * Solo las fichas con votos de la comunidad: las demás llevan noindex en la respuesta para rastreadores.
     */
    private function itemsQuery(): Builder
    {
        return Item::query()->visible()->where('vote_count', '>=', (int) config('seo.index.min_votes'));
    }

    /**
     * Solo las personas con biografía: las demás páginas llevan noindex en la respuesta para rastreadores.
     */
    private function peopleQuery(): Builder
    {
        return Person::query()->withProfile()->whereNotNull('biography');
    }

    private function listsQuery(): Builder
    {
        return UserList::query()->publiclyVisible()->whereNull('hidden_by_moderation_at');
    }

    private function renderUrlset(int $offset, int $limit): string
    {
        $xml = $this->startDocument('urlset');

        $index = 0;
        foreach ($this->urls() as [$loc, $lastmod]) {
            if ($index >= $offset + $limit) {
                break;
            }
            if ($index++ < $offset) {
                continue;
            }

            $xml->startElement('url');
            $xml->writeElement('loc', $loc);
            if ($lastmod !== null) {
                $xml->writeElement('lastmod', $lastmod->toAtomString());
            }
            $xml->endElement();
        }

        return $this->endDocument($xml);
    }

    private function renderIndex(int $pages): string
    {
        $xml = $this->startDocument('sitemapindex');

        for ($page = 1; $page <= $pages; $page++) {
            $xml->startElement('sitemap');
            $xml->writeElement('loc', $this->baseUrl().'/sitemap.xml?page='.$page);
            $xml->endElement();
        }

        return $this->endDocument($xml);
    }

    private function startDocument(string $root): XMLWriter
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement($root);
        $xml->writeAttribute('xmlns', self::XMLNS);

        return $xml;
    }

    private function endDocument(XMLWriter $xml): string
    {
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }
}
