<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** History of Query Lab runs (app database, not SQL Server). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lab_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('query_key', 40)->index();
            $table->string('label');
            $table->string('connection', 40);
            $table->string('kind', 12)->default('run'); // run | estimated | actual
            $table->unsignedSmallInteger('times')->default(1);
            $table->boolean('ok')->default(true);
            $table->float('median_ms')->nullable();
            $table->float('min_ms')->nullable();
            $table->float('p95_ms')->nullable();
            $table->float('sql_ms')->nullable();
            $table->unsignedInteger('row_count')->nullable();
            $table->unsignedBigInteger('reads')->nullable();
            $table->float('plan_cost')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_runs');
    }
};
