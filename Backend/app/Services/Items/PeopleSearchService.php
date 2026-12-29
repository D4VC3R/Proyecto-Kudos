<?php

namespace App\Services\Items;

use App\Models\Item;
use App\Models\ItemCredit;
use App\Models\Person;
use App\Support\TextMatch;
use Illuminate\Database\Eloquent\Collection;

/**
 * Las personas a las que se refiere el texto de una búsqueda de ítems. Casi todas las palabras de un título son también
 * el nombre de alguien, así que hace falta una coincidencia clara: el nombre o el apellido completos de una persona al
 * menos tan popular como cualquier película o serie con esas palabras. Los nombres a medias o con erratas solo cuentan si
 * no hay ningún título.
 */
class PeopleSearchService
{
    /**
     * De la más exacta a la menos; a igual exactitud, la más popular. Con sus papeles en títulos visibles.
     *
     * @return Collection<int, Person>
     */
    public function search(string $text): Collection
    {
        $match = new TextMatch('people.search_text', $text);
        if ($match->isEmpty()) {
            return new Collection;
        }

        // Solo los títulos con personas: en un destino la popularidad son sus habitantes, y en un videojuego, sus valoraciones
        $titlePopularity = (float) Item::query()->visible()->whereHas('credits')
            ->whereRaw(...(new TextMatch('items.search_text', $text))->completeWords())
            ->max('popularity');

        $people = $this->mostRelevant($match, $match->fullName(), $titlePopularity);
        if ($people->isEmpty() && Item::query()->visible()->search($text)->doesntExist()) {
            $people = $this->mostRelevant($match, $match->similarName());
        }

        return $people->load([
            'credits' => fn ($credits) => $credits->chaperone('person')
                ->whereHas('item', fn ($item) => $item->visible())
                ->orderByDesc('role'),
        ]);
    }

    /**
     * @param  array{string, list<string|float>}  $condition
     * @return Collection<int, Person>
     */
    private function mostRelevant(TextMatch $match, array $condition, float $minPopularity = 0): Collection
    {
        // La popularidad de una persona es la suma de la de los títulos en los que tiene un papel principal
        $popularity = Item::query()->visible()
            ->whereIn('id', ItemCredit::query()->main()->select('item_id')->whereColumn('person_id', 'people.id'))
            ->selectRaw('coalesce(sum(popularity), 0)');

        [$rank, $rankBindings] = $match->rank();
        $candidates = Person::query()->select('people.*')
            ->selectRaw("{$rank} AS exactness", $rankBindings)
            ->selectSub($popularity, 'popularity')
            ->whereRaw(...$condition);

        return Person::query()->fromSub($candidates, 'people')
            ->where('popularity', '>=', $minPopularity)
            ->orderBy('exactness')
            ->orderByDesc('popularity')
            ->orderBy('id')
            ->limit(config('discovery.people_search.limit'))
            ->get();
    }
}
