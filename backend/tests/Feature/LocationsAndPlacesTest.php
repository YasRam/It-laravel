<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\DeviceType;
use App\Models\Location;
use App\Models\Place;
use Tests\TestCase;

class LocationsAndPlacesTest extends TestCase
{
    public function test_admin_manages_locations(): void
    {
        $this->actingAs($this->admin(), 'web');
        $id = $this->postJson('/api/locations', ['name' => 'Branch'])->assertCreated()->json('id');
        $this->postJson('/api/locations', ['name' => 'branch'])->assertStatus(400)->assertJson(['error' => 'Location already exists']);
        $this->patchJson("/api/locations/$id", ['name' => 'Branch 2'])->assertOk()->assertJsonPath('name', 'Branch 2');
        $this->postJson('/api/locations', ['name' => ''])->assertStatus(400)->assertJson(['error' => 'Name is required']);
        $this->deleteJson("/api/locations/$id")->assertNoContent();
    }

    public function test_location_with_devices_or_users_is_kept(): void
    {
        $this->actingAs($this->admin(), 'web');
        $main = $this->mainOffice();
        $this->makeUser('lou', ['viewer' => $main]);
        $this->deleteJson("/api/locations/{$main->id}")->assertStatus(400)->assertJson(['error' => 'Cannot delete location: users are assigned to it']);

        $other = Location::create(['name' => 'Other']);
        $place = $other->places()->create(['name' => 'Room']);
        Device::create(['device_type_id' => DeviceType::first()->id, 'place_id' => $place->id]);
        $this->deleteJson("/api/locations/{$other->id}")->assertStatus(400)->assertJson(['error' => 'Cannot delete location: some places have devices']);
    }

    public function test_provider_edits_only_their_locations(): void
    {
        $main = $this->mainOffice();
        $other = Location::create(['name' => 'Other']);
        $this->actingAs($this->makeUser('pam', ['provider' => $main]), 'web');

        $this->patchJson("/api/locations/{$other->id}", ['name' => 'Hijacked'])->assertStatus(403);
        $this->postJson('/api/locations', ['name' => 'New'])->assertStatus(403); // providers may not create locations
        $this->postJson('/api/places', ['location_id' => $other->id, 'name' => 'X'])->assertStatus(403);

        $id = $this->postJson('/api/places', ['location_id' => $main->id, 'name' => 'Floor 2'])->assertCreated()->json('id');
        $this->patchJson("/api/places/$id", ['name' => 'Floor 3'])->assertOk();
        $this->getJson('/api/places')->assertOk()->assertJsonCount(2);
        $this->getJson("/api/places?location_id={$other->id}")->assertStatus(403);
    }

    public function test_viewer_cannot_change_places(): void
    {
        $main = $this->mainOffice();
        $this->actingAs($this->makeUser('vic', ['viewer' => $main]), 'web');
        $place = Place::first();
        $this->getJson('/api/places')->assertOk();
        $this->patchJson("/api/places/{$place->id}", ['name' => 'No'])->assertStatus(403);
        $this->deleteJson("/api/places/{$place->id}")->assertStatus(403);
    }

    public function test_place_with_devices_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin(), 'web');
        $place = Place::first();
        Device::create(['device_type_id' => DeviceType::first()->id, 'place_id' => $place->id]);
        $this->deleteJson("/api/places/{$place->id}")->assertStatus(400);
    }
}
