<?php

use Illuminate\Support\Facades\Route;
use Modules\Project\Http\Controllers\ProjectController;
use Modules\Project\Http\Controllers\ProjectDiscussionController;
use Modules\Project\Http\Controllers\ProjectBugController;
use Modules\Project\Http\Controllers\ProjectFileController;
use Modules\Project\Http\Controllers\ProjectTaskController;
use Modules\Project\Http\Controllers\TaskController;
use Modules\Project\Http\Controllers\TaskDiscussionController;
use Modules\Project\Http\Controllers\TaskFileController;
use Modules\Project\Http\Controllers\EmployeeAssignedController;
use Modules\Project\Http\Controllers\ProjectCategoryController;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

// 1. Determine if this is a SaaS Landlord environment
$isSaaS = (bool) config('database.connections.saleprosaas_landlord');

// 2. Build Tenancy middleware array dynamically
$tenancyMiddleware = $isSaaS ? [InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class] : [];

// ==========================================
// ADMIN/COMMON ROUTES
// ==========================================
$middlewares = array_merge(
    $tenancyMiddleware,
    ['common', 'auth', 'active', 'module.access:project']
);

Route::middleware($middlewares)->group(function () {

    Route::prefix('project-management')->group(function () {
        Route::get('project-categories', [ProjectCategoryController::class, 'index'])->name('project_categories.index');
        Route::post('project-categories', [ProjectCategoryController::class, 'store'])->name('project_categories.store');
        Route::get('project-categories/{id}/edit', [ProjectCategoryController::class, 'edit'])->name('project_categories.edit');
        Route::post('project-categories/update', [ProjectCategoryController::class, 'update'])->name('project_categories.update');
        Route::get('project-categories/{id}/delete', [ProjectCategoryController::class, 'destroy'])->name('project_categories.destroy')->middleware('same.origin');

        Route::post('projects/{project}/assigned', [EmployeeAssignedController::class, 'employeeProjectAssigned'])->middleware('permission:project_project_edit')->name('projects.assigned');

        Route::post('projects/update', [ProjectController::class, 'update'])->middleware('permission:project_project_edit')->name('projects.update');
        Route::get('projects', [ProjectController::class, 'index'])->middleware('permission:project_project_list')->name('projects.index');
        Route::post('projects', [ProjectController::class, 'store'])->middleware('permission:project_project_add')->name('projects.store');
        Route::get('projects/{project}', [ProjectController::class, 'show'])->middleware('permission:project_project_show')->name('projects.show');
        Route::get('projects/{project}/edit', [ProjectController::class, 'edit'])->middleware('permission:project_project_edit')->name('projects.edit');
        Route::post('dynamic_dependent/fetch_employee', [ProjectController::class, 'fetchEmployee'])->middleware('permission:project_project_add|project_project_edit')->name('dynamic_employee');
        Route::delete('projects/{id}', [ProjectController::class, 'destroy'])->middleware('permission:project_project_delete')->name('projects.destroy');
        if (method_exists(ProjectController::class, 'calendarableDetails')) {
            Route::get('projects/{id}/calendarable', [ProjectController::class, 'calendarableDetails'])->middleware('permission:project_project_show')->name('projects.calendarable');
        }
        Route::post('projects/{project}/progress', [ProjectController::class, 'progressStore'])->middleware('permission:project_project_edit')->name('project_progress.store');

        Route::post('projects/{project}/discussions', [ProjectDiscussionController::class, 'index'])->middleware('permission:project_project_show')->name('project_discussions.index');
        Route::post('projects/store_discussions/{project}', [ProjectDiscussionController::class, 'store'])->middleware('permission:project_project_edit')->name('project_discussions.store');
        Route::delete('projects/{id}/discussions', [ProjectDiscussionController::class, 'destroy'])->middleware('permission:project_project_edit')->name('project_discussions.destroy');

        Route::post('projects/{project}/bugs', [ProjectBugController::class, 'index'])->middleware('permission:project_project_show')->name('project_bugs.index');
        Route::post('projects/store_bugs/{project}', [ProjectBugController::class, 'store'])->middleware('permission:project_project_edit')->name('project_bugs.store');

        Route::post('projects/{project}/files', [ProjectFileController::class, 'index'])->middleware('permission:project_project_show')->name('project_files.index');
        Route::post('projects/store_files/{project}', [ProjectFileController::class, 'store'])->middleware('permission:project_project_edit')->name('project_files.store');
        Route::delete('projects/{id}/files', [ProjectFileController::class, 'destroy'])->middleware('permission:project_project_edit')->name('project_files.destroy');

        Route::post('projects/{project}/tasks', [ProjectTaskController::class, 'index'])->middleware('permission:project_task_list')->name('project_tasks.index');
        Route::post('projects/store_tasks/{project}', [ProjectTaskController::class, 'store'])->middleware('permission:project_task_add')->name('project_tasks.store');
        Route::delete('projects/{id}/tasks', [ProjectTaskController::class, 'destroy'])->middleware('permission:project_task_delete')->name('project_tasks.destroy');

        Route::get('projects/bug_status/{id}', [ProjectBugController::class, 'editStatus'])->name('bug_status.edit');
        Route::post('projects/bug_status/update', [ProjectBugController::class, 'updateStatus'])->name('bug_status.update');
        Route::delete('projects/{id}/bugs', [ProjectBugController::class, 'destroy'])->middleware('permission:project_project_edit')->name('project_bugs.destroy');
        Route::get('projects/discussion_download/{id}', [ProjectDiscussionController::class, 'download'])->name('projects.downloadAttachment');
        Route::get('projects/bug_download/{id}', [ProjectBugController::class, 'download'])->name('projects.downloadBug');

        Route::get('projects/file_download/{id}', [ProjectFileController::class, 'download'])->name('projects.downloadFile');
        Route::post('projects/{project}/notes', [ProjectController::class, 'notesStore'])->middleware('permission:project_project_edit')->name('project_notes.store');
    });

    Route::prefix('project-management')->group(function () {
        Route::post('tasks/{task}/assigned', [EmployeeAssignedController::class, 'employeeTaskAssigned'])->middleware('permission:project_task_edit')->name('tasks.assigned');

        Route::post('tasks/update', [TaskController::class, 'update'])->middleware('permission:project_task_edit')->name('tasks.update');
        Route::get('tasks', [TaskController::class, 'index'])->middleware('permission:project_task_list')->name('tasks.index');
        Route::post('tasks', [TaskController::class, 'store'])->middleware('permission:project_task_add')->name('tasks.store');
        Route::get('tasks/{task}', [TaskController::class, 'show'])->middleware('permission:project_task_show')->name('tasks.show');
        Route::get('tasks/{task}/edit', [TaskController::class, 'edit'])->middleware('permission:project_task_edit')->name('tasks.edit');
        Route::delete('tasks/{id}', [TaskController::class, 'destroy'])->middleware('permission:project_task_delete')->name('tasks.destroy');
        if (method_exists(TaskController::class, 'calendarableDetails')) {
            Route::get('tasks/{id}/calendarable', [TaskController::class, 'calendarableDetails'])->middleware('permission:project_task_show')->name('tasks.calendarable');
        }
        Route::post('tasks/{task}/progress', [TaskController::class, 'progressStore'])->middleware('permission:project_task_edit')->name('task_progress.store');

        Route::post('tasks/{task}/discussions', [TaskDiscussionController::class, 'index'])->middleware('permission:project_task_show')->name('task_discussions.index');
        Route::post('tasks/store_discussions/{task}', [TaskDiscussionController::class, 'store'])->middleware('permission:project_task_edit')->name('task_discussions.store');
        Route::delete('tasks/{id}/discussions', [TaskDiscussionController::class, 'destroy'])->middleware('permission:project_task_edit')->name('task_discussions.destroy');

        Route::post('tasks/{task}/files', [TaskFileController::class, 'index'])->middleware('permission:project_task_show')->name('task_files.index');
        Route::post('tasks/store_files/{task}', [TaskFileController::class, 'store'])->middleware('permission:project_task_edit')->name('task_files.store');
        Route::delete('tasks/{id}/files', [TaskFileController::class, 'destroy'])->middleware('permission:project_task_edit')->name('task_files.destroy');
        Route::get('tasks/file_download/{id}', [TaskFileController::class, 'download'])->name('tasks.downloadFile');

        Route::post('tasks/{task}/notes', [TaskController::class, 'notesStore'])->middleware('permission:project_task_edit')->name('task_notes.store');
    });

    $projectEmployeeController = 'Modules\\Project\\Http\\Controllers\\EmployeeController';
    if (class_exists($projectEmployeeController)) {
        Route::resource('project-employees', $projectEmployeeController);
    }

});
