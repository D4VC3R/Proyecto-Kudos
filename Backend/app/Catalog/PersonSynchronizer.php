<?php

namespace App\Catalog;

use App\Catalog\Clients\TmdbClient;
use App\Catalog\Providers\NormalizesProviderPayload;
use App\Catalog\Support\Qid;
use App\Catalog\Support\Sources;
use App\Models\ItemCredit;
use App\Models\ItemSource;
use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

/**
 * Pide a TMDB la ficha de una persona y completa con sus créditos los ítems del catálogo en los que participa.
 */
final class PersonSynchronizer
{
    use NormalizesProviderPayload;

    public function __construct(
        private readonly TmdbClient $tmdb,
        private readonly DescriptionResolver $descriptions,
    ) {}

    public function sync(Person $person): void
    {
        $response = $this->tmdb->get("person/{$person->id}", ['append_to_response' => 'combined_credits,external_ids']);

        if ($response->notFound()) {
            // TMDB la ha borrado o la ha unido a otra: el próximo refresco de sus ítems trae la buena.
            $person->delete();
            Log::info('Catálogo: TMDB ya no tiene a la persona (404); se borra.', ['person_id' => $person->id]);

            return;
        }

        $payload = $response->throw()->json();
        $name = $this->text($payload['name'] ?? null);

        if ($name === null) {
            throw new UnexpectedValueException("TMDB devolvió una persona sin nombre para '{$person->id}'.");
        }

        $person->fill([
            'name' => $name,
            'photo_path' => $this->tmdbImagePath($payload['profile_path'] ?? null),
            'slug' => $person->slug ?? Person::generateUniqueSlug($name),
            ...$this->biography($person, $payload),
            'birthday' => $this->date($payload['birthday'] ?? null),
            'deathday' => $this->date($payload['deathday'] ?? null),
            'place_of_birth' => $this->text($payload['place_of_birth'] ?? null),
            'last_synced_at' => now(),
            'profile_synced_at' => now(),
        ]);
        $credits = $this->credits($person->id, $payload);

        DB::transaction(function () use ($person, $credits): void {
            $person->save();
            // Los que tienen posición los ha dado el detalle del ítem, que manda sobre estos.
            $person->credits()->whereNull('position')->delete();
            ItemCredit::query()->insertOrIgnore($credits);
        });
    }

    /**
     * La de TMDB en español o, si no hay, el resumen de Wikipedia en español. Nunca en inglés.
     * Si ya tenía la de Wikipedia y ahora no llega, no se toca: puede ser un fallo temporal.
     *
     * @param  array<string, mixed>  $payload
     * @return array{biography?: ?string, biography_source?: ?string, biography_url?: ?string}
     */
    private function biography(Person $person, array $payload): array
    {
        $biography = $this->text($payload['biography'] ?? null);

        if ($biography !== null) {
            return [
                'biography' => $biography,
                'biography_source' => Sources::TMDB,
                'biography_url' => $person->tmdbUrl(),
            ];
        }

        $qid = data_get($payload, 'external_ids.wikidata_id');
        $summary = Qid::isValid($qid) ? $this->descriptions->wikipediaSummary($qid) : null;

        if ($summary === null && $person->biography_source === Sources::WIKIPEDIA_ES) {
            return [];
        }

        return [
            'biography' => $summary['extract'] ?? null,
            'biography_source' => $summary === null ? null : Sources::WIKIPEDIA_ES,
            'biography_url' => $summary['url'] ?? null,
        ];
    }

    /**
     * Sus papeles en ítems del catálogo, sin posición. De las series solo cuentan el reparto y la creación:
     * quien dirige, dirige episodios.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{item_id: string, person_id: int, role: string}>
     */
    private function credits(int $personId, array $payload): array
    {
        $cast = collect(data_get($payload, 'combined_credits.cast'))
            ->map(fn (array $credit) => [...$credit, 'role' => ItemCredit::ROLE_CAST]);
        $crew = collect(data_get($payload, 'combined_credits.crew'))
            ->map(fn (array $credit) => [...$credit, 'role' => match ([$credit['media_type'] ?? null, $credit['job'] ?? null]) {
                ['movie', 'Director'] => ItemCredit::ROLE_DIRECTOR,
                ['tv', 'Creator'] => ItemCredit::ROLE_CREATOR,
                default => null,
            }])
            ->whereNotNull('role');

        $credits = $cast->concat($crew)->groupBy(fn (array $credit) => ($credit['media_type'] ?? '').':'.($credit['id'] ?? ''));

        return ItemSource::query()
            ->where('provider', Sources::TMDB)
            ->whereIn('external_id', $credits->keys())
            ->whereHas('item')
            ->pluck('item_id', 'external_id')
            ->flatMap(fn (string $itemId, string $externalId) => $credits[$externalId]->map(fn (array $credit) => [
                'item_id' => $itemId,
                'person_id' => $personId,
                'role' => $credit['role'],
            ]))
            ->values()
            ->all();
    }
}
