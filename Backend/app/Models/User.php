<?php

namespace App\Models;

use App\Support\Like;
use App\Support\RecoveryCode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Modelo User:
 * Los usuarios tienen dos roles, 'user' o 'admin', roles que se manejan con Spatie.
 * Un user puede ganar puntos Kudos votando elementos (ítems) de distintas categorías
 * y creando nuevos ítems si un usuario administrador los acepta.
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, HasUuids, Notifiable;

    /** Lo que pinta la tarjeta de un usuario (avatar y si se enlaza su perfil), para with() y load(). */
    public const PUBLIC_CARD = 'profile:id,user_id,avatar,is_public';

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'recovery_code_hash',
        'comparison_code',
        'affinity_signature',
    ];

    protected $attributes = [
        'total_kudos' => 0,
        'creations_accepted' => 0,
        'login_streak_count' => 0,
        'max_login_streak_count' => 0,
        'is_banned' => false,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'total_kudos' => 'integer',
            'creations_accepted' => 'integer',
            'login_streak_count' => 'integer',
            'max_login_streak_count' => 'integer',
            'last_login_streak_date' => 'date',
            'is_banned' => 'boolean',
            'banned_at' => 'datetime',
            'banned_until' => 'datetime',
            'privacy_accepted_at' => 'datetime',
        ];
    }

    /**
     * Estado de la suspensión. Una vencida sigue marcada en `is_banned` hasta que un administrador la quita.
     *
     * @return 'active'|'permanent'|'temporary'|'expired'
     */
    public function banState(): string
    {
        return match (true) {
            ! $this->is_banned => 'active',
            $this->banned_until === null => 'permanent',
            $this->banned_until->isFuture() => 'temporary',
            default => 'expired',
        };
    }

    public function isCurrentlyBanned(): bool
    {
        return in_array($this->banState(), ['permanent', 'temporary'], true);
    }

    /**
     * Indica si el perfil público (/u/{username}) se puede abrir: tiene nombre de usuario y el perfil es público.
     */
    public function hasPublicProfile(): bool
    {
        return $this->username !== null && (bool) $this->profile?->is_public;
    }

    /**
     * Nombre de usuario con el que las respuestas enlazan al perfil, o null si no es público. En un listado,
     * quien llama carga antes `username` y `profile.is_public`, para no lanzar una consulta por usuario.
     */
    public function publicUsername(): ?string
    {
        return $this->hasPublicProfile() ? $this->username : null;
    }

    /**
     * Cierra todas las sesiones del usuario: borra sus filas de `sessions` y rota remember_token para que
     * ninguna cookie de "Recordarme" vuelva a abrir sesión. Borra también sus tokens, aunque el login ya no
     * los emite: Sanctum seguiría aceptando uno creado a mano.
     * La de la petición en curso se cierra aparte (Controller::endCurrentSession), para que el navegador
     * también se quede sin sus cookies.
     *
     * @return int Filas de `sessions` borradas.
     */
    public function revokeAllSessions(): int
    {
        $this->tokens()->delete();
        $revoked = DB::table('sessions')->where('user_id', $this->getKey())->delete();

        // Sin tocar updated_at ni lanzar eventos, como hace el SessionGuard al rotarlo.
        static::withoutTimestamps(
            fn () => $this->forceFill(['remember_token' => Str::random(60)])->saveQuietly()
        );

        return $revoked;
    }

    /**
     * Guarda un código de recuperación nuevo; el anterior deja de valer.
     *
     * @return string El código. Solo se puede leer aquí: en la base de datos queda su hash.
     */
    public function issueRecoveryCode(): string
    {
        $code = RecoveryCode::generate();
        $this->recovery_code_hash = RecoveryCode::hash($code);
        $this->save();

        return $code;
    }

    /**
     * Guarda un código nuevo para el enlace «Compara tus gustos»; el enlace anterior deja de valer.
     */
    public function issueComparisonCode(): string
    {
        $this->comparison_code = Str::random(20);
        $this->save();

        return $this->comparison_code;
    }

    /**
     * Dueño de un enlace de comparación, o null si el código no existe, se anuló o la cuenta está suspendida.
     */
    public static function findByComparisonCode(string $code): ?self
    {
        $user = self::query()->where('comparison_code', $code)->first();

        return $user?->isCurrentlyBanned() ? null : $user;
    }

    /**
     * Sesiones abiertas: filas de `sessions` con actividad dentro de SESSION_LIFETIME. Las caducadas
     * siguen en la tabla hasta que las borra la lotería de config/session.php.
     */
    public function activeSessionsCount(): int
    {
        return DB::table('sessions')
            ->where('user_id', $this->getKey())
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())
            ->count();
    }

    /**
     * Aplica la suspensión al usuario manejando su propio estado interno.
     */
    public function ban(bool $isPermanent, ?int $days, string $reason, string $adminId): void
    {
        $this->is_banned = true;
        $this->banned_at = now();
        $this->banned_until = $isPermanent ? null : now()->addDays($days);
        $this->ban_reason = $reason;
        $this->banned_by = $adminId;

        $this->save();
    }

    /**
     * Elimina la suspensión del usuario.
     */
    public function unban(): void
    {
        $this->is_banned = false;
        $this->banned_at = null;
        $this->banned_until = null;
        $this->ban_reason = null;
        $this->banned_by = null;

        $this->save();
    }

    /**
     * Usuarios con el perfil público abierto: el mismo criterio que hasPublicProfile().
     */
    public function scopeWithPublicProfile($query)
    {
        return $query->whereNotNull('username')->whereHas('profile', fn ($profile) => $profile->where('is_public', true));
    }

    /**
     * Usuarios que no están suspendidos, incluidos los que tienen una suspensión ya vencida (como isCurrentlyBanned()).
     */
    public function scopeNotCurrentlyBanned($query)
    {
        return $query->where(fn ($q) => $q->where('is_banned', false)->orWhere('banned_until', '<=', now()));
    }

    /**
     * Filtros de la lista de usuarios del panel de administración, ya validados.
     */
    public function scopeAdminApplyFilters($query, array $filters)
    {
        return $query
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $pattern = Like::contains($search);
                $query->where(fn ($q) => $q->where('username', 'ilike', $pattern)->orWhere('email', 'ilike', $pattern));
            })
            ->when(isset($filters['is_banned']), fn ($query) => $query->where('is_banned', (bool) $filters['is_banned']))
            ->when($filters['ban_state'] ?? null, fn ($query, string $state) => match ($state) {
                'temporary' => $query->where('is_banned', true)->where('banned_until', '>', now()),
                'permanent' => $query->where('is_banned', true)->whereNull('banned_until'),
                'expired' => $query->where('is_banned', true)->where('banned_until', '<=', now()),
                'active' => $query->notCurrentlyBanned(),
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->role($role));
    }

    /**
     * Orden de la lista de usuarios del panel de administración.
     *
     * @param  'asc'|'desc'  $direction  Ya validado: se escribe tal cual en el SQL.
     */
    public function scopeAdminApplySorting($query, string $sortBy, string $direction)
    {
        match ($sortBy) {
            'email' => $query->orderByRaw("lower(users.email) {$direction} NULLS LAST"),
            'status' => $query->orderByRaw(
                "CASE
                    WHEN is_banned = false THEN 'activo'
                    WHEN banned_until IS NULL THEN 'baneado_permanente'
                    ELSE 'baneado_temporal'
                END {$direction}"
            ),
            'created_at' => $query->orderBy('created_at', $direction),
            'name' => $query->orderBy('username', $direction),
        };

        return $query->orderByDesc('created_at')->orderBy('id');
    }

    /**
     * Usuarios en total y por estado de suspensión, para el panel de administración.
     *
     * @return array{total_users: int, banned_temporary: int, banned_permanent: int, banned_expired: int}
     */
    public static function getAdminSummary(): array
    {
        return (array) self::query()->toBase()->selectRaw(
            'COUNT(*) AS total_users,
            COUNT(*) FILTER (WHERE is_banned AND banned_until > ?) AS banned_temporary,
            COUNT(*) FILTER (WHERE is_banned AND banned_until IS NULL) AS banned_permanent,
            COUNT(*) FILTER (WHERE is_banned AND banned_until <= ?) AS banned_expired',
            [now(), now()],
        )->first();
    }

    /**
     * Bloquea a las dos personas, siempre en el mismo orden, y las devuelve recién leídas: lo que una de las dos haga a la
     * vez (conectar, romper, bloquear, desactivarlo o borrar su cuenta) va antes o después, nunca en medio.
     *
     * @return array{User, User}
     *
     * @throws ModelNotFoundException si una de las dos cuentas se acaba de borrar.
     */
    public static function lockPair(self $user, self $other): array
    {
        $users = self::query()->whereKey([$user->id, $other->id])->orderBy('id')->lockForUpdate()->with('profile')->get()->keyBy('id');

        return [$users->findOrFail($user->id), $users->findOrFail($other->id)];
    }

    /**
     * Avisos de un tipo que guardan ese id en sus datos. `data` es text, de ahí el ::jsonb.
     *
     * @param  class-string  $type
     */
    public function notificationsAbout(string $type, string $key, string $id): MorphMany
    {
        return $this->notifications()->where('type', $type)->whereRaw('data::jsonb ->> ? = ?', [$key, $id]);
    }

    // Relaciones
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'creator_id');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'creator_id');
    }

    public function reviewedProposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'reviewed_by');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function voteImports(): HasMany
    {
        return $this->hasMany(VoteImport::class);
    }

    public function kudosTransactions(): HasMany
    {
        return $this->hasMany(KudosTransaction::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ItemComment::class);
    }

    public function lists(): HasMany
    {
        return $this->hasMany(UserList::class);
    }

    /**
     * Listas a las que el usuario ha dado "me gusta" (la usa la exportación de datos).
     */
    public function likedLists(): BelongsToMany
    {
        return $this->belongsToMany(UserList::class, 'list_likes', 'user_id', 'list_id')->withPivot('created_at');
    }

    /**
     * Personas que este usuario ha bloqueado. Solo sus bloqueos: para saber si dos personas se ven, UserBlockService.
     */
    public function blockedUsers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'user_blocks', 'blocker_id', 'blocked_id')->withPivot('created_at');
    }

    /**
     * Personas a las que sigue este usuario, aunque ahora su perfil no se vea: para leer su actividad, ActivityService.
     */
    public function following(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'follows', 'follower_id', 'followed_id')->withPivot('created_at');
    }

    /**
     * Personas que siguen a este usuario. Para enseñarlas o contarlas, FollowService::followersOf().
     */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'follows', 'followed_id', 'follower_id')->withPivot('created_at');
    }

    /**
     * Personas que este usuario ha descartado en «Almas gemelas».
     */
    public function dismissedSoulmates(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'soulmate_dismissals', 'user_id', 'dismissed_user_id')->withPivot('created_at');
    }

    /**
     * Personas con las que este usuario quiere conectar y que aún no le corresponden. Solo sus intereses: los recibidos no
     * se enseñan nunca.
     */
    public function connectionInterests(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'connection_interests', 'user_id', 'target_id')->withPivot('created_at');
    }

    /**
     * Personas con las que este usuario ha roto.
     */
    public function brokenConnections(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'connection_breaks', 'user_id', 'target_id')->withPivot('created_at');
    }
}
