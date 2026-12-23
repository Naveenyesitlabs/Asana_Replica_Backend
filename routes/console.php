<?php

use App\Models\User;
use App\Services\Common\InAppNotifier;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('notifications:send-task-due', function (InAppNotifier $notifier): void {
    $today = now('UTC')->toDateString();
    $sent = 0;

    DB::table('tasks')
        ->join('project_sections', 'project_sections.section_id', '=', 'tasks.section_id')
        ->join('projects', 'projects.project_id', '=', 'project_sections.project_id')
        ->join('workspace_members', function ($join): void {
            $join->on('workspace_members.workspace_id', '=', 'projects.workspace_id')
                ->on('workspace_members.user_id', '=', 'tasks.assignee_user_id')
                ->where('workspace_members.member_status', 'ACTIVE');
        })
        ->whereNull('tasks.deleted_at')
        ->where('tasks.task_status', '<>', 'COMPLETED')
        ->whereNotNull('tasks.assignee_user_id')
        ->whereNotNull('tasks.due_date')
        ->where('tasks.due_date', '<=', $today)
        ->whereNull('projects.archived_at')
        ->whereNull('projects.deleted_at')
        ->select('tasks.task_id', 'tasks.task_name', 'tasks.due_date', 'tasks.assignee_user_id',
            'projects.project_id', 'projects.workspace_id')
        ->orderBy('tasks.task_id')
        ->chunk(100, function ($tasks) use ($notifier, $today, &$sent): void {
            $users = User::query()->whereIn('user_id', $tasks->pluck('assignee_user_id')->unique())
                ->get()->keyBy('user_id');

            foreach ($tasks as $task) {
                $recipient = $users->get($task->assignee_user_id);

                if ($recipient === null) {
                    continue;
                }

                $dueToday = $task->due_date === $today;
                $type = $dueToday ? 'TASK_DUE_SOON' : 'TASK_OVERDUE';
                $sent += (int) $notifier->send($recipient, $type, 'due_date', [
                    'title' => $dueToday ? 'Task due today' : 'Task overdue',
                    'message' => $dueToday
                        ? $task->task_name.' is due today.'
                        : $task->task_name.' is overdue.',
                    'reference_type' => 'TASK',
                    'reference_id' => $task->task_id,
                    'project_id' => $task->project_id,
                    'workspace_id' => $task->workspace_id,
                    'due_date' => $task->due_date,
                ], 'task-due:'.$type.':'.$task->task_id.':'.$task->assignee_user_id.':'.$task->due_date);
            }
        });

    $this->info('Created '.$sent.' task due notifications.');
})->purpose('Create due-today and overdue task notifications');

Schedule::command('notifications:send-task-due')->hourly();
