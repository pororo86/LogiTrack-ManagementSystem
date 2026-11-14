<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
{
    Schema::table('shipment_validations', function (Blueprint $t) {
        $t->string('client_uuid', 64)->nullable();
        $t->unique(['shipment_id', 'client_uuid']);
    });
}

public function down(): void
{
    Schema::table('shipment_validations', function (Blueprint $t) {
        $t->dropUnique(['shipment_id', 'client_uuid']);
        $t->dropColumn('client_uuid');
    });
}
};
