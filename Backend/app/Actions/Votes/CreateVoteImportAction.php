<?php

namespace App\Actions\Votes;

use App\Data\ParsedVoteFile;
use App\Jobs\MatchVoteImportJob;
use App\Models\User;
use App\Models\VoteImport;
use App\Models\VoteImportRow;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Guarda las valoraciones leídas de un archivo y empieza a buscar sus títulos en segundo plano.
 */
class CreateVoteImportAction
{
    public const IN_PROGRESS_MESSAGE = 'Ya tienes una importación en curso. Termínala o cancélala antes de empezar otra.';

    private const INSERT_CHUNK = 500;

    public function execute(User $user, ParsedVoteFile $file): VoteImport
    {
        try {
            $import = DB::transaction(function () use ($user, $file) {
                $import = VoteImport::create([
                    'user_id' => $user->id,
                    'source' => $file->source,
                    'scale' => $file->scale,
                    'max_rating' => max(array_column($file->rows, 'rating')),
                    'summary' => ['total' => $file->total, 'episodes' => $file->episodes, 'invalid' => $file->invalid],
                ]);

                foreach (array_chunk($file->rows, self::INSERT_CHUNK) as $rows) {
                    VoteImportRow::insert(array_map(fn (array $row) => ['vote_import_id' => $import->id] + $row, $rows));
                }

                return $import;
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, self::IN_PROGRESS_MESSAGE);
        }

        MatchVoteImportJob::dispatch($import->id);

        return $import->refresh();
    }
}
