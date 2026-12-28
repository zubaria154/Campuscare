<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->enum('role', ['student','staff','admin'])->default('student');
            $t->enum('status', ['pending','active','disabled'])->default('pending');
            $t->string('phone')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->morphs('tokenable');
            $t->string('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('description')->nullable();
            $t->string('icon')->nullable();
            $t->string('color_code')->nullable();
            $t->enum('default_priority', ['high','medium','low'])->default('medium');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        foreach (['Wi-Fi / Network','Electrical','Plumbing','Cleanliness','Furniture / Equipment','Safety','Other'] as $name) {
            DB::table('categories')->insert(['name' => $name]);
        }
        Schema::create('issues', function (Blueprint $t) {
            $t->id();
            $t->string('title', 100);
            $t->text('description');
            $t->foreignId('category_id')->constrained()->restrictOnDelete();
            $t->enum('priority', ['high','medium','low']);
            $t->enum('status', ['submitted','acknowledged','assigned','in_progress','resolved','closed'])->index();
            foreach (['building','floor','room'] as $key) {
                $t->string('location_'.$key);
            }
            $t->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->index('created_at');
            $t->softDeletes();
        });
        Schema::create('issue_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $t->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $t->string('old_status')->nullable();
            $t->string('new_status');
            $t->text('note')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['issue_history','issues','categories','personal_access_tokens','users'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
