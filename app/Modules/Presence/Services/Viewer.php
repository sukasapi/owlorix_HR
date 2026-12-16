<?php

namespace App\Modules\Presence\Services;

use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Services\ProjectCircle;

/** What one person may see of their colleagues on Digital Studio: whose task titles, and whose requests for help. */
final readonly class Viewer
{
    /**
     * @param  list<int>  $teamIds  teams they are in
     * @param  list<int>  $ledTeamIds  teams they lead
     * @param  list<int>  $projectIds  projects they work in
     */
    public function __construct(
        public int $id,
        public bool $oversees,
        public array $teamIds,
        public array $ledTeamIds,
        public array $projectIds,
    ) {}

    public static function of(User $user): self
    {
        return new self(
            $user->id,
            $user->hasPermission(Permission::OverseeProjects),
            $user->teams()->pluck('teams.id')->map(fn ($id) => (int) $id)->all(),
            $user->ledTeams()->pluck('id')->map(fn ($id) => (int) $id)->all(),
            app(ProjectCircle::class)->idsOf([$user->id])[$user->id],
        );
    }

    /**
     * A task title, for people on the same project, the person's own lead, and whoever oversees every project.
     *
     * @param  list<int>  $ownerTeamIds  teams of the person working on it
     */
    public function seesTask(int $ownerId, array $ownerTeamIds, int $projectId): bool
    {
        return $this->oversees
            || $ownerId === $this->id
            || in_array($projectId, $this->projectIds, true)
            || array_intersect($ownerTeamIds, $this->ledTeamIds) !== [];
    }

    /**
     * A request for help reaches the person's team, their leads, and people on the same project.
     *
     * @param  list<int>  $teamIds  teams of the person asking
     * @param  list<int>  $projectIds  the project of the task they named, or every project they work in
     */
    public function seesHelp(int $ownerId, array $teamIds, array $projectIds): bool
    {
        return $this->oversees
            || $ownerId === $this->id
            || array_intersect($teamIds, [...$this->teamIds, ...$this->ledTeamIds]) !== []
            || array_intersect($projectIds, $this->projectIds) !== [];
    }
}
