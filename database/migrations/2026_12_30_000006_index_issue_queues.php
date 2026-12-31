<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // All live queues exclude soft deletes. Keep the single-column FK indexes
        // independent so InnoDB can roll back these indexes without losing a FK.
        Schema::table('issues', function (Blueprint $table) {
            $table->index(['deleted_at', 'reporter_id', 'created_at', 'id'], 'issues_student_queue');
            $table->index(['deleted_at', 'assigned_to', 'created_at', 'id'], 'issues_staff_queue');
        });
    }

    public function down(): void
    {
        Schema::table('issues', function (Blueprint $table) {
            $table->dropIndex('issues_staff_queue');
            $table->dropIndex('issues_student_queue');
        });
    }
};
