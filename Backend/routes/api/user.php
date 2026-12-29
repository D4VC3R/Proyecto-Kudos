<?php

use App\Http\Controllers\Account\DailyRewardController;
use App\Http\Controllers\Account\KudosController;
use App\Http\Controllers\Account\NotificationController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\PushSubscriptionController;
use App\Http\Controllers\Admin\AdminCommentController;
use App\Http\Controllers\Items\CatalogController;
use App\Http\Controllers\Items\CategoryController;
use App\Http\Controllers\Items\ItemCommentController;
use App\Http\Controllers\Items\ItemController;
use App\Http\Controllers\Items\OnboardingController;
use App\Http\Controllers\Items\ProposalController;
use App\Http\Controllers\Items\RecommendationController;
use App\Http\Controllers\Lists\ListLikeController;
use App\Http\Controllers\Lists\OwnListController;
use App\Http\Controllers\Social\ActivityController;
use App\Http\Controllers\Social\ComparisonController;
use App\Http\Controllers\Social\ConnectionController;
use App\Http\Controllers\Social\ConversationController;
use App\Http\Controllers\Social\FollowController;
use App\Http\Controllers\Social\ReportController;
use App\Http\Controllers\Social\SoulmateController;
use App\Http\Controllers\Social\UserBlockController;
use App\Http\Controllers\Votes\TmdbImportController;
use App\Http\Controllers\Votes\VoteController;
use App\Http\Controllers\Votes\VoteImportController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/categories/{category}/next-item', [CategoryController::class, 'nextItem']);

// Importación bajo demanda desde /buscar: límites con nombre en AppServiceProvider.
Route::prefix('catalog')->group(function () {
    Route::get('/search', [CatalogController::class, 'search'])->middleware('throttle:catalog-search');
    Route::post('/import', [CatalogController::class, 'import'])->middleware('throttle:catalog-import');
});

Route::prefix('profile')->whereUuid('user')->group(function () {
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
    Route::get('/kudos', [KudosController::class, 'index']);
    Route::get('/kudos/rewards', [KudosController::class, 'rewards']);
    Route::get('/comparison-link', [ComparisonController::class, 'link']);
    Route::post('/comparison-link', [ComparisonController::class, 'createLink']);
    Route::delete('/comparison-link', [ComparisonController::class, 'revokeLink']);
    Route::get('/blocks', [UserBlockController::class, 'index']);
    Route::post('/blocks/{user}', [UserBlockController::class, 'store'])->can('block', User::class);
    Route::delete('/blocks/{user}', [UserBlockController::class, 'destroy']);
    Route::get('/followers', [FollowController::class, 'followers']);
    Route::delete('/followers/{user}', [FollowController::class, 'removeFollower']);

    // Listas propias. Bajo /profile para no chocar con GET /lists/{slug}, que es pública.
    Route::prefix('lists')->whereUuid(['list', 'itemId'])->group(function () {
        Route::get('/', [OwnListController::class, 'index']);
        Route::post('/', [OwnListController::class, 'store']);
        Route::get('/liked', [ListLikeController::class, 'index']);
        Route::middleware('can:manage,list')->group(function () {
            Route::get('/{list}', [OwnListController::class, 'show']);
            Route::put('/{list}', [OwnListController::class, 'update']);
            Route::delete('/{list}', [OwnListController::class, 'destroy']);
            Route::post('/{list}/items', [OwnListController::class, 'addItem']);
            Route::put('/{list}/items/order', [OwnListController::class, 'reorder']);
            Route::patch('/{list}/items/{itemId}', [OwnListController::class, 'updateItemNote']);
            Route::delete('/{list}/items/{itemId}', [OwnListController::class, 'removeItem']);
        });
    });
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

// Avisos push en este dispositivo. Límite con nombre en AppServiceProvider.
Route::get('/push', [PushSubscriptionController::class, 'show']);
Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:push');
Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:push');

// Importación de valoraciones desde el archivo de otro servicio o una cuenta de TMDB: límite por usuario y día en
// AppServiceProvider.
Route::prefix('imports')->whereUuid('voteImport')->group(function () {
    Route::get('/', [VoteImportController::class, 'index']);
    Route::post('/', [VoteImportController::class, 'store'])->middleware('throttle:imports');
    Route::post('/tmdb', [TmdbImportController::class, 'store'])->middleware(['throttle:imports', 'throttle:account']);
    Route::post('/tmdb/complete', [TmdbImportController::class, 'complete'])->middleware('throttle:imports');
    Route::middleware('can:manage,voteImport')->group(function () {
        Route::get('/{voteImport}', [VoteImportController::class, 'show']);
        Route::get('/{voteImport}/rows', [VoteImportController::class, 'rows']);
        Route::patch('/{voteImport}', [VoteImportController::class, 'update']);
        Route::post('/{voteImport}/confirm', [VoteImportController::class, 'confirm']);
        Route::delete('/{voteImport}', [VoteImportController::class, 'destroy']);
    });
});

// "Me gusta" de listas.
Route::post('/lists/{list}/like', [ListLikeController::class, 'store'])->whereUuid('list')->can('like', 'list');
Route::delete('/lists/{list}/like', [ListLikeController::class, 'destroy'])->whereUuid('list')->can('like', 'list');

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
    Route::get('/{proposal}', [ProposalController::class, 'show'])->can('view', 'proposal');
    Route::put('/{proposal}', [ProposalController::class, 'update'])->can('update', 'proposal')->middleware('throttle:image-uploads');
    Route::delete('/{proposal}', [ProposalController::class, 'destroy'])->can('delete', 'proposal');
});

// Items accesibles a usuario autenticado
Route::prefix('items')->group(function () {
    Route::post('/{item}/comments', [ItemCommentController::class, 'store'])->can('interact', 'item');
    Route::get('/{item}/circle-ratings', [ItemController::class, 'circleRatings'])->can('view', 'item');
});

Route::put('/comments/{comment}', [ItemCommentController::class, 'update'])->can('update', 'comment');
// Solo la administración, pero fuera de su grupo: la ruta no lleva /admin y la policy responde con su propio mensaje.
Route::delete('/comments/{comment}', [AdminCommentController::class, 'destroy'])->can('delete', 'comment');

Route::prefix('votes')->group(function () {
    Route::post('/', [VoteController::class, 'store'])->middleware('throttle:votes');
    Route::get('/my-votes', [VoteController::class, 'myVotes']);
    Route::put('/{vote}', [VoteController::class, 'update'])->can('update', 'vote')->middleware('throttle:votes');
    Route::delete('/{vote}', [VoteController::class, 'destroy'])->can('delete', 'vote');
});
