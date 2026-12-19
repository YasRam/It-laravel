<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\DeviceType;
use App\Models\Place;
use Tests\TestCase;

class DeviceTypesTest extends TestCase
{
    public function test_everyone_signed_in_can_list_types(): void
    {
        $this->actingAs($this->makeUser('req', ['requester' => $this->mainOffice()]), 'web');
        $this->getJson('/api/device-types')->assertOk()->assertJsonFragment(['name' => 'printer']);
    }

    public function test_create_with_names_and_fields(): void
    {
        $this->actingAs($this->admin(), 'web');
        $res = $this->postJson('/api/device-types', [
            'name_en' => 'Label Printer', 'name_ar' => 'طابعة ملصقات', 'category' => 'dependent',
            'fields' => [
                ['label_en' => 'Paper width', 'kind' => 'number', 'required' => true],
                ['label_ar' => 'اللون', 'kind' => 'select', 'options' => 'red, blue'],
            ],
        ])->assertCreated();
        $res->assertJsonPath('name', 'label printer')
            ->assertJsonPath('fields.0.key', 'paper_width')
            ->assertJsonPath('fields.1.key', 'field_2')
            ->assertJsonPath('fields.1.options', ['red', 'blue']);

        $this->postJson('/api/device-types', ['name' => 'LABEL PRINTER'])->assertStatus(400)->assertJson(['error' => 'Device type already exists']);
        $this->postJson('/api/device-types', ['name' => 'x', 'category' => 'weird'])->assertStatus(400);
        $this->postJson('/api/device-types', ['name' => 'y', 'fields' => [['kind' => 'text']]])->assertStatus(400)->assertJson(['error' => 'Every field needs a name']);
    }

    public function test_rename_keeps_devices_and_order_must_list_every_type(): void
    {
        $this->actingAs($this->admin(), 'web');
        $type = DeviceType::where('name', 'pc')->first();
        $device = Device::create(['device_type_id' => $type->id, 'place_id' => Place::first()->id]);
        $this->putJson("/api/device-types/{$type->id}", ['name' => 'desktop'])->assertOk();
        $this->assertSame('desktop', $device->fresh()->toApi()['type']);

        $ids = DeviceType::orderBy('position')->pluck('id')->all();
        $this->putJson('/api/device-types/order', ['ids' => array_slice($ids, 1)])->assertStatus(400);
        $this->putJson('/api/device-types/order', ['ids' => array_reverse($ids)])->assertOk();
        $this->assertSame(end($ids), DeviceType::orderBy('position')->value('id'));
    }

    public function test_type_in_use_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin(), 'web');
        $type = DeviceType::where('name', 'laptop')->first();
        Device::create(['device_type_id' => $type->id, 'place_id' => Place::first()->id]);
        $this->deleteJson("/api/device-types/{$type->id}")->assertStatus(400);
        $free = DeviceType::where('name', 'tablet')->first();
        $this->deleteJson("/api/device-types/{$free->id}")->assertNoContent();
    }

    public function test_user_role_cannot_change_types(): void
    {
        $this->actingAs($this->makeUser('uma', ['user' => $this->mainOffice()]), 'web');
        $this->postJson('/api/device-types', ['name' => 'thing'])->assertStatus(403);
        $type = DeviceType::first();
        $this->deleteJson("/api/device-types/{$type->id}")->assertStatus(403);
    }
}
