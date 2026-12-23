<?php

namespace App\Observers;

use App\Models\Task;
use App\Models\User;
use App\Services\Common\InAppNotifier;
use Illuminate\Support\Facades\DB;

final class TaskObserver
{
    public function __construct(private readonly InAppNotifier $notifier)
    {
    }

    public function created(Task $task): void
    {
        $this->notifyAssignee($task);
    }

    public function updated(Task $task): void
    {
        if ($task->wasChanged('assignee_user_id')) {
            $this->notifyAssignee($task);
        }
    }

    private function notifyAssignee(Task $task): void
    {
        if ($task->assignee_user_id === null || $task->deleted_at !== null) {
            return;
        }

        $project = DB::table('project_sections')
            ->join('projects', 'projects.project_id', '=', 'project_sections.project_id')
            ->join('workspace_members', function ($join) use ($task): void {
                $join->on('workspace_members.workspace_id', '=', 'projects.workspace_id')
                    ->where('workspace_members.user_id', $task->assignee_user_id)
                    ->where('workspace_members.member_status', 'ACTIVE');
            })
            ->where('project_sections.section_id', $task->section_id)
            ->whereNull('projects.deleted_at')
            ->select('projects.project_id', 'projects.workspace_id')
            ->first();

        if ($project === null || ($recipient = User::query()->find($task->assignee_user_id)) === null) {
            return;
        }

        $this->notifier->send($recipient, 'TASK_ASSIGNED', 'assignment', [
            'title' => 'Task assigned',
            'message' => 'You were assigned to '.$task->task_name.'.',
            'reference_type' => 'TASK',
            'reference_id' => $task->task_id,
            'project_id' => $project->project_id,
            'workspace_id' => $project->workspace_id,
        ]);
    }
}
