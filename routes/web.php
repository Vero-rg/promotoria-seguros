<?php

use App\Http\Controllers\AgentController;
use App\Http\Controllers\Auth\ForcePasswordController;
use App\Http\Controllers\BonusAdvanceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PolicyController;
use App\Http\Controllers\PolicyImportController;
use App\Http\Controllers\PromoterController;
use App\Http\Controllers\SchemeController;
use App\Http\Controllers\Security\RolePermissionController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

// Redirección inicial
Route::redirect('/', '/login');

Route::get('/storage-link', function () {
    Artisan::call('storage:link');

    return 'cleared.';
});

// Cambio obligatorio de contraseña (solo requiere sesión activa)
Route::middleware('auth')->group(function () {
    Route::get('cambiar-contrasena', [ForcePasswordController::class, 'edit'])->name('password.change');
    Route::put('cambiar-contrasena', [ForcePasswordController::class, 'update'])->name('password.change.update');
});

Route::middleware(['auth', 'verified', 'password.changed'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard');

    // ─── Directorio (promotores y agentes) ────────────────────────────────
    Route::get('directorio', [PromoterController::class, 'index'])
        ->middleware('permission:directorio.view')
        ->name('directorio');

    Route::get('promoters', [PromoterController::class, 'index'])
        ->middleware('permission:directorio.view')
        ->name('promoters.index');
    Route::get('promoters/create', [PromoterController::class, 'create'])
        ->middleware('permission:directorio.create')
        ->name('promoters.create');
    Route::post('promoters', [PromoterController::class, 'store'])
        ->middleware('permission:directorio.create')
        ->name('promoters.store');
    Route::get('promoters/{promoter}', [PromoterController::class, 'show'])
        ->middleware('permission:directorio.view')
        ->name('promoters.show');
    Route::get('promoters/{promoter}/edit', [PromoterController::class, 'edit'])
        ->middleware('permission:directorio.update')
        ->name('promoters.edit');
    Route::match(['put', 'patch'], 'promoters/{promoter}', [PromoterController::class, 'update'])
        ->middleware('permission:directorio.update')
        ->name('promoters.update');
    Route::delete('promoters/{promoter}', [PromoterController::class, 'destroy'])
        ->middleware('permission:directorio.delete')
        ->name('promoters.destroy');

    Route::get('agents', [AgentController::class, 'index'])
        ->middleware('permission:directorio.view')
        ->name('agents.index');
    Route::get('agents/create', [AgentController::class, 'create'])
        ->middleware('permission:directorio.create')
        ->name('agents.create');
    Route::post('agents', [AgentController::class, 'store'])
        ->middleware('permission:directorio.create')
        ->name('agents.store');
    Route::get('agents/{agent}', [AgentController::class, 'show'])
        ->middleware('permission:directorio.view')
        ->name('agents.show');
    Route::get('agents/{agent}/edit', [AgentController::class, 'edit'])
        ->middleware('permission:directorio.update')
        ->name('agents.edit');
    Route::match(['put', 'patch'], 'agents/{agent}', [AgentController::class, 'update'])
        ->middleware('permission:directorio.update')
        ->name('agents.update');
    Route::delete('agents/{agent}', [AgentController::class, 'destroy'])
        ->middleware('permission:directorio.delete')
        ->name('agents.destroy');
    // ─── Pólizas ───────────────────────────────────────────────────────────
    Route::get('policies/import/template', [PolicyImportController::class, 'template'])
        ->middleware('permission:polizas.import')
        ->name('policies.import.template');
    Route::post('policies/import', [PolicyImportController::class, 'import'])
        ->middleware('permission:polizas.import')
        ->name('policies.import');

    Route::get('policies', [PolicyController::class, 'index'])
        ->middleware('permission:polizas.view')
        ->name('policies.index');
    Route::get('policies/create', [PolicyController::class, 'create'])
        ->middleware('permission:polizas.create')
        ->name('policies.create');
    Route::post('policies', [PolicyController::class, 'store'])
        ->middleware('permission:polizas.create')
        ->name('policies.store');
    Route::get('policies/{policy}', [PolicyController::class, 'show'])
        ->middleware('permission:polizas.view')
        ->name('policies.show');
    Route::get('policies/{policy}/edit', [PolicyController::class, 'edit'])
        ->middleware('permission:polizas.update')
        ->name('policies.edit');
    Route::match(['put', 'patch'], 'policies/{policy}', [PolicyController::class, 'update'])
        ->middleware('permission:polizas.update')
        ->name('policies.update');
    Route::delete('policies/{policy}', [PolicyController::class, 'destroy'])
        ->middleware('permission:polizas.delete')
        ->name('policies.destroy');
    Route::patch('policies/{policy}/status', [PolicyController::class, 'updateStatus'])
        ->middleware('permission:polizas.update')
        ->name('policies.status');

    Route::post('bonus-advances', [BonusAdvanceController::class, 'store'])
        ->middleware('permission:polizas.update')
        ->name('bonus-advances.store');

    Route::post('schemes', [SchemeController::class, 'store'])
        ->middleware('permission:esquemas.create')
        ->name('schemes.store');
    Route::match(['put', 'patch'], 'schemes/{scheme}', [SchemeController::class, 'update'])
        ->middleware('permission:esquemas.update')
        ->name('schemes.update');
    Route::delete('schemes/{scheme}', [SchemeController::class, 'destroy'])
        ->middleware('permission:esquemas.delete')
        ->name('schemes.destroy');

    // Módulo de Esquemas
    Route::prefix('esquemas')->name('esquemas.')->group(function () {
        // Comisiones (Index por defecto)
        Route::get('/', [SchemeController::class, 'index'])
            ->middleware('permission:esquemas.view')
            ->name('index');
        Route::get('/comisiones/crear', [SchemeController::class, 'createCommission'])
            ->middleware('permission:esquemas.create')
            ->name('comisiones.crear');
        Route::get('/comisiones/{scheme}/editar', [SchemeController::class, 'editCommission'])
            ->middleware('permission:esquemas.update')
            ->name('comisiones.editar');
        Route::get('/comisiones/{scheme}', [SchemeController::class, 'show'])
            ->middleware('permission:esquemas.view')
            ->name('comisiones.show');

        // Bonos
        Route::get('/bonos', [SchemeController::class, 'bonuses'])
            ->middleware('permission:esquemas.view')
            ->name('bonos');
        Route::get('/bonos/crear', [SchemeController::class, 'createBonus'])
            ->middleware('permission:esquemas.create')
            ->name('bonos.crear');
        Route::get('/bonos/{scheme}/editar', [SchemeController::class, 'editBonus'])
            ->middleware('permission:esquemas.update')
            ->name('bonos.editar');
        Route::get('/bonos/{scheme}', [SchemeController::class, 'showBonus'])
            ->middleware('permission:esquemas.view')
            ->name('bonos.show');
    });

    // ─── Seguridad: roles y permisos ──────────────────────────────────────
    Route::prefix('seguridad')->name('seguridad.')->group(function () {
        Route::get('/', [RolePermissionController::class, 'index'])
            ->middleware('permission:seguridad.view')
            ->name('index');

        Route::post('roles', [RolePermissionController::class, 'storeRole'])
            ->middleware('permission:seguridad.roles.create')
            ->name('roles.store');
        Route::put('roles/{role}', [RolePermissionController::class, 'updateRole'])
            ->middleware('permission:seguridad.roles.update')
            ->name('roles.update');
        Route::delete('roles/{role}', [RolePermissionController::class, 'destroyRole'])
            ->middleware('permission:seguridad.roles.delete')
            ->name('roles.destroy');
        Route::put('roles/{role}/permisos', [RolePermissionController::class, 'syncPermissions'])
            ->middleware('permission:seguridad.roles.update')
            ->name('roles.permissions');

        Route::post('permisos', [RolePermissionController::class, 'storePermission'])
            ->middleware('permission:seguridad.view')
            ->name('permisos.store');
        Route::put('permisos/{permission}', [RolePermissionController::class, 'updatePermission'])
            ->middleware('permission:seguridad.permisos.update')
            ->name('permisos.update');
        Route::delete('permisos/{permission}', [RolePermissionController::class, 'destroyPermission'])
            ->middleware('permission:seguridad.permisos.delete')
            ->name('permisos.destroy');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
