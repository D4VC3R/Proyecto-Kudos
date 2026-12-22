<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * Representa el perfil de un usuario en la aplicación.
 * Cada perfil pertenece a un usuario y contiene información adicional como avatar, biografía, enlaces sociales, ciudad y fecha de nacimiento.
 * También guarda los intereses del usuario (slugs de categoría elegidos en el onboarding).
 * `is_public` decide si el perfil se ve en /u/{username} (privado por defecto), y `show_dna` si enseña el ADN cultural.
 * Proporciona una relación de pertenencia con el modelo User para acceder al usuario asociado a este perfil.
 */
class Profile extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'avatar',
        'biography',
        'social_links',
        'city',
        'birthdate',
        'interests',
        'is_public',
        'show_dna',
    ];

    // Privado por defecto: un perfil recién creado devuelve false sin recargarlo.
    protected $attributes = [
        'is_public' => false,
        'show_dna' => false,
    ];

    protected $casts = [
        'social_links' => 'array',
        'birthdate' => 'date',
        'interests' => 'array',
        'is_public' => 'boolean',
        'show_dna' => 'boolean',
    ];

    /*
     * Define la relación de pertenencia con el modelo User.
     * Permite acceder al usuario asociado a este perfil.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
