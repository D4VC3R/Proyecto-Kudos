<?php

use App\Http\Controllers\Admin\AdminItemController;
use App\Http\Controllers\Admin\AdminListController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Items\CategoryController;
use App\Http\Controllers\Items\ItemCommentController;
use App\Http\Controllers\Items\ItemController;
use App\Http\Controllers\Items\ProposalController;
use App\Models\UserList;
use Illuminate\Support\Facades\Route;

Route::prefix('categories')->group(function () {
    Route::post('/', [CategoryController::class, 'store']);
    Route::put('/{category}', [CategoryController::class, 'update']);
    Route::delete('/{category}', [CategoryController::class, 'destroy']);
});

// Crear items directos solo admin
Route::post('/items', [ItemController::class, 'store']);
Route::delete('/items/{item}', [ItemController::class, 'destroy']);

Route::prefix('admin')->group(function () {
    Route::prefix('items')->group(function () {
        Route::get('/', [AdminItemController::class, 'index']);
        Route::put('/{item}', [AdminItemController::class, 'update']);
        Route::patch('/{item}/moderate', [AdminItemController::class, 'moderate']);
    });

    Route::prefix('users')->group(function () {
        Route::get('/', [AdminUserController::class, 'index']);
        Route::get('/{user}', [AdminUserController::class, 'show']);
        Route::patch('/{user}/ban', [AdminUserController::class, 'ban']);
        Route::patch('/{user}/unban', [AdminUserController::class, 'unban']);
        Route::post('/{user}/sessions/revoke', [AdminUserController::class, 'revokeTokens']);
    });

    Route::prefix('proposals')->group(function () {
        Route::get('/', [ProposalController::class, 'adminIndex']);
        Route::patch('/{proposal}/review', [ProposalController::class, 'review']);
    });

    Route::prefix('comments')->group(function () {
        Route::patch('/{comment}/hide', [ItemCommentController::class, 'hide']);
        Route::patch('/{comment}/unhide', [ItemCommentController::class, 'unhide']);
    });

    // Cola de reportes.
    Route::prefix('reports')->group(function () {
        Route::get('/', [AdminReportController::class, 'index']);
        Route::post('/{report}/resolve', [AdminReportController::class, 'resolve'])->whereUuid('report');
    });

    // Listas editoriales: `update` impide editar por aquí las de los usuarios.
    Route::prefix('lists')->group(function () {
        Route::get('/', [AdminListController::class, 'index'])->can('viewAny', UserList::class);
        Route::post('/', [AdminListController::class, 'store'])->can('create', UserList::class);
        Route::middleware('can:update,list')->group(function () {
            Route::get('/{list}', [AdminListController::class, 'show']);
            Route::put('/{list}', [AdminListController::class, 'update']);
            Route::delete('/{list}', [AdminListController::class, 'destroy']);
            Route::post('/{list}/items', [AdminListController::class, 'addItem']);
            Route::put('/{list}/items/order', [AdminListController::class, 'reorder']);
            Route::delete('/{list}/items/{itemId}', [AdminListController::class, 'removeItem'])->whereUuid('itemId');
        });
    });
});
