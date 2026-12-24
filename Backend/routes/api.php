<?php

use Illuminate\Support\Facades\Route;

// El orden de carga es el orden en que se comparan las rutas.
/**
 * ----------------
 * RUTAS PÚBLICAS
 * ----------------
 */
require __DIR__.'/api/public.php';

/**
 * -------------------------------------------
 * RUTAS AUTENTICADAS
 * -------------------------------------------
 * Requieren sesión y que el usuario no esté suspendido.
 */
Route::middleware(['auth:sanctum', 'not_banned'])->group(__DIR__.'/api/user.php');

/**
 * -----------------------------------------------
 * RUTAS DE ADMINISTRACIÓN (Panel de Control)
 * -----------------------------------------------
 * Protegidas por el middleware 'admin' que verifica el rol del usuario.
 */
Route::middleware(['auth:sanctum', 'not_banned', 'admin'])->group(__DIR__.'/api/admin.php');

// Registro, sesión y recuperación de la cuenta.
require __DIR__.'/api/auth.php';
