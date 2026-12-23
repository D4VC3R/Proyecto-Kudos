<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/*
 * Representa el perfil de un usuario en la aplicación.
 * Cada perfil pertenece a un usuario y contiene información adicional como avatar, biografía, enlaces sociales, ciudad y fecha de nacimiento.
 * También guarda los intereses del usuario (slugs de categoría elegidos en el onboarding).
 * `is_public` decide si el perfil se ve en /u/{username} (privado por defecto), y `show_dna` si enseña el ADN cultural.
 * `soulmates_enabled` decide si aparece en «Almas gemelas»: solo ante personas de su mismo grupo de edad.
 * `wishlist_matches_enabled` enseña a sus conexiones lo que coincide de las dos wishlist, si la otra persona también lo tiene.
 * `ratings_visible_to_connections` enseña sus notas a sus conexiones, con su nombre, en la ficha de cada título.
 * Proporciona una relación de pertenencia con el modelo User para acceder al usuario asociado a este perfil.
 */
class Profile extends Model
{
    use HasFactory, HasUuids;

    public const AGE_GROUP_MINOR = 'minor';

    public const AGE_GROUP_ADULT = 'adult';

    protected $fillable = [
        'avatar',
        'biography',
        'social_links',
        'city',
        'birthdate',
        'interests',
        'is_public',
        'show_dna',
        'soulmates_enabled',
        'wishlist_matches_enabled',
        'ratings_visible_to_connections',
    ];

    // Privado por defecto: un perfil recién creado devuelve false sin recargarlo.
    protected $attributes = [
        'is_public' => false,
        'show_dna' => false,
        'soulmates_enabled' => false,
        'wishlist_matches_enabled' => false,
        'ratings_visible_to_connections' => false,
    ];

    protected $casts = [
        'social_links' => 'array',
        'birthdate' => 'date',
        'interests' => 'array',
        'is_public' => 'boolean',
        'show_dna' => 'boolean',
        'soulmates_enabled' => 'boolean',
        'wishlist_matches_enabled' => 'boolean',
        'ratings_visible_to_connections' => 'boolean',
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

    /*
     * Define la relación de pertenencia con el modelo User.
     * Permite acceder al usuario asociado a este perfil.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
