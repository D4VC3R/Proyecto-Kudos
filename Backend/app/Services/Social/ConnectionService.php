<?php

namespace App\Services\Social;

use App\Models\User;
use App\Notifications\ConnectedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Conexiones: existen cuando las dos personas han pulsado «Conectar». Es la única comprobación de si dos personas están
 * conectadas: nada lee `connections` por su cuenta, porque una fila no basta. También tienen que seguir pudiendo verse
 * (SoulmateService::reachableFrom()): una suspensión o cumplir 18 años la dejan sin efecto sin borrarla.
 */
class ConnectionService
{
    public const STATUS_INTERESTED = 'interested';

    public const STATUS_CONNECTED = 'connected';

    public function __construct(private readonly SoulmateService $soulmateService) {}

    /**
     * Personas conectadas con el usuario, con la fecha en `connected_at`.
     *
     * @return Builder<User>
     */
    public function connectedTo(User $user): Builder
    {
        return $this->storedOf($user)->whereIn('users.id', $this->soulmateService->reachableFrom($user)->select('users.id'));
    }

    public function areConnected(User $user, User $other): bool
    {
        return $this->connectedTo($user)->whereKey($other->id)->exists();
    }

    /**
     * Conexiones guardadas, tengan efecto o no. Solo para la exportación de los datos propios: para lo demás, connectedTo().
     *
     * @return Builder<User>
     */
    public function storedOf(User $user): Builder
    {
        $pairs = DB::table('connections')
            ->selectRaw('CASE WHEN user_a_id = ? THEN user_b_id ELSE user_a_id END AS user_id, created_at AS connected_at', [$user->id])
            ->where('user_a_id', $user->id)
            ->orWhere('user_b_id', $user->id);

        return User::query()
            ->joinSub($pairs, 'pairs', 'pairs.user_id', '=', 'users.id')
            ->select('users.*', 'pairs.connected_at')
            ->withCasts(['connected_at' => 'datetime']);
    }

    /**
     * Lo que el usuario sabe de su relación con otra persona: conectadas, solo ha pulsado él, o null. Que la otra haya
     * pulsado no se dice nunca.
     */
    public function status(User $user, User $other): ?string
    {
        return match (true) {
            $this->areConnected($user, $other) => self::STATUS_CONNECTED,
            $this->interest($user, $other)->exists() => self::STATUS_INTERESTED,
            default => null,
        };
    }

    /**
     * Guarda el interés y, si es mutuo y las dos personas pueden verse, crea la conexión y avisa a las dos. El interés se
     * guarda aunque no puedan, también si ya había una conexión sin efecto: no se dice ni se nota que haya un bloqueo, una
     * suspensión u otro grupo de edad.
     */
    public function connect(User $user, User $target): string
    {
        return DB::transaction(function () use ($user, $target) {
            [$user, $target] = $this->lockPair($user, $target);

            // Pudo desactivarlo mientras esperaba.
            if (! $user->profile->soulmates_enabled) {
                return self::STATUS_INTERESTED;
            }

            $reachable = $this->soulmateService->reachableFrom($user)->whereKey($target->id)->exists();

            if ($reachable && DB::table('connections')->where($this->pair($user, $target))->exists()) {
                return self::STATUS_CONNECTED;
            }

            DB::table('connection_interests')->insertOrIgnore([
                'user_id' => $user->id,
                'target_id' => $target->id,
                'created_at' => now(),
            ]);

            if (! $reachable || ! $this->interest($target, $user)->exists()) {
                return self::STATUS_INTERESTED;
            }

            $this->interest($user, $target)->delete();
            $this->interest($target, $user)->delete();
            DB::table('connections')->insert([...$this->pair($user, $target), 'created_at' => now()]);
            $user->notify(new ConnectedNotification($target));
            $target->notify(new ConnectedNotification($user));

            return self::STATUS_CONNECTED;
        }, 3);
    }

    /**
     * Retira el interés del usuario y, si había conexión, la rompe sin avisar. Las dos cosas van juntas porque la otra
     * persona pudo pulsar «Conectar» justo antes de que este la retirase.
     */
    public function disconnect(User $user, User $target): void
    {
        DB::transaction(function () use ($user, $target) {
            $this->lockPair($user, $target);
            $this->interest($user, $target)->delete();

            if (DB::table('connections')->where($this->pair($user, $target))->delete() === 0) {
                return;
            }

            $this->closeConversations(DB::table('conversations')->where($this->pair($user, $target)));

            // Pudo guardarlo mientras la conexión no tenía efecto: si se quedara, volverían a conectar sin que lo pidiese.
            $this->interest($target, $user)->delete();
            DB::table('connection_breaks')->upsert(
                ['user_id' => $user->id, 'target_id' => $target->id, 'created_at' => now()],
                ['user_id', 'target_id'],
                ['created_at'],
            );
            $this->connectedNotifications($user)->whereRaw("data::jsonb ->> 'connected_user_id' = ?", [$target->id])->delete();
            $this->connectedNotifications($target)->whereRaw("data::jsonb ->> 'connected_user_id' = ?", [$user->id])->delete();
        }, 3);
    }

    /**
     * Retira todos los intereses del usuario y rompe todas sus conexiones, sin avisar y como disconnect(). Quien llama tiene
     * bloqueada su fila de `users`: así no se cruza con un connect() a medias.
     */
    public function disconnectFromAll(User $user): void
    {
        DB::table('connection_interests')->where('user_id', $user->id)->delete();
        DB::table('connection_interests')
            ->where('target_id', $user->id)
            ->whereIn('user_id', $this->storedOf($user)->select('users.id'))
            ->delete();
        DB::table('connections')->where('user_a_id', $user->id)->orWhere('user_b_id', $user->id)->delete();
        $this->closeConversations(DB::table('conversations')
            ->where(fn (QueryBuilder $query) => $query->where('user_a_id', $user->id)->orWhere('user_b_id', $user->id)));
        $this->connectedNotifications($user)->delete();
        DB::table('notifications')
            ->where('type', ConnectedNotification::class)
            ->whereRaw("data::jsonb ->> 'connected_user_id' = ?", [$user->id])
            ->delete();
    }

    /**
     * Bloquea a las dos personas, siempre en el mismo orden, y las devuelve recién leídas: lo que una de las dos haga a la
     * vez (conectar, romper, bloquear, desactivarlo o borrar su cuenta) va antes o después, nunca en medio.
     *
     * @return array{User, User}
     *
     * @throws ModelNotFoundException si una de las dos cuentas se acaba de borrar.
     */
    public function lockPair(User $user, User $other): array
    {
        $users = User::query()->whereKey([$user->id, $other->id])->orderBy('id')->lockForUpdate()->with('profile')->get()->keyBy('id');

        return [$users->findOrFail($user->id), $users->findOrFail($other->id)];
    }

    /**
     * Las dos personas como se guardan en `connections` y `conversations`: primero el id menor.
     *
     * @return array{user_a_id: string, user_b_id: string}
     */
    public function pair(User $user, User $other): array
    {
        return ['user_a_id' => min($user->id, $other->id), 'user_b_id' => max($user->id, $other->id)];
    }

    /**
     * La conversación acaba con la conexión: si vuelven a conectar empieza otra, y esta se borra al pasar su plazo
     * (kudos.chat.closed_retention_days). La que dejó quien borró su cuenta no se toca: ya no depende de ninguna conexión.
     */
    private function closeConversations(QueryBuilder $conversations): void
    {
        $conversations->whereNotNull(['user_a_id', 'user_b_id'])->whereNull('closed_at')->update(['closed_at' => now()]);
    }

    private function interest(User $user, User $target): QueryBuilder
    {
        return DB::table('connection_interests')->where('user_id', $user->id)->where('target_id', $target->id);
    }

    private function connectedNotifications(User $recipient): QueryBuilder
    {
        return $recipient->notifications()->where('type', ConnectedNotification::class)->toBase();
    }
}
