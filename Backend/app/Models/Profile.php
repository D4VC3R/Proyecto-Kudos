<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Perfil de un usuario. `interests` son slugs de categoría; `watch_provider_ids`, los ids de sus
 * plataformas de vídeo, que solo ve él. Los interruptores deciden qué ven los demás:
 * `is_public`, si se abre /u/{username}; `show_dna`, su ADN cultural; `soulmates_enabled`, si sale en «Almas gemelas»,
 * solo ante su mismo grupo de edad; `wishlist_matches_enabled`, si sus conexiones ven lo que coincide de las dos
 * wishlist cuando ambas partes lo activan; `ratings_visible_to_connections`, si ven sus notas en cada ficha.
 * Los `push_*` deciden qué avisos llegan a sus dispositivos; null es que aún no ha elegido, y cuenta como no.
 * `push_offer_dismissed`, si ya no hay que ofrecerle activarlos: ha cerrado la oferta o los ha activado alguna vez.
 * De «Completa tu Kudos», la lista de la portada: `getting_started_dismissed`, si la ha cerrado;
 * `social_settings_decided`, si ya ha decidido qué comparte, aunque lo deje todo desactivado.
 */
class Profile extends Model
{
    use HasFactory, HasUuids;

    public const AGE_GROUP_MINOR = 'minor';

    public const AGE_GROUP_ADULT = 'adult';

    /** Los interruptores con los que se decide qué ven los demás. */
    public const SOCIAL_SETTINGS = [
        'is_public',
        'show_dna',
        'soulmates_enabled',
        'wishlist_matches_enabled',
        'ratings_visible_to_connections',
    ];

    /** Los interruptores con los que se decide de qué avisan las push. */
    public const PUSH_SETTINGS = ['push_connections', 'push_messages', 'push_releases'];

    protected $fillable = [
        'avatar',
        'biography',
        'social_links',
        'city',
        'birthdate',
        'interests',
        'watch_provider_ids',
        'is_public',
        'show_dna',
        'soulmates_enabled',
        'wishlist_matches_enabled',
        'ratings_visible_to_connections',
        'push_connections',
        'push_messages',
        'push_releases',
        'push_offer_dismissed',
        'getting_started_dismissed',
        'social_settings_decided',
    ];

    // Privado por defecto: un perfil recién creado devuelve false sin recargarlo.
    protected $attributes = [
        'is_public' => false,
        'show_dna' => false,
        'soulmates_enabled' => false,
        'wishlist_matches_enabled' => false,
        'ratings_visible_to_connections' => false,
        'push_offer_dismissed' => false,
        'getting_started_dismissed' => false,
        'social_settings_decided' => false,
    ];

    protected $casts = [
        'social_links' => 'array',
        'birthdate' => 'date',
        'interests' => 'array',
        'watch_provider_ids' => 'array',
        'is_public' => 'boolean',
        'show_dna' => 'boolean',
        'soulmates_enabled' => 'boolean',
        'wishlist_matches_enabled' => 'boolean',
        'ratings_visible_to_connections' => 'boolean',
        'push_connections' => 'boolean',
        'push_messages' => 'boolean',
        'push_releases' => 'boolean',
        'push_offer_dismissed' => 'boolean',
        'getting_started_dismissed' => 'boolean',
        'social_settings_decided' => 'boolean',
        'age_group_changed_at' => 'datetime',
    ];

    /**
     * Grupo de edad de hoy: de 14 a 17 años o adulto. Null sin fecha de nacimiento o con menos de 14.
     */
    public function ageGroup(): ?string
    {
        return match (true) {
            $this->birthdate === null, $this->birthdate->gt(self::bornBy(14)) => null,
            $this->birthdate->gt(self::bornBy(18)) => self::AGE_GROUP_MINOR,
            default => self::AGE_GROUP_ADULT,
        };
    }

    /**
     * «Almas gemelas» activado y con grupo de edad, sin el que no se sabe a quién enseñarlo.
     */
    public function canUseSoulmates(): bool
    {
        return $this->soulmates_enabled && $this->ageGroup() !== null;
    }

    /** Con foto y biografía: lo que piden los kudos de «Completar el perfil». */
    public function isComplete(): bool
    {
        return filled($this->avatar) && filled($this->biography);
    }

    /**
     * Perfiles del grupo de edad: la misma regla que ageGroup().
     */
    public function scopeInAgeGroup($query, string $ageGroup)
    {
        return $ageGroup === self::AGE_GROUP_ADULT
            ? $query->where('birthdate', '<=', self::bornBy(18))
            : $query->where('birthdate', '<=', self::bornBy(14))->where('birthdate', '>', self::bornBy(18));
    }

    /**
     * Última fecha de nacimiento con la que hoy ya se han cumplido esos años. Sin desbordar: el 29 de febrero, un año no
     * bisiesto daría el 1 de marzo, y quien nació ese día aún no los ha cumplido.
     */
    private static function bornBy(int $years): Carbon
    {
        return today()->subYearsNoOverflow($years);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
