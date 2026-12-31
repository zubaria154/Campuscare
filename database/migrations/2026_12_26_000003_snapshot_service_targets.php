<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('issues', function (Blueprint $table) {
            $table->unsignedSmallInteger('target_hours')->nullable();
        });
        DB::table('departments')->orderBy('id')->each(function ($department) {
            DB::table('issues')->where('department_id', $department->id)
                ->update(['target_hours' => $department->slas_hours]);
        });
    }

    public function down(): void
    {
        Schema::table('issues', fn (Blueprint $table) => $table->dropColumn('target_hours'));
    }
};
