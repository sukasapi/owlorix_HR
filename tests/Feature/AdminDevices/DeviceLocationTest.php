<?php

use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Enums\DeviceLocation;
use App\Modules\Identity\Models\Device;
use App\Modules\Shared\Audit\AuditLog;
use Illuminate\Support\Str;

// Superadmin marks which PCs stand in the studio (D31, rule L8).

beforeEach(function () {
    $this->admin = userWithRole(Role::Superadmin);
    $this->pc = Device::factory()->create(['hostname' => 'PC-ANIM-07']);
});

it('starts every PC without a mark', function () {
    $this->actingAs($this->admin)->get(route('admin.devices.index'))
        ->assertInertia(fn ($page) => $page
            ->where('devices.data.0.location', 'unmarked')
            ->where('devices.data.0.location_marked_at', null)
            ->where('devices.data.0.location_marked_by', null));
});

it('marks a PC, says who did it, and writes the audit log once', function () {
    $mark = fn (string $location) => $this->actingAs($this->admin)
        ->from(route('admin.devices.index'))
        ->put(route('admin.devices.location', $this->pc), ['location' => $location])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.devices.index'));

    $mark('studio');
    $mark('studio');

    expect($this->pc->fresh()->location)->toBe(DeviceLocation::Studio);

    $this->actingAs($this->admin)->get(route('admin.devices.index'))
        ->assertInertia(fn ($page) => $page
            ->where('devices.data.0.location', 'studio')
            ->where('devices.data.0.location_marked_by', $this->admin->name));

    $entry = AuditLog::query()->where('action', 'device.location_changed')->sole();
    expect($entry->before['location'])->toBe('unmarked')
        ->and($entry->after['location'])->toBe('studio')
        ->and($entry->after['hostname'])->toBe('PC-ANIM-07');

    $mark('unmarked');
    expect($this->pc->fresh()->location)->toBe(DeviceLocation::Unmarked);
});

it('refuses other roles, an unknown location, and a browser', function () {
    foreach ([Role::Employee, Role::TeamLead, Role::ProjectManager, Role::ProjectDirector] as $role) {
        $this->actingAs(userWithRole($role))->put(route('admin.devices.location', $this->pc), ['location' => 'studio'])->assertForbidden();
    }

    $this->actingAs($this->admin)->put(route('admin.devices.location', $this->pc), ['location' => 'rumah'])->assertSessionHasErrors('location');

    $browser = Device::factory()->create(['id' => 'web:'.Str::random(32), 'hostname' => 'Browser: Chrome, Windows']);
    $this->actingAs($this->admin)->put(route('admin.devices.location', $browser), ['location' => 'studio'])->assertNotFound();

    expect($this->pc->fresh()->location)->toBe(DeviceLocation::Unmarked)
        ->and($browser->fresh()->location)->toBe(DeviceLocation::Unmarked);

    $this->actingAs($this->admin)->get(route('admin.devices.index', ['jenis' => 'browser']))
        ->assertInertia(fn ($page) => $page->where('devices.data.0.location', null));
});

it('filters by location', function () {
    $studio = Device::factory()->create(['hostname' => 'PC-RENDER-01', 'location' => DeviceLocation::Studio]);

    $this->actingAs($this->admin)->get(route('admin.devices.index', ['lokasi' => 'studio']))
        ->assertInertia(fn ($page) => $page->where('filters.location', 'studio')->has('devices.data', 1)->where('devices.data.0.id', $studio->id));

    $this->actingAs($this->admin)->get(route('admin.devices.index', ['lokasi' => 'unmarked']))
        ->assertInertia(fn ($page) => $page->has('devices.data', 1)->where('devices.data.0.id', $this->pc->id));

    $this->actingAs($this->admin)->get(route('admin.devices.index', ['lokasi' => 'apa-saja']))
        ->assertInertia(fn ($page) => $page->where('filters.location', 'all')->has('devices.data', 2));
});
