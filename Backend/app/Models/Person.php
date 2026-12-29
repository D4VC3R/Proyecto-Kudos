<?php

namespace App\Models;

use App\Catalog\Providers\AbstractTmdbProvider;
use App\Catalog\Support\Sources;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasUniqueSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Alguien que dirige, crea o actúa en ítems del catálogo. `id` es interno; el de la API es `uuid`, que pone la base de
 * datos. Todas vienen de TMDB, y su id allí está en `sources`.
 *
 * El nombre y la foto llegan con cada ítem (`last_synced_at`); el resto es su ficha (`profile_synced_at`), que pide
 * catalog:sync-people a partir de catalog.people.min_titles títulos.
 */
class Person extends Model
{
    use HasSearchText, HasUniqueSlug;

    private const SEARCHABLE = ['name'];

    protected $fillable = [
        'name',
        'photo_path',
        'slug',
        'biography',
        'biography_source',
        'biography_url',
        'birthday',
        'deathday',
        'place_of_birth',
        'last_synced_at',
        'profile_synced_at',
    ];

    protected $casts = [
        'birthday' => 'date',
        'deathday' => 'date',
        'last_synced_at' => 'datetime',
        'profile_synced_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Solo lo necesita quien tiene ficha. Se fija la primera vez y no cambia aunque TMDB corrija el nombre.
        static::saving(function (Person $person) {
            if ($person->profile_synced_at !== null && blank($person->slug)) {
                $person->slug = static::generateUniqueSlug($person->name);
            }
        });
    }

    public static function generateUniqueSlug(string $name): string
    {
        return static::uniqueSlug(static::slugBase($name, 'persona'));
    }

    public function credits(): HasMany
    {
        return $this->hasMany(ItemCredit::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(PersonSource::class);
    }

    /** Con títulos suficientes para tener ficha, sin contar los que no se muestran. */
    public function scopeWithEnoughTitles(Builder $query): Builder
    {
        $titles = ItemCredit::query()
            ->selectRaw('count(distinct item_id)')
            ->whereColumn('person_id', 'people.id')
            ->whereHas('item', fn ($item) => $item->visible());

        return $query->where($titles, '>=', config('catalog.people.min_titles'));
    }

    /** Con ficha: la que enlazan los ítems y devuelve GET /api/people/{slug}. */
    public function scopeWithProfile(Builder $query): Builder
    {
        return $query->whereNotNull('profile_synced_at')->withEnoughTitles();
    }

    public function tmdbId(): string
    {
        return $this->sources->firstWhere('provider', Sources::TMDB)->external_id;
    }

    /** Su página en TMDB: atribución de sus datos y de su biografía. */
    public function tmdbUrl(): string
    {
        return AbstractTmdbProvider::SITE_URL."/person/{$this->tmdbId()}";
    }

    /** @return array{thumb: string, large: string}|null */
    public function photo(): ?array
    {
        return $this->photo_path === null ? null : [
            'thumb' => AbstractTmdbProvider::IMAGE_BASE_URL.'/w185'.$this->photo_path,
            'large' => AbstractTmdbProvider::IMAGE_BASE_URL.'/h632'.$this->photo_path,
        ];
    }
}
