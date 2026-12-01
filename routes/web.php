<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Livewire\Admin\AuditLogs\Index as AuditLogsIndex;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Profile;
use App\Livewire\Admin\Roles\Index as RolesIndex;
use App\Livewire\Admin\Roles\Matrix as RolesMatrix;
use App\Livewire\Admin\Roles\Show as RolesShow;
use App\Livewire\Admin\Staff\Form as StaffForm;
use App\Livewire\Admin\Staff\Index as StaffIndex;
use App\Livewire\Admin\Staff\Show as StaffShow;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth', EnsureAccountIsActive::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::redirect('/', '/admin/dashboard');

        Route::livewire('/dashboard', Dashboard::class)->name('dashboard');
        Route::livewire('/profile', Profile::class)->name('profile');

        Route::middleware('permission:staff.view')->group(function (): void {
            Route::livewire('/staff', StaffIndex::class)->name('staff.index');
            Route::livewire('/staff/create', StaffForm::class)
                ->middleware('permission:staff.create')
                ->name('staff.create');
            Route::livewire('/staff/{user}', StaffShow::class)->name('staff.show');
            Route::livewire('/staff/{user}/edit', StaffForm::class)
                ->middleware('permission:staff.update')
                ->name('staff.edit');
        });

        Route::middleware('permission:roles.view')->group(function (): void {
            Route::livewire('/roles', RolesIndex::class)->name('roles.index');
            Route::livewire('/roles/matrix', RolesMatrix::class)->name('roles.matrix');
            Route::livewire('/roles/{role}', RolesShow::class)->name('roles.show');
        });

        Route::livewire('/audit-logs', AuditLogsIndex::class)
            ->middleware('permission:audit-logs.view')
            ->name('audit-logs.index');
    });
