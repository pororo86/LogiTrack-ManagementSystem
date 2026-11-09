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
    Schema::table('drivers', function (Blueprint $t) {
        $t->string('company_name', 150)->nullable();
    });

    Schema::table('shipments', function (Blueprint $t) {
        $t->string('company_name', 150)->nullable();
        $t->string('failure_category', 30)->nullable();
    });
}

public function down(): void
{
    Schema::table('drivers', fn (Blueprint $t) => $t->dropColumn('company_name'));
    Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn(['company_name', 'failure_category']));
}
};
