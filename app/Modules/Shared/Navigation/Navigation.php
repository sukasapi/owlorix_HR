<?php

namespace App\Modules\Shared\Navigation;

use App\Modules\Identity\Access\Permission;
use App\Modules\Identity\Models\User;
use Closure;
use Illuminate\Support\Facades\Route;

/**
 * Web navigation, layout A of docs/desainUI_v2: three groups by the job people come for (own work, the team,
 * production) and a pinned group at the bottom (Pengaturan, Panduan). Pages that belong together sit under one item
 * as `children`: Persetujuan and Pantauan show them as tabs, Pengaturan lists them on its own page by `section`.
 *
 * A page shows only when its route exists and the person holds one of its permissions, so pages that are not built
 * yet never appear. An item with children shows when at least one child does and opens its own route, or else the
 * first child the person can open. Labels and icons are resolved on the client by `key`.
 */
class Navigation
{
    /** @var array<string, Closure(User): bool> */
    private static array $conditions = [];

    /**
     * A module adds a check for one of its items, for a page that depends on more than a permission (Dokumen saya
     * shows only while recipients may download and the person has a document). Registered in the module's provider.
     */
    public static function condition(string $key, Closure $check): void
    {
        self::$conditions[$key] = $check;
    }

    /**
     * @return list<array{group: string, items: list<array<string, mixed>>}>
     */
    private function definition(): array
    {
        return [
            ['group' => 'my_work', 'items' => [
                ['key' => 'my_day', 'route' => 'my-day', 'permissions' => [Permission::ClockIn]],
                ['key' => 'my_tasks', 'route' => 'projects.mine', 'permissions' => [Permission::ViewProjects]],
                ['key' => 'history', 'route' => 'history', 'permissions' => [Permission::ClockIn]],
                ['key' => 'overtime', 'route' => 'overtime.mine', 'permissions' => [Permission::ClockIn]],
                ['key' => 'leave', 'route' => 'leave.mine', 'permissions' => [Permission::RequestLeave]],
                ['key' => 'activity_log', 'route' => 'activity.index', 'permissions' => [Permission::LogActivity]],
                // Documents issued to the person; shown only while the Documents module says so (see condition())
                ['key' => 'my_documents', 'route' => 'documents.mine', 'permissions' => []],
            ]],
            ['group' => 'team', 'items' => [
                // Tabs: Digital Studio and Pengumuman for everyone, then for leads the live board, PC diam with their
                // review, and the team's work logs. One item, so the menu keeps its twelve pages
                ['key' => 'studio', 'children' => [
                    ['key' => 'studio', 'route' => 'studio.index', 'permissions' => [Permission::ViewStudio]],
                    ['key' => 'announcements', 'route' => 'announcements.index', 'permissions' => [Permission::ViewStudio]],
                    ['key' => 'team_today', 'route' => 'team.today', 'permissions' => [Permission::ViewTeamBoard]],
                    ['key' => 'team_idle', 'route' => 'team.idle', 'permissions' => [Permission::ViewTeamBoard]],
                    ['key' => 'team_logs', 'route' => 'team.logs', 'permissions' => [Permission::ViewTeamBoard]],
                ]],
                ['key' => 'approvals', 'children' => [
                    ['key' => 'approvals', 'route' => 'approvals.index', 'permissions' => [Permission::ApproveOvertime, Permission::ChangeOvertimeDecisions]],
                    // Leave requests to decide; someone who manages all leave finds them under Pengaturan
                    ['key' => 'leave_approvals', 'route' => 'leave.approvals', 'permissions' => [Permission::ApproveLeave], 'unless' => Permission::ManageLeave],
                    // Management proposes corrections; someone who also applies them finds the page under Pengaturan
                    ['key' => 'corrections', 'route' => 'corrections.index', 'permissions' => [Permission::ProposeCorrections], 'unless' => Permission::ApplyCorrections],
                ]],
                ['key' => 'calendar', 'route' => 'calendar.index', 'permissions' => [Permission::OpenWorkdays, Permission::ManageCalendar]],
                ['key' => 'reports', 'route' => 'reports.index', 'permissions' => [Permission::ViewTeamReports, Permission::ViewAllReports]],
            ]],
            ['group' => 'production', 'items' => [
                ['key' => 'projects', 'route' => 'projects.index', 'permissions' => [Permission::ViewProjects, Permission::ManageProjects]],
                ['key' => 'monitoring', 'children' => [
                    ['key' => 'work_monitor', 'route' => 'monitoring.work', 'permissions' => [Permission::ViewWorkMonitor]],
                    ['key' => 'workload', 'route' => 'monitoring.workload', 'permissions' => [Permission::ViewWorkMonitor]],
                    // Superadmin only: applications and window titles on studio PCs during work
                    ['key' => 'app_usage', 'route' => 'monitoring.app-usage', 'permissions' => [Permission::ViewAppUsage]],
                ]],
            ]],
            ['group' => 'more', 'items' => [
                // Pengaturan in three blocks (owner 2026-12-15): Dokumen, Sistem, Proyek. Issuing documents sits here too:
                // it is occasional office work, and the three groups above already hold twelve pages (DESIGN.md)
                ['key' => 'settings', 'route' => 'settings.index', 'children' => [
                    ['key' => 'documents', 'section' => 'documents', 'route' => 'documents.index', 'permissions' => [Permission::IssueDocuments]],
                    ['key' => 'interns', 'section' => 'documents', 'route' => 'documents.interns', 'permissions' => [Permission::IssueDocuments]],
                    ['key' => 'document_templates', 'section' => 'documents', 'route' => 'documents.templates.index', 'permissions' => [Permission::ManageDocumentTemplates]],
                    ['key' => 'document_settings', 'section' => 'documents', 'route' => 'admin.documents.settings.edit', 'permissions' => [Permission::ManageSettings]],
                    ['key' => 'people', 'section' => 'system', 'route' => 'admin.people.index', 'permissions' => [Permission::ManageUsers]],
                    ['key' => 'teams', 'section' => 'system', 'route' => 'admin.teams.index', 'permissions' => [Permission::ManageTeams]],
                    ['key' => 'devices', 'section' => 'system', 'route' => 'admin.devices.index', 'permissions' => [Permission::ManageDevices]],
                    // Only while IMPOSTER_MODE is on; otherwise the route answers 404 and the item would lead nowhere
                    ['key' => 'imposter', 'section' => 'system', 'route' => 'imposter.index', 'permissions' => [Permission::ImpersonateUsers], 'config' => 'owlorix.imposter.enabled'],
                    ['key' => 'corrections', 'section' => 'system', 'route' => 'corrections.index', 'permissions' => [Permission::ApplyCorrections]],
                    ['key' => 'leave_admin', 'section' => 'system', 'route' => 'admin.leave.index', 'permissions' => [Permission::ManageLeave]],
                    ['key' => 'rules', 'section' => 'system', 'route' => 'admin.settings.edit', 'permissions' => [Permission::ManageSettings]],
                    ['key' => 'app_settings', 'section' => 'system', 'route' => 'admin.app-settings.edit', 'permissions' => [Permission::ManageSettings]],
                    ['key' => 'audit', 'section' => 'system', 'route' => 'admin.audit.index', 'permissions' => [Permission::ViewAuditLog]],
                    ['key' => 'activity_monitor', 'section' => 'system', 'route' => 'admin.activity.index', 'permissions' => [Permission::ViewActivityMonitor]],
                    ['key' => 'project_types', 'section' => 'project', 'route' => 'admin.project-types.index', 'permissions' => [Permission::ManageProjects]],
                    ['key' => 'pipeline', 'section' => 'project', 'route' => 'admin.pipeline.index', 'permissions' => [Permission::ManagePipeline]],
                    // Kinds of jadwal on the week board (docs/21): Superadmin decides them (owner, 2026-12-15)
                    ['key' => 'schedule_types', 'section' => 'project', 'route' => 'admin.schedule-types.index', 'permissions' => [Permission::ManageSettings]],
                    // Rooms on Digital Studio and in jadwal, and where their links may lead
                    ['key' => 'meeting_rooms', 'section' => 'project', 'route' => 'admin.meeting-rooms.index', 'permissions' => [Permission::ManageSettings]],
                ]],
                // No permissions: everyone who is signed in reads the guide
                ['key' => 'guide', 'route' => 'guide.index', 'permissions' => []],
            ]],
        ];
    }

    /**
     * @return list<array{group: string, items: list<array{key: string, href: string, route: string, children?: list<array{key: string, href: string, route: string, section?: string}>}>}>
     */
    public function forUser(User $user): array
    {
        $groups = [];

        foreach ($this->definition() as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                if (! isset($item['children'])) {
                    if ($this->allowed($item, $user)) {
                        $items[] = $this->link($item);
                    }

                    continue;
                }

                $children = array_values(array_map(
                    fn (array $child) => $this->link($child),
                    array_filter($item['children'], fn (array $child) => $this->allowed($child, $user)),
                ));

                if ($children === [] || (isset($item['route']) && ! Route::has($item['route']))) {
                    continue;
                }

                $own = isset($item['route']) ? $this->link($item) : ['key' => $item['key'], 'href' => $children[0]['href'], 'route' => $children[0]['route']];
                $items[] = [...$own, 'children' => $children];
            }

            if ($items !== []) {
                $groups[] = ['group' => $group['group'], 'items' => $items];
            }
        }

        return $groups;
    }

    /**
     * The pages listed on the Pengaturan page for this person, grouped by section in menu order.
     *
     * @return array<string, list<array{key: string, href: string, route: string, section?: string}>>
     */
    public function settingsFor(User $user): array
    {
        $settings = collect($this->forUser($user))->flatMap(fn (array $group) => $group['items'])->firstWhere('key', 'settings');

        return collect($settings['children'] ?? [])->groupBy('section')->map(fn ($children) => $children->values()->all())->all();
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function allowed(array $item, User $user): bool
    {
        return Route::has($item['route'])
            && ($item['permissions'] === [] || collect($item['permissions'])->contains(fn (Permission $p) => $user->hasPermission($p)))
            && ! (isset($item['unless']) && $user->hasPermission($item['unless']))
            && (! isset($item['config']) || (bool) config($item['config']))
            && (! isset(self::$conditions[$item['key']]) || (self::$conditions[$item['key']])($user));
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{key: string, href: string, route: string, section?: string}
     */
    private function link(array $item): array
    {
        return [
            'key' => $item['key'],
            'href' => route($item['route'], absolute: false),
            'route' => $item['route'],
            ...(isset($item['section']) ? ['section' => $item['section']] : []),
        ];
    }
}
