<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->foreignId('head_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('email')->nullable();
            $t->unsignedSmallInteger('slas_hours')->default(48);
            $t->timestamps();
        });
        foreach (['users', 'issues'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            });
        }
        Schema::create('comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('issue_id')->index()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('comments')->nullOnDelete();
            $t->text('body');
            $t->boolean('is_internal')->default(false);
            $t->timestamps();
        });
        Schema::create('attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $t->string('filename');
            $t->string('filepath')->unique();
            $t->string('file_type');
            $t->unsignedBigInteger('file_size');
            $t->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('bookmarks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['user_id', 'issue_id']);
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['notifiable_type','notifiable_id','read_at'], 'notice_inbox');
        });
        Schema::create('feedback', function (Blueprint $t) {
            $t->id();
            $t->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->unsignedTinyInteger('rating');
            $t->text('comment')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['issue_id','user_id']);
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE feedback ADD CONSTRAINT valid_rating CHECK (rating BETWEEN 1 AND 5)');
        } elseif (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT','UPDATE'] as $event) {
                DB::statement("CREATE TRIGGER rating_$event BEFORE $event ON feedback WHEN NEW.rating NOT BETWEEN 1 AND 5 OR typeof(NEW.rating) != 'integer' BEGIN SELECT RAISE(ABORT, 'Invalid rating'); END");
            }
        }
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value');
            $t->string('description')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action');
            $t->json('details')->nullable();
            $t->ipAddress('ip_address')->nullable();
            $t->text('user_agent')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs','settings','feedback','notifications','bookmarks','attachments','comments'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (['issues','users'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('department_id'));
        }
        Schema::dropIfExists('departments');
    }
};
