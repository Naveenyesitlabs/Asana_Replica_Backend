<?php

use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/teams')->middleware('auth:sanctum')->group(function (): void {
    Route::post('/list-team-projects', [TeamController::class, 'listProjects'])
        ->name('api.v1.teams.list-team-projects');
    Route::get('/list-teams', [TeamController::class, 'index'])
        ->name('api.v1.teams.list-teams');
    Route::get('/get-team-details', [TeamController::class, 'show'])
        ->name('api.v1.teams.get-team-details');
    Route::get('/list-team-members', [TeamController::class, 'listMembers'])
        ->name('api.v1.teams.list-team-members');
    Route::get('/team-member-activity', [TeamController::class, 'memberActivity'])
        ->name('api.v1.teams.team-member-activity');
    Route::post('/add-team-member', [TeamController::class, 'addMember'])
        ->middleware('throttle:10,1')
        ->name('api.v1.teams.add-team-member');
    Route::delete('/remove-team-member', [TeamController::class, 'removeMember'])
        ->middleware('throttle:10,1')
        ->name('api.v1.teams.remove-team-member');
    Route::post('/create-team', [TeamController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('api.v1.teams.create-team');
    Route::patch('/update-team', [TeamController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('api.v1.teams.update-team');
});
