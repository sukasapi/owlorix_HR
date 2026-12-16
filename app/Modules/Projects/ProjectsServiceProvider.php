<?php

namespace App\Modules\Projects;

use App\Modules\Inbox\Services\NotificationTargets;
use App\Modules\Projects\Models\PipelineStage;
use App\Modules\Projects\Models\Program;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectLink;
use App\Modules\Projects\Models\ProjectMilestone;
use App\Modules\Projects\Models\ProjectType;
use App\Modules\Projects\Models\SubProject;
use App\Modules\Projects\Models\Task;
use App\Modules\Projects\Models\WorkActivityLog;
use App\Modules\Projects\Policies\PipelineStagePolicy;
use App\Modules\Projects\Policies\ProgramPolicy;
use App\Modules\Projects\Policies\ProjectLinkPolicy;
use App\Modules\Projects\Policies\ProjectMilestonePolicy;
use App\Modules\Projects\Policies\ProjectPolicy;
use App\Modules\Projects\Policies\ProjectTypePolicy;
use App\Modules\Projects\Policies\SubProjectPolicy;
use App\Modules\Projects\Policies\TaskPolicy;
use App\Modules\Projects\Policies\WorkActivityLogPolicy;
use App\Modules\Projects\Services\TaskNotifier;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ProjectsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request: a batch started by a controller must collect what TaskParts::sync adds
        $this->app->scoped(TaskNotifier::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/lang', 'projects');

        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(WorkActivityLog::class, WorkActivityLogPolicy::class);
        Gate::policy(SubProject::class, SubProjectPolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(ProjectMilestone::class, ProjectMilestonePolicy::class);
        Gate::policy(PipelineStage::class, PipelineStagePolicy::class);
        Gate::policy(ProjectLink::class, ProjectLinkPolicy::class);
        Gate::policy(ProjectType::class, ProjectTypePolicy::class);
        Gate::policy(Program::class, ProgramPolicy::class);

        // A task that was deleted since goes to Tugas saya instead of a missing page
        NotificationTargets::register('task.', function (DatabaseNotification $notification) {
            $id = data_get($notification->data, 'task.id');

            return is_int($id) && Task::query()->whereKey($id)->exists() ? route('tasks.show', $id) : route('projects.mine');
        });
    }
}
