<?php

use App\Http\Controllers\Admin\AdminCategoryController;
use App\Http\Controllers\Admin\AdminCommentController;
use App\Http\Controllers\Admin\AdminItemController;
use App\Http\Controllers\Admin\AdminListController;
use App\Http\Controllers\Admin\AdminProposalController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Models\Category;
use App\Models\Item;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\User;
use App\Models\UserList;
use Illuminate\Support\Facades\Route;

Route::prefix('categories')->group(function () {
    Route::post('/', [AdminCategoryController::class, 'store'])->can('create', Category::class);
    Route::put('/{category}', [AdminCategoryController::class, 'update'])->can('update', 'category');
    Route::delete('/{category}', [AdminCategoryController::class, 'destroy'])->can('delete', 'category');
});

Route::post('/items', [AdminItemController::class, 'store'])->can('create', Item::class);
Route::delete('/items/{item}', [AdminItemController::class, 'destroy'])->can('delete', 'item');

Route::prefix('admin')->group(function () {
    Route::prefix('items')->group(function () {
        Route::get('/', [AdminItemController::class, 'index'])->can('viewAny', Item::class);
        Route::put('/{item}', [AdminItemController::class, 'update'])->can('update', 'item');
        Route::patch('/{item}/moderate', [AdminItemController::class, 'moderate'])->can('update', 'item');
        Route::delete('/{item}/photos', [AdminItemController::class, 'discardPhoto'])->can('update', 'item');
    });

    Route::prefix('users')->middleware('can:manage,'.User::class)->group(function () {
        Route::get('/', [AdminUserController::class, 'index']);
        Route::get('/{user}', [AdminUserController::class, 'show']);
        Route::patch('/{user}/ban', [AdminUserController::class, 'ban']);
        Route::patch('/{user}/unban', [AdminUserController::class, 'unban']);
        Route::post('/{user}/sessions/revoke', [AdminUserController::class, 'revokeTokens']);
    });

    Route::prefix('proposals')->group(function () {
        Route::get('/', [AdminProposalController::class, 'index'])->can('reviewAny', Proposal::class);
        Route::patch('/{proposal}/review', [AdminProposalController::class, 'review'])->can('review', 'proposal');
    });

    Route::prefix('comments')->group(function () {
        Route::patch('/{comment}/hide', [AdminCommentController::class, 'hide'])->can('hide', 'comment');
        Route::patch('/{comment}/unhide', [AdminCommentController::class, 'unhide'])->can('unhide', 'comment');
    });

    // Cola de reportes.
    Route::prefix('reports')->middleware('can:manage,'.Report::class)->group(function () {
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
