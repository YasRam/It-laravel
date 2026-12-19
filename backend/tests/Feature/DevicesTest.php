<?php

namespace Tests\Feature;

use App\Models\DecommissionedDevice;
use App\Models\DecommissionRequest;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\Location;
use App\Models\Place;
use App\Support\TypeFields;
use Tests\TestCase;

class DevicesTest extends TestCase
{
    private function place(): Place
    {
        return Place::where('location_id', $this->mainOffice()->id)->first();
    }

    public function test_create_update_and_delete(): void
    {
        $this->actingAs($this->admin(), 'web');
        $res = $this->postJson('/api/devices', ['type' => 'printer', 'model' => 'HP 400', 'place_id' => $this->place()->id])
            ->assertCreated()
            ->assertJsonPath('type', 'printer')
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('location_name', 'Main Office');
        $id = $res->json('id');

        $this->putJson("/api/devices/$id", ['serial_number' => 'SN1', 'status' => 'maintenance'])
            ->assertOk()->assertJsonPath('serial_number', 'SN1')->assertJsonPath('model', 'HP 400')->assertJsonPath('status', 'maintenance');
        $this->patchJson("/api/devices/$id/status", ['status' => 'broken'])->assertStatus(400);
        $this->getJson('/api/devices')->assertOk()->assertJsonCount(1);
        $this->deleteJson("/api/devices/$id")->assertNoContent();
    }

    public function test_type_and_place_rules(): void
    {
        $this->actingAs($this->makeUser('pro', ['provider' => $this->mainOffice()]), 'web');
        $this->postJson('/api/devices', ['place_id' => $this->place()->id])->assertStatus(400)->assertJson(['error' => 'Type is required']);
        $this->postJson('/api/devices', ['type' => 'nope', 'place_id' => $this->place()->id])->assertStatus(400);
        $this->postJson('/api/devices', ['type' => 'pc'])->assertStatus(400)->assertJson(['error' => 'Place is required']);
    }

    public function test_extra_fields_are_checked_and_saved_as_specs(): void
    {
        $this->actingAs($this->admin(), 'web');
        $type = DeviceType::where('name', 'pc')->first();
        TypeFields::saveDefinitions($type, TypeFields::readDefinitions([
            ['label_en' => 'RAM', 'kind' => 'number', 'required' => true],
            ['label_en' => 'OS', 'kind' => 'select', 'options' => ['Windows', 'Linux']],
        ]));
        $place = $this->place()->id;
        $this->postJson('/api/devices', ['type' => 'pc', 'place_id' => $place])->assertStatus(400)->assertJson(['error' => 'RAM is required']);
        $this->postJson('/api/devices', ['type' => 'pc', 'place_id' => $place, 'fields' => ['ram' => 'lots']])->assertStatus(400)->assertJson(['error' => 'RAM must be a number']);
        $this->postJson('/api/devices', ['type' => 'pc', 'place_id' => $place, 'fields' => ['ram' => '16', 'os' => 'Mac']])->assertStatus(400);
        $id = $this->postJson('/api/devices', ['type' => 'pc', 'place_id' => $place, 'fields' => ['ram' => '16', 'os' => 'Linux']])
            ->assertCreated()->assertJsonPath('specs.ram', '16')->json('id');
        // Editing other parts does not ask for required fields again.
        $this->putJson("/api/devices/$id", ['model' => 'Dell'])->assertOk()->assertJsonPath('specs.os', 'Linux');
    }

    public function test_users_see_and_change_only_their_locations(): void
    {
        $main = $this->mainOffice();
        $other = Location::create(['name' => 'Other']);
        $otherPlace = $other->places()->create(['name' => 'Hall']);
        $pc = DeviceType::where('name', 'pc')->first()->id;
        $mine = Device::create(['device_type_id' => $pc, 'place_id' => $this->place()->id]);
        $theirs = Device::create(['device_type_id' => $pc, 'place_id' => $otherPlace->id]);

        $this->actingAs($this->makeUser('ula', ['user' => $main]), 'web');
        $this->getJson('/api/devices')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $mine->id);
        $this->getJson("/api/devices/{$theirs->id}")->assertStatus(403);
        $this->putJson("/api/devices/{$theirs->id}", ['model' => 'x'])->assertStatus(403);
        $this->patchJson("/api/devices/{$mine->id}/place", ['place_id' => $otherPlace->id])->assertStatus(403);
        $this->postJson('/api/devices', ['type' => 'pc', 'place_id' => $otherPlace->id])->assertStatus(403);
        // The "user" role may not delete devices.
        $this->deleteJson("/api/devices/{$mine->id}")->assertStatus(403);
    }

    public function test_permission_is_checked_per_location(): void
    {
        $main = $this->mainOffice();
        $other = Location::create(['name' => 'Other']);
        $otherPlace = $other->places()->create(['name' => 'Hall']);
        $pc = DeviceType::where('name', 'pc')->first()->id;
        $there = Device::create(['device_type_id' => $pc, 'place_id' => $otherPlace->id]);

        // Provider in Main Office, only a viewer in Other: may see the device there but not change it.
        $this->actingAs($this->makeUser('mix', ['provider' => $main, 'viewer' => $other]), 'web');
        $this->getJson("/api/devices/{$there->id}")->assertOk();
        $this->putJson("/api/devices/{$there->id}", ['model' => 'x'])->assertStatus(403);
    }

    public function test_viewer_is_read_only(): void
    {
        $this->actingAs($this->makeUser('val', ['viewer' => $this->mainOffice()]), 'web');
        $this->getJson('/api/devices')->assertOk();
        $this->postJson('/api/devices', ['type' => 'pc', 'place_id' => $this->place()->id])->assertStatus(403);
    }

    public function test_bulk_import(): void
    {
        $this->actingAs($this->makeUser('bulk', ['provider' => $this->mainOffice()]), 'web');
        $this->postJson('/api/devices/bulk', ['devices' => [
            ['type' => 'pc', 'model' => 'A'],
            ['model' => 'no type: skipped'],
            ['type' => 'Printer', 'location' => 'Floor 1'],
        ]])->assertCreated()->assertJsonPath('created', 2);
        $this->postJson('/api/devices/bulk', ['devices' => [['type' => 'pc', 'model' => str_repeat('x', 201)]]])
            ->assertStatus(400)->assertJson(['error' => 'Row 1: Model must be at most 200 characters']);
        $this->assertSame(2, Device::count());
    }

    public function test_decommission_request_and_direct_decommission(): void
    {
        $pc = DeviceType::where('name', 'pc')->first()->id;
        $device = Device::create(['device_type_id' => $pc, 'place_id' => $this->place()->id, 'model' => 'Old']);

        $this->actingAs($this->makeUser('usr', ['user' => $this->mainOffice()]), 'web');
        $this->postJson('/api/decommission-requests', ['device_id' => $device->id, 'reason_for_decommissioning' => 'Broken'])->assertCreated();
        $this->postJson('/api/decommission-requests', ['device_id' => $device->id])->assertStatus(400);
        $this->patchJson("/api/devices/{$device->id}/decommission")->assertStatus(403);

        // Another person signs in: new session, no cached user.
        session()->flush();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin(), 'web');
        $this->patchJson("/api/devices/{$device->id}/decommission", ['technical_condition' => 'Dead'])
            ->assertOk()->assertJsonPath('type', 'pc')->assertJsonPath('technical_condition', 'Dead');
        $this->assertNull(Device::find($device->id));
        $this->assertSame('cancelled', DecommissionRequest::first()->status);
        $this->getJson('/api/decommissioned-devices')->assertOk()->assertJsonPath('0.location_name', 'Main Office');
        $this->assertSame(1, DecommissionedDevice::count());
    }
}
