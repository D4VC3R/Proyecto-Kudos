<?php

namespace App\Http\Controllers\Votes;

use App\Actions\Votes\CancelVoteImportAction;
use App\Actions\Votes\ConfirmVoteImportAction;
use App\Actions\Votes\CreateVoteImportAction;
use App\Actions\Votes\UpdateVoteImportAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Votes\ListVoteImportRowsRequest;
use App\Http\Requests\Votes\StoreVoteImportRequest;
use App\Http\Requests\Votes\UpdateVoteImportRequest;
use App\Http\Resources\Votes\VoteImportResource;
use App\Http\Resources\Votes\VoteImportRowResource;
use App\Models\VoteImport;
use App\Services\Votes\UnrecognizedColumnsException;
use App\Services\Votes\VoteFileReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Importación de valoraciones desde el archivo que exporta otro servicio. El archivo se lee durante la petición y no
 * se guarda; los títulos se buscan y los votos se guardan en segundo plano.
 */
class VoteImportController extends Controller
{
    private const LATEST = 10;

    public function __construct(
        private readonly VoteFileReader $reader,
        private readonly CreateVoteImportAction $createImport,
        private readonly UpdateVoteImportAction $updateImport,
        private readonly ConfirmVoteImportAction $confirmImport,
        private readonly CancelVoteImportAction $cancelImport,
    ) {}

    /**
     * GET /api/imports: las últimas importaciones propias, la más reciente primero (como mucho una está en curso).
     */
    public function index(Request $request): JsonResponse
    {
        $imports = $request->user()->voteImports()->latest()->orderByDesc('id')->limit(self::LATEST)->get();

        return $this->respondData(VoteImportResource::collection($imports));
    }

    /**
     * POST /api/imports: lee un CSV o el ZIP de Letterboxd y empieza a buscar sus títulos.
     * Si no reconoce las columnas responde 422 `columns_not_recognized` con ellas y unas filas de muestra: se vuelve a
     * enviar el archivo con las elegidas en `columns`.
     */
    public function store(StoreVoteImportRequest $request): JsonResponse
    {
        try {
            $file = $this->reader->read($request->file('file'), $request->columns());
        } catch (UnrecognizedColumnsException $e) {
            return $this->respondError('columns_not_recognized', $e->getMessage(), [
                'columns' => $e->columns,
                'sample' => $e->sample,
            ], 422);
        }

        $import = $this->createImport->execute($request->user(), $file);

        return $this->respondMutation('Estamos buscando tus títulos.', new VoteImportResource($import), status: 201);
    }

    /**
     * GET /api/imports/{voteImport}: progreso y resumen de una importación propia.
     */
    public function show(VoteImport $voteImport): JsonResponse
    {
        return $this->respondData(new VoteImportResource($voteImport));
    }

    /**
     * GET /api/imports/{voteImport}/rows: las filas en uno o varios estados (las dudosas, con sus candidatas), por
     * categoría y por título. Vacío cuando la importación ha terminado: las filas se borran.
     */
    public function rows(ListVoteImportRowsRequest $request, VoteImport $voteImport): JsonResponse
    {
        $rows = $voteImport->rows()
            ->whereIn('status', $request->validated('status'))
            ->filter($request->validated('category'), $request->validated('search'))
            ->orderBy('position')
            ->paginate($request->integer('per_page', 20));

        return $this->respondData(VoteImportRowResource::collection($rows->items()), $this->paginationMeta($rows));
    }

    /**
     * PATCH /api/imports/{voteImport}: cambia la escala de un archivo genérico, elige los títulos de las filas dudosas o
     * marca y desmarca las encontradas.
     */
    public function update(UpdateVoteImportRequest $request, VoteImport $voteImport): JsonResponse
    {
        $import = $this->updateImport->execute($voteImport, $request->validated());

        return $this->respondMutation('Cambios guardados.', new VoteImportResource($import));
    }

    /**
     * POST /api/imports/{voteImport}/confirm: guarda los votos de las filas encontradas. Las desmarcadas y las dudosas
     * sin elegir se quedan fuera y nunca cambia un voto que ya existe.
     */
    public function confirm(VoteImport $voteImport): JsonResponse
    {
        $import = $this->confirmImport->execute($voteImport);

        return $this->respondMutation('Estamos guardando tus valoraciones.', new VoteImportResource($import));
    }

    /**
     * DELETE /api/imports/{voteImport}: cancela una importación sin confirmar y borra sus filas.
     */
    public function destroy(VoteImport $voteImport): JsonResponse
    {
        $import = $this->cancelImport->execute($voteImport);

        return $this->respondMutation('Importación cancelada.', new VoteImportResource($import));
    }
}
