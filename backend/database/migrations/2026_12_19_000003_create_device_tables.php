<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Device types (with Arabic/English names, order and extra fields), devices and their specs,
     * and decommissioning (requests and the archive of decommissioned devices).
     */
    public function up(): void
    {
        Schema::create('device_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('name_ar', 80)->nullable();
            $table->string('name_en', 80)->nullable();
            // main: specs and components; dependent: linked to a main/network device; network: internet source.
            $table->enum('category', ['main', 'dependent', 'network', 'other'])->default('other');
            $table->string('icon', 60)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('device_type_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_type_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('label_ar', 80)->nullable();
            $table->string('label_en', 80)->nullable();
            $table->enum('kind', ['text', 'number', 'date', 'select'])->default('text');
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->unique(['device_type_id', 'key']);
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            // A type with devices cannot be deleted.
            $table->foreignId('device_type_id')->constrained()->restrictOnDelete();
            $table->string('label', 200)->nullable();
            $table->string('model', 200)->nullable();
            $table->string('serial_number', 200)->nullable();
            $table->string('user', 200)->nullable();
            $table->enum('status', ['active', 'inactive', 'maintenance'])->default('active');
            $table->string('location', 200)->nullable();
            $table->string('purchase_date', 50)->nullable();
            $table->text('notes')->nullable();
            $table->text('technical_condition')->nullable();
            $table->text('reason_for_decommissioning')->nullable();
            $table->string('decommissioning_date', 50)->nullable();
            // A place with devices cannot be deleted (the API says so first).
            $table->foreignId('place_id')->nullable()->constrained()->restrictOnDelete();
            // Floor-map position and internet source (used by the maps section).
            $table->double('map_x')->nullable();
            $table->double('map_y')->nullable();
            $table->string('net_type', 20)->nullable();
            $table->foreignId('net_via_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('device_specs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->text('value');
            $table->unsignedInteger('position')->default(0);
            $table->index(['device_id', 'key']);
        });

        Schema::create('decommission_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('device_id')->index(); // kept after the device is gone (history)
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('technical_condition')->nullable();
            $table->text('reason_for_decommissioning')->nullable();
            $table->string('decommissioning_date', 50)->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
            $table->index(['device_id', 'status']);
        });

        Schema::create('decommissioned_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('original_device_id')->nullable();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 50);
            $table->string('model', 200)->nullable();
            $table->string('serial_number', 200)->nullable();
            $table->string('user', 200)->nullable();
            $table->string('status', 20)->default('decommissioned');
            $table->string('location', 200)->nullable();
            $table->string('purchase_date', 50)->nullable();
            $table->text('notes')->nullable();
            $table->text('technical_condition')->nullable();
            $table->text('reason_for_decommissioning')->nullable();
            $table->string('decommissioning_date', 50)->nullable();
            $table->timestamp('device_created_at')->nullable();
            $table->timestamp('decommissioned_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('decommissioned_devices');
        Schema::dropIfExists('decommission_requests');
        Schema::dropIfExists('device_specs');
        Schema::dropIfExists('devices');
        Schema::dropIfExists('device_type_fields');
        Schema::dropIfExists('device_types');
    }
};
