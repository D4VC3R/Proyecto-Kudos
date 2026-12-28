<?php

use App\Http\Controllers\Items\CategoryController;
use App\Http\Controllers\Items\HomeController;
use App\Http\Controllers\Items\ItemCommentController;
use App\Http\Controllers\Items\ItemController;
use App\Http\Controllers\Items\PersonController;
use App\Http\Controllers\Items\WatchProviderController;
use App\Http\Controllers\Lists\ListController;
use App\Http\Controllers\Site\HealthController;
use App\Http\Controllers\Site\LegalInfoController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Social\ComparisonController;
use App\Http\Controllers\Social\PublicProfileController;
use App\Http\Controllers\Social\UserRankingController;
use Illuminate\Support\Facades\Route;

// Sitemap para los buscadores: no necesita sesión y se cachea en el servicio.
Route::get('/sitemap.xml', SitemapController::class);

// Salud completa (base de datos, Redis y cola) para la vigilancia externa: sin sesión y sin detalles en la respuesta.
Route::get('/health', HealthController::class);

// Sesión opcional: si la hay, los Resources y las policies conocen al usuario; si no, es un invitado.
Route::middleware('auth.optional')->group(function () {
    Route::prefix('categories')->group(function () {
        Route::get('/', [CategoryController::class, 'index']);
        Route::get('/{category}', [CategoryController::class, 'show']);
        Route::get('/{category}/ranking', [CategoryController::class, 'ranking']);
        Route::get('/{category}/ranking/curiosities', [CategoryController::class, 'curiosities']);
        Route::get('/{category}/filters', [CategoryController::class, 'filters']);
    });

    // Plataformas de vídeo del catálogo, para elegir las propias en los ajustes del perfil.
    Route::get('/watch-providers', WatchProviderController::class);

    Route::get('/items', [ItemController::class, 'index']);
    Route::get('/items/{item}', [ItemController::class, 'show'])->can('view', 'item');
    Route::get('/items/{item}/similar', [ItemController::class, 'similar'])->can('view', 'item');
    Route::get('/items/{item}/relations', [ItemController::class, 'relations'])->can('view', 'item');
    Route::get('/items/{item}/comments', [ItemCommentController::class, 'index'])->can('view', 'item');
    Route::get('/people/{slug}', [PersonController::class, 'show']);
    Route::get('/users/ranking', [UserRankingController::class, 'index']);
    Route::get('/users/ranking/curiosities', [UserRankingController::class, 'curiosities']);
    // Perfil público por nombre de usuario. Va después de /users/ranking ("ranking" además está reservado).
    Route::get('/users/{username}', [PublicProfileController::class, 'show'])->where('username', '[A-Za-z0-9_]{1,30}');

    // Portada y listas públicas por slug.
    Route::get('/home', [HomeController::class, 'index']);
    Route::get('/lists/{list:slug}', [ListController::class, 'show'])->can('view', 'list');

    // «Compara tus gustos»: con sesión compara las valoraciones, así que una cuenta suspendida no puede usarlo.
    Route::get('/comparisons/{code}', [ComparisonController::class, 'show'])->whereAlphaNumeric('code')->middleware('not_banned');

    // Datos de las páginas legales: correo de contacto legal.
    Route::get('/legal', LegalInfoController::class);
});
