<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('default_priority', 16)->default('medium');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('building');
            $table->string('floor', 64);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['building', 'floor']);
        });

        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description');
            $table->string('room_or_area')->nullable();
            $table->string('priority', 16)->default('medium');
            $table->string('status', 32)->default('submitted');
            $table->timestamp('sla_due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['reporter_id', 'created_at']);
            $table->index(['assigned_to', 'status']);
            $table->index(['department_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index(['category_id', 'created_at']);
            $table->index(['location_id', 'created_at']);
            $table->index(['status', 'resolved_at']);

            if (DB::getDriverName() === 'mysql') {
                $table->fullText(['title', 'description']);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issues');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('categories');
    }
};
