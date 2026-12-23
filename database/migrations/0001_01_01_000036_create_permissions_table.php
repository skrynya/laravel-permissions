<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('permissions.connection'));
        $schema->create(config('permissions.stores.global.table'), function (Blueprint $table): void {
            if (config('permissions.stores.global.id_generator') !== null) {
                $table->unsignedBigInteger('id')->primary();
            } else {
                $table->id();
            }
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });
    }

    public function down(): void
    {
        Schema::connection(config('permissions.connection'))->dropIfExists(config('permissions.stores.global.table'));
    }
};
