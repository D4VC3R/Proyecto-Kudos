<?php

namespace App\Services\Items;

use App\Models\Item;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Plataformas de vídeo del catálogo, para elegir las propias. Solo cuentan la suscripción y las gratuitas, igual que
 * en Item::scopeOnWatchProviders().
 */
class WatchProvidersService
{
    /**
     * De más a menos ítems visibles; a igualdad, por orden alfabético.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function all(): array
    {
        return Cache::remember('watch-providers', now()->addMinutes(config('discovery.filters.cache_minutes')), function () {
            // Un ítem en venta o que no se ha consultado no tiene estas listas: jsonb_path_query_array da [] o NULL.
            $items = Item::query()->visible()->selectRaw(<<<'SQL'
                id, jsonb_array_elements(
                    jsonb_path_query_array(watch_providers, '$.subscription[*]') || jsonb_path_query_array(watch_providers, '$.free[*]')
                ) AS provider
                SQL);

            return DB::query()
                ->fromSub($items, 'entries')
                // Se agrupa por id: si una plataforma cambia de nombre, hay fichas con el anterior hasta que se sincronizan.
                ->selectRaw("CAST(provider->>'id' AS integer) AS id, max(provider->>'name') AS name")
                ->groupByRaw("provider->>'id'")
                ->orderByRaw('count(DISTINCT entries.id) DESC, name')
                ->limit(config('discovery.filters.max_watch_providers'))
                ->get()
                ->map(fn (object $row) => ['id' => $row->id, 'name' => $row->name])
                ->all();
        });
    }
}
