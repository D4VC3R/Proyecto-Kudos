<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\UserList;
use App\Models\Vote;
use App\Services\ItemStatsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Amplía la base de datos actual al volumen de la auditoría de rendimiento: clona los ítems que ya hay hasta
 * 26.000 y añade usuarios, perfiles, votos, kudos, comentarios y listas sintéticos. Sirve para medir consultas
 * con un volumen realista (docs/backend/rendimiento.md). Solo en local y sin peticiones externas: los clones
 * reutilizan las imágenes y los atributos de los ítems reales. No va en DatabaseSeeder; se lanza a mano.
 */
class VolumeSeeder extends Seeder
{
    /** Volumen por defecto: el de la base kudos_perf de la auditoría (docs/auditorias/rendimiento.md §2). */
    public const DEFAULT_VOLUME = [
        // Ítems totales por categoría, contando los que ya hay (un 3 % de los clones queda inactivo).
        'items' => ['peliculas' => 12000, 'series' => 7000, 'videojuegos' => 5000, 'destinos' => 2000],
        'users' => 5000,
        'votes_per_user' => 45,
        'comments' => 20000,
        'lists' => 1000,
    ];

    /** Correo de los usuarios sintéticos: identifica los datos de la ampliación (y evita aplicarla dos veces). */
    public const EMAIL_PATTERN = 'perf%@example.test';

    /** Semilla de random() de PostgreSQL: con la misma base de partida, la ampliación sale con el mismo reparto. */
    private const RANDOM_SEED = 0.24;

    /**
     * Fracción de la cola que concentra los votos: la posición elegida sigue una exponencial de media
     * DECAY · N, así que el 10 % más popular de cada categoría se lleva unos dos tercios de los votos y algo
     * más de la mitad de los ítems se queda sin votos, como en kudos_perf.
     */
    private const DECAY = 0.1;

    /** Los comentarios se concentran algo más que los votos: unos 3.000 ítems comentados, como en kudos_perf. */
    private const COMMENT_DECAY = 0.07;

    /** Las listas eligen entre más ítems que los votos: el gusto personal se aleja más de lo popular. */
    private const LIST_DECAY = 0.3;

    private array $volume;

    public function __construct(array $volume = [])
    {
        $this->volume = array_replace(self::DEFAULT_VOLUME, $volume);
    }

    public function run(): void
    {
        // Datos falsos en volumen: nunca fuera de local, ni siquiera con db:seed --class=VolumeSeeder --force.
        if (! app()->isLocal()) {
            throw new RuntimeException('VolumeSeeder solo se ejecuta en local (APP_ENV=local): genera usuarios, votos y kudos falsos. Entorno actual: '.app()->environment().'.');
        }

        // Sin -e DB_DATABASE=… iría a la base de desarrollo, y la ampliación no se puede deshacer: siempre sobre una copia.
        if (DB::connection()->getDatabaseName() === 'kudos_db') {
            throw new RuntimeException('VolumeSeeder no amplía kudos_db, la base de desarrollo: amplía una copia (docs/backend/rendimiento.md §1).');
        }

        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('VolumeSeeder genera los datos con SQL de PostgreSQL.');
        }

        if (User::query()->where('email', 'like', self::EMAIL_PATTERN)->exists()) {
            $this->command->error('Esta base de datos ya está ampliada (hay usuarios '.self::EMAIL_PATTERN.'). Parte de una copia sin ampliar.');

            return;
        }

        if (! Item::query()->exists()) {
            $this->command->error('No hay ítems que clonar. Parte de una copia de la base de desarrollo con el catálogo importado.');

            return;
        }

        $this->command->info('Ampliando la base de datos '.DB::connection()->getDatabaseName().'…');

        DB::transaction(function () {
            DB::select('SELECT setseed(?)', [self::RANDOM_SEED]);

            $this->cloneItems();
            $this->createUsers();
            $this->createVotes();
            $this->createKudos();
            $this->refreshItemStats();
            $this->createComments();
            $this->createLists();
        });

        // Estadísticas del planificador al día, como en una base asentada. categories también: con cuatro filas,
        // autovacuum no la analiza nunca, el planificador supone unas 20 y GET /categories pasa el umbral del JIT
        // y tarda el doble. VACUUM no se puede ejecutar dentro de una transacción (la de los tests): ahí, ANALYZE.
        $command = DB::transactionLevel() === 0 ? 'VACUUM (ANALYZE)' : 'ANALYZE';
        foreach (['categories', 'items', 'users', 'profiles', 'votes', 'kudos_transactions', 'item_comments', 'lists', 'list_items'] as $table) {
            DB::statement("{$command} {$table}");
        }

        $this->command->info(sprintf(
            'Ampliación terminada: %d ítems, %d usuarios, %d votos, %d comentarios y %d listas.',
            Item::withTrashed()->count(), User::query()->count(), Vote::query()->count(),
            DB::table('item_comments')->count(), DB::table('lists')->count(),
        ));
    }

    /**
     * Clona los ítems de cada categoría, por turnos, hasta el total de la categoría. Cada clon conserva las
     * imágenes, los atributos y la descripción; cambian el nombre y el slug (con el sufijo del clon), la fecha
     * de estreno, la popularidad (con cola larga, hasta 500) y la fecha de alta (el último año).
     */
    private function cloneItems(): void
    {
        $categories = Category::query()->whereIn('slug', array_keys($this->volume['items']))->pluck('id', 'slug');

        foreach ($this->volume['items'] as $slug => $target) {
            $categoryId = $categories[$slug] ?? null;
            if ($categoryId === null) {
                $this->command->warn("No existe la categoría {$slug}: no se clonan sus ítems.");

                continue;
            }

            $existing = Item::query()->where('category_id', $categoryId)->count();
            $clones = $target - $existing;
            if ($existing === 0 || $clones <= 0) {
                if ($existing === 0) {
                    $this->command->warn("La categoría {$slug} no tiene ítems que clonar.");
                }

                continue;
            }

            DB::insert(<<<'SQL'
                INSERT INTO items (id, name, description, images, status, vote_avg, vote_count, creator_id, category_id,
                    created_at, updated_at, bayes_score, quality_score, slug, released_at, attributes, popularity,
                    description_source, description_url, last_synced_at)
                SELECT gen_random_uuid(), left(c.name || ' ' || c.n, 255), c.description, c.images,
                    CASE WHEN c.r_status < 0.03 THEN 'inactive' ELSE 'active' END, 0, 0, c.creator_id, c.category_id,
                    c.ts, c.ts, 0, c.quality_score, coalesce(c.slug, c.id::text) || '-p' || c.n,
                    CASE WHEN c.released_at IS NOT NULL
                        THEN date '1980-01-01' + floor(c.r_release * (current_date - date '1980-01-01'))::int END,
                    c.attributes, round((500 * power(c.r_popularity, 3))::numeric, 3), c.description_source,
                    c.description_url, c.last_synced_at
                FROM (
                    SELECT s.*, g.n, random() AS r_status, random() AS r_release, random() AS r_popularity,
                        (localtimestamp - random() * interval '365 days')::timestamp(0) AS ts
                    FROM generate_series(1, ?) AS g(n)
                    JOIN (
                        SELECT i.*, row_number() OVER (ORDER BY i.created_at, i.slug) - 1 AS k, count(*) OVER () AS total
                        FROM items i
                        WHERE i.category_id = ? AND i.deleted_at IS NULL
                    ) s ON s.k = (g.n - 1) % s.total
                    ORDER BY g.n
                ) c
                SQL, [$clones, $categoryId]);
        }
    }

    /** Usuarios sintéticos (perfN@example.test, con una contraseña inservible) y su perfil, un 60 % público. */
    private function createUsers(): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO users (id, name, email, email_verified_at, password, total_kudos, created_at, updated_at,
                privacy_accepted_at, username)
            SELECT gen_random_uuid(), 'Usuario ' || s.n, 'perf' || s.n || '@example.test', s.ts, ?, 0, s.ts, s.ts,
                s.ts, 'perf_' || s.n
            FROM (
                SELECT g.n, (localtimestamp - random() * interval '365 days')::timestamp(0) AS ts
                FROM generate_series(1, ?) AS g(n)
                ORDER BY g.n
            ) s
            SQL, [Hash::make(Str::random(40)), $this->volume['users']]);

        $interests = json_encode(array_slice(array_keys($this->volume['items']), 0, 2));

        DB::insert(<<<'SQL'
            INSERT INTO profiles (id, user_id, biography, interests, is_public, created_at, updated_at)
            SELECT gen_random_uuid(), u.id, 'Perfil de prueba', ?::jsonb, random() < 0.6, u.created_at, u.created_at
            FROM (SELECT id, created_at FROM users WHERE email LIKE ? ORDER BY username) u
            SQL, [$interests, self::EMAIL_PATTERN]);

        // Posición de cada ítem activo en una cola de popularidad común a todas las categorías: se ordena por el
        // percentil dentro de su categoría, así ninguna categoría acapara la cabeza de la cola.
        DB::statement('DROP TABLE IF EXISTS volume_ranked_items');
        DB::statement(<<<'SQL'
            CREATE TEMPORARY TABLE volume_ranked_items ON COMMIT DROP AS
            SELECT r.id, row_number() OVER (ORDER BY r.pct, r.tiebreak) - 1 AS pos
            FROM (
                SELECT i.id, percent_rank() OVER (PARTITION BY i.category_id ORDER BY i.popularity DESC, i.slug) AS pct,
                    random() AS tiebreak
                FROM items i
                WHERE i.status = 'active' AND i.deleted_at IS NULL
            ) r
            SQL);
        DB::statement('CREATE UNIQUE INDEX ON volume_ranked_items (pos)');
    }

    /**
     * Votos de los usuarios sintéticos, sesgados hacia los ítems populares: un 85 % con nota (de 0 a 10), un
     * 10 % "lo quiero" y un 5 % "no me interesa". Las elecciones repetidas se descartan, así que cada usuario
     * queda con algo menos de votes_per_user.
     */
    private function createVotes(): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO votes (id, type, score, user_id, item_id, created_at, updated_at)
            SELECT gen_random_uuid(),
                CASE WHEN p.r_type < 0.85 THEN ? WHEN p.r_type < 0.95 THEN ? ELSE ? END,
                CASE WHEN p.r_type < 0.85 THEN round(p.r_score * 10) END,
                p.user_id, r.id, p.ts, p.ts
            FROM (
                SELECT u.id AS user_id, random() AS r_type, random() AS r_score,
                    least(floor(-ln(1 - random()) * t.total * ?)::bigint, t.total - 1) AS pos,
                    (u.created_at + random() * (localtimestamp - u.created_at))::timestamp(0) AS ts
                FROM (SELECT id, username, created_at FROM users WHERE email LIKE ? ORDER BY username) u
                CROSS JOIN generate_series(1, ?) AS g(n)
                CROSS JOIN (SELECT count(*) AS total FROM volume_ranked_items) t
                ORDER BY u.username, g.n
            ) p
            JOIN volume_ranked_items r ON r.pos = p.pos
            ON CONFLICT (user_id, item_id) DO NOTHING
            SQL, [
            Vote::TYPE_VOTE, Vote::TYPE_WANT, Vote::TYPE_NOT_INTERESTED,
            self::DECAY, self::EMAIL_PATTERN, $this->volume['votes_per_user'],
        ]);
    }

    /** Un movimiento de kudos por cada voto con nota, con la clave de KudosService, y el total de cada usuario. */
    private function createKudos(): void
    {
        $reason = (string) config('kudos.reasons.vote_first_time_item');

        DB::insert(<<<'SQL'
            INSERT INTO kudos_transactions (id, user_id, kudos_amount, reason, action_key, reference_type,
                reference_id, created_at, updated_at)
            SELECT gen_random_uuid(), v.user_id, ?, ?, ? || ':' || v.user_id || ':' || v.item_id, ?, v.item_id,
                v.created_at, v.created_at
            FROM votes v
            JOIN users u ON u.id = v.user_id
            WHERE u.email LIKE ? AND v.type = ?
            SQL, [
            (int) config('kudos.voting.reward'), $reason, $reason, (new Item)->getMorphClass(),
            self::EMAIL_PATTERN, Vote::TYPE_VOTE,
        ]);

        DB::update(<<<'SQL'
            UPDATE users u SET total_kudos = u.total_kudos + k.total
            FROM (
                SELECT kt.user_id, sum(kt.kudos_amount) AS total
                FROM kudos_transactions kt
                JOIN users su ON su.id = kt.user_id
                WHERE su.email LIKE ?
                GROUP BY kt.user_id
            ) k
            WHERE u.id = k.user_id
            SQL, [self::EMAIL_PATTERN]);
    }

    /** vote_count, vote_avg y bayes_score como ItemStatsService::recalculate(), para todos los ítems votados. */
    private function refreshItemStats(): void
    {
        DB::update(<<<'SQL'
            UPDATE items i SET vote_count = s.vote_count, vote_avg = round(s.vote_avg, 2)
            FROM (
                SELECT item_id, count(*) AS vote_count, avg(score) AS vote_avg
                FROM votes
                WHERE type = ?
                GROUP BY item_id
            ) s
            WHERE i.id = s.item_id
            SQL, [Vote::TYPE_VOTE]);

        $stats = app(ItemStatsService::class);
        $means = Category::query()->pluck('id')->mapWithKeys(fn ($id) => [$id => $stats->refreshCategoryMean($id)]);

        // La fórmula sale del servicio, no de SQL: un cambio en bayesScore() se refleja aquí sin tocar el seeder.
        Item::withTrashed()
            ->where('vote_count', '>', 0)
            ->select(['id', 'category_id', 'vote_count', 'vote_avg'])
            ->orderBy('id')
            ->chunk(1000, function ($items) use ($stats, $means) {
                $bindings = [];
                foreach ($items as $item) {
                    $mean = $means[$item->category_id] ?? (float) config('kudos.ranking.category_mean_fallback');
                    array_push($bindings, $item->id, $stats->bayesScore((int) $item->vote_count, (float) $item->vote_avg, $mean));
                }

                $values = implode(', ', array_fill(0, count($items), '(?::uuid, ?::double precision)'));
                DB::update("UPDATE items i SET bayes_score = v.score FROM (VALUES {$values}) AS v(id, score) WHERE i.id = v.id", $bindings);
            });
    }

    /** Comentarios sueltos (sin reseña ni respuestas) de usuarios sintéticos sobre los ítems más votados. */
    private function createComments(): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO item_comments (id, item_id, user_id, content, is_hidden, created_at, updated_at)
            SELECT gen_random_uuid(), i.id, a.id, 'Comentario de prueba número ' || p.n, false, p.ts, p.ts
            FROM (
                SELECT g.n,
                    least(floor(-ln(1 - random()) * t.items * ?)::bigint, t.items - 1) AS item_pos,
                    floor(random() * t.authors)::bigint AS author_pos,
                    (localtimestamp - random() * interval '200 days')::timestamp(0) AS ts
                FROM generate_series(1, ?) AS g(n)
                CROSS JOIN (
                    SELECT (SELECT count(*) FROM items WHERE status = 'active' AND deleted_at IS NULL AND vote_count > 0) AS items,
                        (SELECT count(*) FROM users WHERE email LIKE ?) AS authors
                ) t
                ORDER BY g.n
            ) p
            JOIN (
                SELECT id, row_number() OVER (ORDER BY vote_count DESC, popularity DESC, slug) - 1 AS pos
                FROM items
                WHERE status = 'active' AND deleted_at IS NULL AND vote_count > 0
            ) i ON i.pos = p.item_pos
            JOIN (
                SELECT id, row_number() OVER (ORDER BY username) - 1 AS pos FROM users WHERE email LIKE ?
            ) a ON a.pos = p.author_pos
            SQL, [self::COMMENT_DECAY, $this->volume['comments'], self::EMAIL_PATTERN, self::EMAIL_PATTERN]);
    }

    /**
     * Listas de usuarios sintéticos distintos (un 60 % públicas y un 30 % ordenadas) con 10 a 30 ítems activos,
     * la portada en el primero y items_count al día.
     */
    private function createLists(): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO lists (id, user_id, title, slug, description, visibility, is_ranked, is_editorial, items_count,
                likes_count, created_at, updated_at)
            SELECT gen_random_uuid(), o.id, 'Lista de prueba ' || o.n, 'lista-perf-' || o.n, 'Descripción de prueba',
                CASE WHEN o.r_visibility < 0.6 THEN ? ELSE ? END, o.r_ranked < 0.3, false, 0, 0, o.ts, o.ts
            FROM (
                SELECT u.id, row_number() OVER (ORDER BY u.pick) AS n, random() AS r_visibility, random() AS r_ranked,
                    (u.created_at + random() * (localtimestamp - u.created_at))::timestamp(0) AS ts
                FROM (
                    SELECT id, created_at, random() AS pick FROM users WHERE email LIKE ? ORDER BY username
                ) u
                ORDER BY u.pick
                LIMIT ?
            ) o
            SQL, [UserList::VISIBILITY_PUBLIC, UserList::VISIBILITY_PRIVATE, self::EMAIL_PATTERN, $this->volume['lists']]);

        DB::insert(<<<'SQL'
            INSERT INTO list_items (id, list_id, item_id, position, created_at, updated_at)
            SELECT gen_random_uuid(), p.list_id, r.id, p.n, p.created_at, p.created_at
            FROM (
                SELECT l.id AS list_id, l.created_at, g.n,
                    least(floor(-ln(1 - random()) * t.total * ?)::bigint, t.total - 1) AS pos
                FROM (
                    SELECT l.id, l.slug, l.created_at, 10 + floor(random() * 21)::int AS size
                    FROM lists l
                    WHERE l.slug LIKE 'lista-perf-%'
                    ORDER BY l.slug
                ) l
                CROSS JOIN LATERAL generate_series(1, l.size) AS g(n)
                CROSS JOIN (SELECT count(*) AS total FROM volume_ranked_items) t
                ORDER BY l.slug, g.n
            ) p
            JOIN volume_ranked_items r ON r.pos = p.pos
            ON CONFLICT (list_id, item_id) DO NOTHING
            SQL, [self::LIST_DECAY]);

        // Las elecciones repetidas dejan huecos: se numeran de nuevo desde 1, como las guarda la aplicación.
        DB::update(<<<'SQL'
            UPDATE list_items li SET position = s.position
            FROM (
                SELECT li.id, row_number() OVER (PARTITION BY li.list_id ORDER BY li.position) AS position
                FROM list_items li
                JOIN lists l ON l.id = li.list_id
                WHERE l.slug LIKE 'lista-perf-%'
            ) s
            WHERE li.id = s.id
            SQL);

        DB::update(<<<'SQL'
            UPDATE lists l SET items_count = s.items_count, cover_item_id = s.cover_item_id
            FROM (
                SELECT list_id, count(*) AS items_count, (array_agg(item_id ORDER BY position))[1] AS cover_item_id
                FROM list_items
                GROUP BY list_id
            ) s
            WHERE l.id = s.list_id AND l.slug LIKE 'lista-perf-%'
            SQL);
    }
}
