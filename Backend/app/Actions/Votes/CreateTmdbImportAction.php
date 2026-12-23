<?php

namespace App\Actions\Votes;

use App\Catalog\Clients\TmdbClient;
use App\Catalog\Concerns\CallsProvidersOnDemand;
use App\Catalog\Exceptions\CatalogUnavailableException;
use App\Jobs\ReadTmdbAccountJob;
use App\Jobs\RevokeTmdbAccessJob;
use App\Models\User;
use App\Models\VoteImport;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;
use Throwable;

/**
 * Empieza una importación desde una cuenta de TMDB en dos pasos: pedir el permiso y, cuando la persona vuelve de
 * concederlo, cambiarlo por el de lectura y leer sus listas en segundo plano.
 */
class CreateTmdbImportAction
{
    use CallsProvidersOnDemand;

    public function __construct(private readonly TmdbClient $tmdb) {}

    /**
     * @return string El request token, todavía sin aprobar
     *
     * @throws CatalogUnavailableException
     */
    public function requestToken(User $user): string
    {
        $this->ensureNoneInProgress($user);

        return $this->callProvider(fn () => $this->tmdb->createRequestToken(config('app.frontend_url').'/importar/tmdb'));
    }

    /**
     * @return VoteImport|null null si la persona no ha aprobado el permiso
     *
     * @throws CatalogUnavailableException
     */
    public function execute(User $user, #[SensitiveParameter] string $requestToken): ?VoteImport
    {
        $this->ensureNoneInProgress($user);

        $access = $this->callProvider(fn () => $this->tmdb->createAccessToken($requestToken));

        if ($access === null) {
            return null;
        }

        try {
            $import = DB::transaction(fn () => VoteImport::create([
                'user_id' => $user->id,
                'source' => VoteImport::SOURCE_TMDB,
                'scale' => 10,
                'max_rating' => 10,
                'summary' => ['total' => 0, 'episodes' => 0, 'invalid' => 0],
            ]));
            ReadTmdbAccountJob::dispatch($import->id, $access['account_id'], $access['access_token']);
        } catch (Throwable $e) {
            RevokeTmdbAccessJob::dispatch($access['access_token']);

            throw_unless($e instanceof UniqueConstraintViolationException, $e);
            abort(409, CreateVoteImportAction::IN_PROGRESS_MESSAGE);
        }

        return $import->refresh();
    }

    private function ensureNoneInProgress(User $user): void
    {
        abort_if($user->voteImports()->whereIn('status', VoteImport::ACTIVE_STATUSES)->exists(), 409, CreateVoteImportAction::IN_PROGRESS_MESSAGE);
    }
}
