<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Master perusahaan tujuan + warehouse
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('type', 20)->default('customer');          // customer | warehouse
            $t->text('address')->nullable();
            $t->string('city')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();           // null = "Belum diatur"
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedSmallInteger('validation_radius')->default(150);
            $t->string('receiver_name')->nullable();
            $t->string('status', 30)->default('needs_verification');
            $t->timestamps();
            $t->softDeletes();
            $t->index(['type', 'status']);
        });

        Schema::create('vehicles', function (Blueprint $t) {
            $t->id();
            $t->string('vehicle_code', 30)->unique();
            $t->string('plate_number', 20)->unique();
            $t->string('type', 30);                               // Truk Box, Pickup, Engkel
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->unsignedInteger('capacity_kg')->nullable();
            $t->string('status', 20)->default('ready');
            $t->timestamps();
            $t->softDeletes();
            $t->index('status');
        });

        Schema::create('drivers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('driver_code', 30)->unique();
            $t->string('phone', 30)->nullable();
            $t->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete(); // kendaraan saat ini
            $t->string('status', 20)->default('offline');
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index('status');
        });

        Schema::create('shipments', function (Blueprint $t) {
            $t->id();
            $t->string('shipment_number', 40)->unique();
            $t->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 30)->default('draft');
            $t->boolean('return_to_warehouse')->default(false);
            $t->string('cargo_type')->nullable();
            $t->unsignedInteger('package_count')->nullable();
            $t->decimal('total_weight_kg', 10, 2)->nullable();
            $t->timestamp('eta_at')->nullable();
            $t->timestamp('start_time')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->text('cancelled_reason')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index('status');
            $t->index(['driver_id', 'status']);
        });

        Schema::create('shipment_destinations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('sequence');
            // Salinan data supaya riwayat tidak berubah saat master diedit
            $t->string('company_name');
            $t->text('address')->nullable();
            $t->string('city')->nullable();
            $t->decimal('latitude', 10, 7);
            $t->decimal('longitude', 10, 7);
            $t->unsignedSmallInteger('validation_radius')->default(150);
            $t->string('status', 20)->default('pending');
            $t->timestamp('arrival_time')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['shipment_id', 'sequence']);
        });

        Schema::create('shipment_status_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $t->string('from_status', 30)->nullable();
            $t->string('to_status', 30);
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('note')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['shipment_id', 'created_at']);
        });

        // Satu bukti = foto + GPS
        Schema::create('shipment_validations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('destination_id')->nullable()->constrained('shipment_destinations')->nullOnDelete();
            $t->foreignId('driver_id')->constrained();
            $t->string('validation_type', 30);
            $t->decimal('latitude', 10, 7);
            $t->decimal('longitude', 10, 7);
            $t->float('accuracy');
            $t->float('distance_from_destination')->nullable();
            $t->unsignedSmallInteger('validation_radius')->nullable();
            $t->boolean('gps_valid');
            $t->timestamp('captured_at');                          // jam perangkat
            $t->timestamp('received_at');                          // jam server
            $t->string('status_before', 30)->nullable();
            $t->string('status_after', 30)->nullable();
            $t->text('remarks')->nullable();
            $t->timestamps();
            $t->index(['shipment_id', 'validation_type']);
            $t->index('driver_id');
        });

        Schema::create('validation_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('validation_id')->constrained('shipment_validations')->cascadeOnDelete();
            $t->string('disk', 30)->default('local');
            $t->string('file_path');
            $t->string('original_name')->nullable();
            $t->string('mime_type', 50);
            $t->unsignedInteger('file_size');
            $t->unsignedSmallInteger('width')->nullable();
            $t->unsignedSmallInteger('height')->nullable();
            $t->jsonb('exif_data')->nullable();                    // info tambahan saja
            $t->timestamps();
        });

        Schema::create('driver_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $t->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('latitude', 10, 7);
            $t->decimal('longitude', 10, 7);
            $t->float('accuracy')->nullable();
            $t->float('speed')->nullable();
            $t->float('heading')->nullable();
            $t->timestamp('recorded_at');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['driver_id', 'recorded_at']);
            $t->index(['shipment_id', 'recorded_at']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 60);
            $t->nullableMorphs('auditable');
            $t->jsonb('old_values')->nullable();
            $t->jsonb('new_values')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach ([
            'audit_logs', 'driver_locations', 'validation_photos', 'shipment_validations',
            'shipment_status_histories', 'shipment_destinations', 'shipments',
            'drivers', 'vehicles', 'companies',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};