<?php

use Illuminate\Support\Facades\Route;
use App\Modules\HR\Http\Controllers\Admin\DepartmentAdminController;
use App\Modules\HR\Http\Controllers\Admin\UserAdminController;

Route::middleware(['auth:sanctum', 'role:admin,hiring_manager'])->prefix('admin/hr')->name('admin.hr.')->group(function () {
    Route::view('/', 'hr::admin.dashboard')->name('dashboard');
    
    Route::get('departments', [DepartmentAdminController::class, 'index'])->name('departments');
    Route::get('departments/create', [DepartmentAdminController::class, 'create'])->name('departments.create');
    Route::post('departments', [DepartmentAdminController::class, 'store'])->name('departments.store');
    Route::get('departments/{department}', [DepartmentAdminController::class, 'show'])->name('departments.show');
    Route::get('departments/{department}/edit', [DepartmentAdminController::class, 'edit'])->name('departments.edit');
    Route::put('departments/{department}', [DepartmentAdminController::class, 'update'])->name('departments.update');
    Route::delete('departments/{department}', [DepartmentAdminController::class, 'destroy'])->name('departments.destroy');
    
    Route::get('employees', [UserAdminController::class, 'index'])->name('users');
    Route::get('employees/create', [UserAdminController::class, 'create'])->name('users.create');
    Route::post('employees', [UserAdminController::class, 'store'])->name('users.store');
    Route::get('employees/{user}', [UserAdminController::class, 'show'])->name('users.show');
    Route::get('employees/{user}/edit', [UserAdminController::class, 'edit'])->name('users.edit');
    Route::put('employees/{user}', [UserAdminController::class, 'update'])->name('users.update');
    Route::delete('employees/{user}', [UserAdminController::class, 'destroy'])->name('users.destroy');
});
