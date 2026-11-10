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
    Schema::create('settings', function (Blueprint $t) {
        $t->id();
        $t->string('key', 100)->unique();
        $t->jsonb('value')->nullable();
        $t->timestamps();
    });
}

public function down(): void
{
    Schema::dropIfExists('settings');
}
};
