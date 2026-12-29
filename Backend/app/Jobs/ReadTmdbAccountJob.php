<?php

namespace App\Jobs;

use App\Catalog\Clients\TmdbClient;
use App\Catalog\Providers\AbstractTmdbProvider;
use App\Models\VoteImport;
use App\Models\VoteImportRow;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;
use Throwable;

/**
 * Lee las notas y las listas de pendientes de una cuenta de TMDB, retira el permiso y pasa los títulos a
 * MatchVoteImportJob. Trabaja por tramos, como él. El permiso solo existe aquí: va cifrado en la cola.
 */
class ReadTmdbAccountJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Las valoradas van primero: si un título está también en pendientes, cuenta la nota. */
    private const LISTS = [
        ['movie/rated', 'movie', 'peliculas'],
        ['tv/rated', 'tv', 'series'],
        ['movie/watchlist', 'movie', 'peliculas'],
        ['tv/watchlist', 'tv', 'series'],
    ];

    public int $tries = 5;

    public array $backoff = [30, 120, 300, 600];

    public int $timeout = 170;

    /**
     * @param  int  $list  Lista por la que sigue este tramo, y su página
     * @param  int  $read  Filas guardadas por los tramos anteriores
     */
    public function __construct(
        public string $voteImportId,
        public string $accountId,
        #[SensitiveParameter] private readonly string $accessToken,
        public int $list = 0,
        public int $page = 1,
        public int $read = 0,
    ) {}

    public function handle(TmdbClient $tmdb): void
    {
        // Un reintento repite el tramo entero: se descarta lo que guardó antes de fallar.
        VoteImportRow::query()->where('vote_import_id', $this->voteImportId)->where('position', '>', $this->read)->delete();

        $deadline = now()->addSeconds(MatchVoteImportJob::SLICE_SECONDS);

        do {
            if (! $this->readPage($tmdb)) {
                RevokeTmdbAccessJob::dispatch($this->accessToken);
                MatchVoteImportJob::dispatch($this->voteImportId);

                return;
            }
        } while (now()->lt($deadline));

        self::dispatch($this->voteImportId, $this->accountId, $this->accessToken, $this->list, $this->page, $this->read)
            ->delay(MatchVoteImportJob::PAUSE_SECONDS);
    }

    public function failed(?Throwable $e): void
    {
        RevokeTmdbAccessJob::dispatch($this->accessToken);
        VoteImport::query()->find($this->voteImportId)?->finish(VoteImport::STATUS_FAILED);
    }

    /** Guarda una página y avanza. Devuelve false si no queda nada que leer o la importación se ha cancelado. */
    private function readPage(TmdbClient $tmdb): bool
    {
        [$path, $mediaType, $category] = self::LISTS[$this->list];
        $payload = $tmdb->accountList($this->accessToken, $this->accountId, $path, $this->page)->throw()->json();

        $rows = collect($payload['results'])->mapWithKeys(fn (array $result) => ["{$mediaType}:{$result['id']}" => [
            'vote_import_id' => $this->voteImportId,
            'title' => Str::limit($result['title'] ?? $result['name'], 252),
            'category' => $category,
            'external_id' => "{$mediaType}:{$result['id']}",
            'rating' => $result['account_rating']['value'] ?? null,
            'match' => json_encode($this->match($result)),
            // Kudos no tiene títulos para adultos.
            'status' => ($result['adult'] ?? false) ? VoteImportRow::STATUS_NOT_FOUND : VoteImportRow::STATUS_PENDING,
        ]]);

        $maxRows = config('kudos.imports.max_rows');

        if (! $this->store($rows->all(), $maxRows)) {
            return false;
        }

        if ($this->page < $payload['total_pages']) {
            $this->page++;
        } else {
            $this->list++;
            $this->page = 1;
        }

        return $this->read < $maxRows && isset(self::LISTS[$this->list]);
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array{name: string, year: ?int, thumb: ?string}
     */
    private function match(array $result): array
    {
        $poster = $result['poster_path'] ?? null;

        return [
            'name' => $result['title'] ?? $result['name'],
            // TMDB devuelve una fecha vacía si no la sabe
            'year' => ((int) ($result['release_date'] ?? $result['first_air_date'] ?? null)) ?: null,
            'thumb' => $poster === null ? null : AbstractTmdbProvider::IMAGE_BASE_URL.'/'.AbstractTmdbProvider::POSTER_THUMB_SIZE.$poster,
        ];
    }

    /**
     * Bloquea la importación para no dejar filas en una que se cancela a la vez.
     *
     * @param  array<string, array<string, mixed>>  $rows  Por external_id
     */
    private function store(array $rows, int $maxRows): bool
    {
        return DB::transaction(function () use ($rows, $maxRows) {
            $import = VoteImport::query()->where('status', VoteImport::STATUS_MATCHING)->lockForUpdate()->find($this->voteImportId);

            if ($import === null) {
                return false;
            }

            $known = $import->rows()->whereIn('external_id', array_keys($rows))->pluck('external_id')->flip()->all();
            $new = array_slice(array_values(array_diff_key($rows, $known)), 0, $maxRows - $this->read);

            VoteImportRow::insert(array_map(fn (array $row) => $row + ['position' => ++$this->read], $new));
            $import->update(['summary' => ['total' => $this->read] + $import->summary]);

            return true;
        });
    }
}
