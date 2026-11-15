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
    Schema::table('validation_photos', function (Blueprint $t) {
        $t->string('thumbnail_path')->nullable();
        $t->timestamp('processed_at')->nullable();
    });

    Schema::create('report_exports', function (Blueprint $t) {
        $t->id();
        $t->foreignId('user_id')->constrained()->cascadeOnDelete();
        $t->string('month', 7);
        $t->string('status', 20)->default('pending');   // pending | processing | done | failed
        $t->string('disk', 30)->default('local');
        $t->string('file_path')->nullable();
        $t->unsignedInteger('row_count')->nullable();
        $t->text('error')->nullable();
        $t->timestamp('started_at')->nullable();
        $t->timestamp('finished_at')->nullable();
        $t->timestamps();
        $t->index(['user_id', 'status']);
    });
}

public function down(): void
{
    Schema::dropIfExists('report_exports');

    Schema::table('validation_photos', function (Blueprint $t) {
        $t->dropColumn(['thumbnail_path', 'processed_at']);
    });
}
};
