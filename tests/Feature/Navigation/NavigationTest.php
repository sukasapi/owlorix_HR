<?php

use App\Modules\Identity\Access\Role;

describe('menu layout A (docs/desainUI_v2)', function () {
    it('gives Management three groups, Persetujuan and Pantauan as tabs, and Panduan pinned', function () {
        $this->actingAs(userWithRole(Role::TeamLead))->get(route('my-day'))
            ->assertInertia(fn ($page) => $page
                ->where('nav', fn ($nav) => collect($nav)->pluck('group')->all() === ['my_work', 'team', 'production', 'more'])
                ->where('nav', fn ($nav) => navChildren($nav, 'studio')->all() === ['studio', 'announcements', 'team_today', 'team_idle', 'team_logs'])
                ->where('nav', fn ($nav) => navChildren($nav, 'approvals')->all() === ['approvals', 'leave_approvals', 'corrections'])
                ->where('nav', fn ($nav) => navChildren($nav, 'monitoring')->all() === ['work_monitor', 'workload'])
                // A menu item with tabs opens its first tab
                ->where('nav.1.items', fn ($items) => collect($items)->firstWhere('key', 'approvals')['href'] === route('approvals.index', absolute: false))
                // Jenis proyek (docs/18) is the one admin page a Team Lead has, so Pengaturan shows for them
                ->where('nav.3.items', fn ($items) => collect($items)->pluck('key')->all() === ['settings', 'guide'])
                ->where('nav', fn ($nav) => navChildren($nav, 'settings')->all() === ['project_types']));
    });

    it('gives an employee Digital Studio and Pengumuman, without the tabs for leads', function () {
        $this->actingAs(userWithRole(Role::Employee))->get(route('my-day'))
            ->assertInertia(fn ($page) => $page->where('nav', fn ($nav) => navChildren($nav, 'studio')->all() === ['studio', 'announcements']));
    });

    it('keeps the menu at twelve pages or fewer for Superadmin, with admin pages on Pengaturan', function () {
        config(['owlorix.imposter.enabled' => true]);

        $this->actingAs(userWithRole(Role::Superadmin))->get(route('my-day'))
            ->assertInertia(fn ($page) => $page
                ->where('nav', fn ($nav) => collect($nav)->reject(fn ($group) => $group['group'] === 'more')->flatMap(fn ($group) => $group['items'])->count() <= 12)
                ->where('nav', fn ($nav) => navChildren($nav, 'settings')->all() === [
                    'documents', 'interns', 'document_templates', 'document_settings',
                    'people', 'teams', 'devices', 'imposter', 'corrections', 'leave_admin', 'rules', 'app_settings', 'audit', 'activity_monitor',
                    'project_types', 'pipeline', 'schedule_types', 'meeting_rooms',
                ])
                ->where('nav.3.items.0.href', route('settings.index', absolute: false)));
    });
});

describe('Pengaturan page', function () {
    it('lists the admin pages a person can open in three sections: Dokumen, Sistem, Proyek', function () {
        $this->actingAs(userWithRole(Role::Superadmin))->get(route('settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('settings/Index')
                ->where('sections', fn ($sections) => collect($sections)->keys()->all() === ['documents', 'system', 'project'])
                ->where('sections.documents', fn ($items) => collect($items)->pluck('key')->all() === ['documents', 'interns', 'document_templates', 'document_settings'])
                ->where('sections.system.0.key', 'people')
                ->where('sections.system.0.href', route('admin.people.index', absolute: false))
                ->where('sections.system', fn ($items) => collect($items)->pluck('key')->contains('rules'))
                ->where('sections.project', fn ($items) => collect($items)->pluck('key')->all() === ['project_types', 'pipeline', 'schedule_types', 'meeting_rooms']));
    });

    it('shows a Project Director the documents they issue, the project types, and the pipeline', function () {
        $this->actingAs(userWithRole(Role::ProjectDirector))->get(route('settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('sections', fn ($sections) => collect($sections)->flatten(1)->pluck('key')->all() === ['documents', 'interns', 'project_types', 'pipeline']));
    });

    it('refuses someone without any admin page, and the menu leaves it out', function () {
        $employee = userWithRole(Role::Employee);

        $this->actingAs($employee)->get(route('settings.index'))->assertForbidden();
        $this->actingAs($employee)->get(route('my-day'))
            ->assertInertia(fn ($page) => $page->where('nav', fn ($nav) => ! navKeys($nav)->contains('settings')));
    });

    it('sends a guest to sign in', function () {
        $this->get(route('settings.index'))->assertRedirect(route('sign-in'));
    });
});
