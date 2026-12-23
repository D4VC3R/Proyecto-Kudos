<?php

use App\Http\Controllers\Admin\AdminItemController;
use App\Http\Controllers\Admin\AdminListController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Catalog\CatalogController;
use App\Http\Controllers\Category\CategoryController;
use App\Http\Controllers\Chat\ConversationController;
use App\Http\Controllers\Comparison\ComparisonController;
use App\Http\Controllers\Connection\ConnectionController;
use App\Http\Controllers\Follow\ActivityController;
use App\Http\Controllers\Follow\FollowController;
use App\Http\Controllers\Health\HealthController;
use App\Http\Controllers\Home\HomeController;
use App\Http\Controllers\Import\TmdbImportController;
use App\Http\Controllers\Import\VoteImportController;
use App\Http\Controllers\Item\ItemCommentController;
use App\Http\Controllers\Item\ItemController;
use App\Http\Controllers\Legal\LegalInfoController;
use App\Http\Controllers\Lists\ListController;
use App\Http\Controllers\Lists\ListLikeController;
use App\Http\Controllers\Lists\OwnListController;
use App\Http\Controllers\Notification\NotificationController;
use App\Http\Controllers\Onboarding\OnboardingController;
use App\Http\Controllers\Proposal\ProposalController;
use App\Http\Controllers\Recommendation\RecommendationController;
use App\Http\Controllers\Report\ReportController;
use App\Http\Controllers\Seo\SitemapController;
use App\Http\Controllers\Soulmate\SoulmateController;
use App\Http\Controllers\User\DailyRewardController;
use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\User\PublicProfileController;
use App\Http\Controllers\User\UserBlockController;
use App\Http\Controllers\User\UserRankingController;
use App\Http\Controllers\Vote\VoteController;
use Illuminate\Support\Facades\Route;

/**
 * ----------------
 * RUTAS PÚBLICAS
 * ----------------
 */
// Sitemap para los buscadores: no necesita sesión y se cachea en el servicio.
Route::get('/sitemap.xml', SitemapController::class);

// Salud completa (base de datos, Redis y cola) para la vigilancia externa: sin sesión y sin detalles en la respuesta.
Route::get('/health', HealthController::class);

// Sesión opcional: con token, los Resources y las policies conocen al usuario; sin él, es un invitado.
Route::middleware('auth.optional')->group(function () {
    Route::prefix('categories')->group(function () {
        Route::get('/', [CategoryController::class, 'index']);
        Route::get('/{category}', [CategoryController::class, 'show']);
        Route::get('/{category}/ranking', [CategoryController::class, 'ranking']);
        Route::get('/{category}/filters', [CategoryController::class, 'filters']);
    });

    Route::get('/items', [ItemController::class, 'index']);
    Route::get('/items/{item}', [ItemController::class, 'show']);
    Route::get('/items/{item}/similar', [ItemController::class, 'similar']);
    Route::get('/items/{item}/comments', [ItemCommentController::class, 'index']);
    Route::get('/users/ranking', [UserRankingController::class, 'index']);
    // Perfil público por nombre de usuario. Va después de /users/ranking ("ranking" además está reservado).
    Route::get('/users/{username}', [PublicProfileController::class, 'show'])->where('username', '[A-Za-z0-9_]{1,30}');

    // Portada y listas públicas por slug.
    Route::get('/home', [HomeController::class, 'index']);
    Route::get('/lists/{list:slug}', [ListController::class, 'show']);

    // «Compara tus gustos»: con sesión compara las valoraciones, así que una cuenta suspendida no puede usarlo.
    Route::get('/comparisons/{code}', [ComparisonController::class, 'show'])->whereAlphaNumeric('code')->middleware('not_banned');

    // Datos de las páginas legales: correo de contacto legal.
    Route::get('/legal', LegalInfoController::class);
});

/**
 * -------------------------------------------
 * RUTAS AUTENTICADAS
 * -------------------------------------------
 * Requieren sesión y que el usuario no esté baneado.
 */
Route::middleware(['auth:sanctum', 'not_banned'])->group(function () {
    Route::get('/categories/{category}/next-item', [CategoryController::class, 'nextItem']);

    // Importación bajo demanda desde /buscar: límites con nombre en AppServiceProvider.
    Route::prefix('catalog')->group(function () {
        Route::get('/search', [CatalogController::class, 'search'])->middleware('throttle:catalog-search');
        Route::post('/import', [CatalogController::class, 'import'])->middleware('throttle:catalog-import');
    });

    Route::prefix('profile')->group(function () {
        Route::get('/minimal', [ProfileController::class, 'minimal']);
        Route::get('/statistics', [ProfileController::class, 'statistics']);
        Route::get('/dna', [ProfileController::class, 'dna']);
        Route::get('/', [ProfileController::class, 'show']);
        // Puede traer un avatar que se procesa durante la petición. Límite compartido en AppServiceProvider.
        Route::put('/', [ProfileController::class, 'update'])->middleware('throttle:image-uploads');
        // Exportación de datos y borrado de la cuenta (RGPD), y código de recuperación. Límite compartido en
        // AppServiceProvider.
        Route::get('/export', [ProfileController::class, 'export'])->middleware('throttle:account');
        Route::delete('/', [ProfileController::class, 'destroy'])->middleware('throttle:account');
        Route::post('/recovery-code', [ProfileController::class, 'recoveryCode'])->middleware('throttle:account');
        Route::post('/daily-claim', [DailyRewardController::class, 'claim']);
        Route::get('/comparison-link', [ComparisonController::class, 'link']);
        Route::post('/comparison-link', [ComparisonController::class, 'createLink']);
        Route::delete('/comparison-link', [ComparisonController::class, 'revokeLink']);
        Route::get('/blocks', [UserBlockController::class, 'index']);
        Route::post('/blocks/{user}', [UserBlockController::class, 'store'])->whereUuid('user');
        Route::delete('/blocks/{user}', [UserBlockController::class, 'destroy'])->whereUuid('user');
        Route::get('/followers', [FollowController::class, 'followers']);
        Route::delete('/followers/{user}', [FollowController::class, 'removeFollower'])->whereUuid('user');
    });

    // Seguir perfiles públicos y ver lo que hacen.
    Route::post('/follows/{user}', [FollowController::class, 'store'])->whereUuid('user');
    Route::delete('/follows/{user}', [FollowController::class, 'destroy'])->whereUuid('user');
    Route::get('/activity', [ActivityController::class, 'index']);
    Route::get('/activity/suggestions', [ActivityController::class, 'suggestions']);

    // «Almas gemelas». Se activa con soulmates_enabled en PUT /profile.
    Route::get('/soulmates', [SoulmateController::class, 'index']);
    Route::post('/soulmates/{user}/dismiss', [SoulmateController::class, 'dismiss'])->whereUuid('user');
    Route::get('/connections', [ConnectionController::class, 'index']);
    Route::get('/connections/{partner}/watch-together', [ConnectionController::class, 'watchTogether'])->whereUuid('partner');
    Route::post('/connections/{user}', [ConnectionController::class, 'store'])->whereUuid('user')->middleware('throttle:connections');
    Route::delete('/connections/{user}', [ConnectionController::class, 'destroy'])->whereUuid('user');
    Route::post('/comparisons/{code}/connection', [ConnectionController::class, 'storeFromComparison'])->whereAlphaNumeric('code')->middleware('throttle:connections');
    Route::delete('/comparisons/{code}/connection', [ConnectionController::class, 'destroyFromComparison'])->whereAlphaNumeric('code');

    // Chat entre conexiones: {partner} es la otra persona o, si borró su cuenta, la conversación.
    Route::prefix('conversations')->whereUuid(['partner', 'message', 'conversation'])->group(function () {
        Route::get('/', [ConversationController::class, 'index']);
        Route::get('/unread-count', [ConversationController::class, 'unreadCount']);
        Route::get('/{partner}/messages', [ConversationController::class, 'messages']);
        Route::get('/{partner}/matches', [ConversationController::class, 'matches']);
        Route::post('/{partner}/messages', [ConversationController::class, 'store'])->middleware('throttle:messages');
        Route::delete('/{partner}/messages/{message}', [ConversationController::class, 'destroy']);
        Route::post('/{partner}/read', [ConversationController::class, 'read']);
        Route::delete('/{conversation}', [ConversationController::class, 'destroyConversation']);
    });

    // Notificaciones dentro de la app: solo canal database, sin correo.
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::post('/read-all', [NotificationController::class, 'readAll']);
        Route::post('/{id}/read', [NotificationController::class, 'read'])->whereUuid('id');
    });

    // Listas propias. Bajo /profile para no chocar con GET /lists/{slug}, que es pública.
    Route::prefix('profile/lists')->group(function () {
        Route::get('/', [OwnListController::class, 'index']);
        Route::post('/', [OwnListController::class, 'store']);
        Route::get('/{list}', [OwnListController::class, 'show'])->whereUuid('list');
        Route::put('/{list}', [OwnListController::class, 'update'])->whereUuid('list');
        Route::delete('/{list}', [OwnListController::class, 'destroy'])->whereUuid('list');
        Route::post('/{list}/items', [OwnListController::class, 'addItem'])->whereUuid('list');
        Route::put('/{list}/items/order', [OwnListController::class, 'reorder'])->whereUuid('list');
        Route::patch('/{list}/items/{itemId}', [OwnListController::class, 'updateItemNote'])->whereUuid(['list', 'itemId']);
        Route::delete('/{list}/items/{itemId}', [OwnListController::class, 'removeItem'])->whereUuid(['list', 'itemId']);
    });

    // Importación de valoraciones desde el archivo de otro servicio o una cuenta de TMDB: límite por usuario y día en
    // AppServiceProvider.
    Route::prefix('imports')->group(function () {
        Route::get('/', [VoteImportController::class, 'index']);
        Route::post('/', [VoteImportController::class, 'store'])->middleware('throttle:imports');
        Route::post('/tmdb', [TmdbImportController::class, 'store'])->middleware(['throttle:imports', 'throttle:account']);
        Route::post('/tmdb/complete', [TmdbImportController::class, 'complete'])->middleware('throttle:imports');
        Route::get('/{voteImport}', [VoteImportController::class, 'show'])->whereUuid('voteImport');
        Route::get('/{voteImport}/rows', [VoteImportController::class, 'rows'])->whereUuid('voteImport');
        Route::patch('/{voteImport}', [VoteImportController::class, 'update'])->whereUuid('voteImport');
        Route::post('/{voteImport}/confirm', [VoteImportController::class, 'confirm'])->whereUuid('voteImport');
        Route::delete('/{voteImport}', [VoteImportController::class, 'destroy'])->whereUuid('voteImport');
    });

    // "Me gusta" de listas.
    Route::post('/lists/{list}/like', [ListLikeController::class, 'store'])->whereUuid('list');
    Route::delete('/lists/{list}/like', [ListLikeController::class, 'destroy'])->whereUuid('list');

    // Reportes de contenido (DSA): límite por usuario y hora en AppServiceProvider.
    Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:reports');

    // Onboarding: ítems populares de las categorías elegidas para el speed-rating.
    Route::get('/onboarding/items', [OnboardingController::class, 'items']);

    // Recomendaciones por contenido: "Porque te gustó X", "Porque quieres ver X" o populares de sus intereses.
    Route::get('/recommendations', [RecommendationController::class, 'index']);

    // Proposals de usuario
    Route::prefix('proposals')->group(function () {
        Route::post('/', [ProposalController::class, 'store'])->middleware('throttle:image-uploads');
        Route::get('/my-proposals', [ProposalController::class, 'myProposals']);
        Route::get('/{proposal}', [ProposalController::class, 'show']);
        Route::put('/{proposal}', [ProposalController::class, 'update']);
        Route::delete('/{proposal}', [ProposalController::class, 'destroy']);
    });

    // Items accesibles a usuario autenticado
    Route::prefix('items')->group(function () {
        Route::post('/{item}/comments', [ItemCommentController::class, 'store']);
        Route::get('/{item}/circle-ratings', [ItemController::class, 'circleRatings']);
    });

    Route::put('/comments/{comment}', [ItemCommentController::class, 'update']);
    Route::delete('/comments/{comment}', [ItemCommentController::class, 'destroy']);

    Route::prefix('votes')->group(function () {
        Route::post('/', [VoteController::class, 'store']);
        Route::get('/my-votes', [VoteController::class, 'myVotes']);
        Route::put('/{vote}', [VoteController::class, 'update']);
        Route::delete('/{vote}', [VoteController::class, 'destroy']);
    });
});

/**
 * -----------------------------------------------
 * RUTAS DE ADMINISTRACIÓN (Panel de Control)
 * -----------------------------------------------
 * Protegidas por el middleware 'admin' que verifica el rol del usuario.
 */
Route::middleware(['auth:sanctum', 'not_banned', 'admin'])->group(function () {
    Route::prefix('categories')->group(function () {
        Route::post('/', [CategoryController::class, 'store']);
        Route::put('/{category}', [CategoryController::class, 'update']);
        Route::delete('/{category}', [CategoryController::class, 'destroy']);
    });

    // Crear items directos solo admin
    Route::post('/items', [ItemController::class, 'store']);
    Route::delete('/items/{item}', [ItemController::class, 'destroy']);

    Route::prefix('admin/items')->group(function () {
        Route::get('/', [AdminItemController::class, 'index']);
        Route::put('/{item}', [AdminItemController::class, 'update']);
        Route::patch('/{item}/moderate', [AdminItemController::class, 'moderate']);
    });

    Route::prefix('admin/users')->group(function () {
        Route::get('/', [AdminUserController::class, 'index']);
        Route::get('/{user}', [AdminUserController::class, 'show']);
        Route::patch('/{user}/ban', [AdminUserController::class, 'ban']);
        Route::patch('/{user}/unban', [AdminUserController::class, 'unban']);
        Route::post('/{user}/sessions/revoke', [AdminUserController::class, 'revokeTokens']);
    });

    Route::prefix('admin/proposals')->group(function () {
        Route::get('/', [ProposalController::class, 'adminIndex']);
        Route::get('/pending', [ProposalController::class, 'pending']);
        Route::patch('/{proposal}/review', [ProposalController::class, 'review']);
    });

    Route::prefix('admin/comments')->group(function () {
        Route::patch('/{comment}/hide', [ItemCommentController::class, 'hide']);
        Route::patch('/{comment}/unhide', [ItemCommentController::class, 'unhide']);
    });

    // Cola de reportes.
    Route::prefix('admin/reports')->group(function () {
        Route::get('/', [AdminReportController::class, 'index']);
        Route::post('/{report}/resolve', [AdminReportController::class, 'resolve'])->whereUuid('report');
    });

    // Listas editoriales.
    Route::prefix('admin/lists')->group(function () {
        Route::get('/', [AdminListController::class, 'index']);
        Route::post('/', [AdminListController::class, 'store']);
        Route::get('/{list}', [AdminListController::class, 'show']);
        Route::put('/{list}', [AdminListController::class, 'update']);
        Route::delete('/{list}', [AdminListController::class, 'destroy']);
        Route::post('/{list}/items', [AdminListController::class, 'addItem']);
        Route::put('/{list}/items/order', [AdminListController::class, 'reorder']);
        Route::delete('/{list}/items/{itemId}', [AdminListController::class, 'removeItem'])->whereUuid('itemId');
    });
});

require __DIR__.'/auth.php';
