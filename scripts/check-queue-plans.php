<?php

use Illuminate\Support\Facades\DB;

// Included only by verify-mysql84.php, after it checks the empty, isolated test schema.
return static function (): void {
    $category = DB::table('categories')->value('id');
    $people = [];
    foreach (['staff', 'student'] as $role) {
        for ($n = 0; $n < 32; $n++) {
            $people[$role][] = DB::table('users')->insertGetId([
                'name' => 'Plan fixture', 'email' => "queue-$role-$n@example.invalid",
                'password' => 'disabled', 'role' => $role, 'status' => 'disabled',
            ]);
        }
    }

    // 128 rows per person, including tied timestamps and deleted reports.
    for ($batch = 0; $batch < 16; $batch++) {
        $rows = [];
        for ($i = 0; $i < 256; $i++) {
            $n = $batch * 256 + $i;
            $date = gmdate('Y-m-d H:i:s', 1767225600 + 60 * intdiv($n, 64));
            $rows[] = [
                'reporter_id' => $people['student'][$n % 32],
                'assigned_to' => $people['staff'][($n * 7 + intdiv($n, 64)) % 32],
                'category_id' => $category, 'title' => 'Queue plan fixture', 'description' => 'Test',
                'priority' => 'medium', 'location_building' => 'B', 'location_floor' => '1',
                'location_room' => '101', 'status' => 'assigned', 'created_at' => $date,
                'deleted_at' => $n % 5 === 0 ? $date : null,
            ];
        }
        DB::table('issues')->insert($rows);
    }
    DB::select('ANALYZE TABLE issues');
    foreach (['staff' => 'assigned_to', 'student' => 'reporter_id'] as $role => $column) {
        $sql = "SELECT * FROM issues WHERE deleted_at IS NULL AND $column = ? ORDER BY created_at DESC, id DESC LIMIT 20";
        $baseline = str_replace('FROM issues', 'FROM issues IGNORE INDEX (issues_staff_queue, issues_student_queue)', $sql);
        $bindings = [$people[$role][0]];
        $before = DB::selectOne('EXPLAIN FORMAT=TRADITIONAL '.$baseline, $bindings);
        $after = DB::selectOne('EXPLAIN FORMAT=TRADITIONAL '.$sql, $bindings);
        $ids = fn (string $query) => array_column(DB::select($query, $bindings), 'id');
        $expected = $ids($baseline);
        check(count($expected) === 20 && $ids($sql) === $expected, "Changed $role page or tie ordering.");
        foreach (['baseline' => $before, 'indexed' => $after] as $label => $plan) {
            echo "$role $label: key=$plan->key rows_estimate=$plan->rows extra=$plan->Extra\n";
        }
        check(
            $after->key === "issues_{$role}_queue" && ! str_contains($after->Extra ?? '', 'filesort'),
            "Check $role index selection and ordering."
        );
    }
};
