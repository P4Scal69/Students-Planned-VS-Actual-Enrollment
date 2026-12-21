<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Ensure CORE category exists
        $coreCat = DB::table('subject_categories')->where('code', 'CORE')->first();
        if (!$coreCat) {
            $coreCatId = DB::table('subject_categories')->insertGetId([
                'code' => 'CORE',
                'name' => 'Programme Core',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $coreCatId = $coreCat->id;
        }

        // DBA programme
        $progId = DB::table('programmes')->insertGetId([
            'code' => 'DBA-ODL',
            'name' => 'Doctor of Business Administration (ODL)',
            'level' => 'PG',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // DBA subjects (from hardcoded dbaModules const)
        $subjects = [
            ['code' => 'DBA8601E', 'name' => 'Advanced Business Research Methods', 'credits' => 6],
            ['code' => 'DBA7106E', 'name' => 'Advanced Marketing Management', 'credits' => 4],
            ['code' => 'DBA7105E', 'name' => 'Accounting and Finance for Decision Making', 'credits' => 4],
            ['code' => 'DBA7102E', 'name' => 'Innovation and Technology Management', 'credits' => 4],
            ['code' => 'DBA7104E', 'name' => 'Advanced Statistics and Decision Analysis', 'credits' => 4],
            ['code' => 'DBA8302E', 'name' => 'Business Process Management', 'credits' => 3],
            ['code' => 'DBA8301E', 'name' => 'Advanced Managerial Economics', 'credits' => 3],
            ['code' => 'DBA7108E', 'name' => 'Strategic Human Resource Management', 'credits' => 4],
            ['code' => 'DBA7109E', 'name' => 'Corporate Entrepreneurial Strategies', 'credits' => 4],
            ['code' => 'DBA7110E', 'name' => 'Advanced Strategic Management', 'credits' => 4],
            ['code' => 'DBA7111E', 'name' => 'Dissertation', 'credits' => 40],
        ];

        $subjectIds = [];
        foreach ($subjects as $s) {
            $subjectIds[$s['code']] = DB::table('subjects')->insertGetId([
                'code' => $s['code'],
                'name' => $s['name'],
                'description' => null,
                'default_credit_hours' => $s['credits'],
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // DBA curriculum
        $currId = DB::table('curriculums')->insertGetId([
            'programme_id' => $progId,
            'code' => 'DBA-ODL-CUR-2026',
            'version' => '2026',
            'effective_intake' => '2026/01',
            'total_semesters' => 6,
            'total_credit_hours' => array_sum(array_column($subjects, 'credits')),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // DBA curriculum subjects (term mapping from the official plan PDF)
        $termMap = [
            'DBA8301E' => 1, 'DBA7102E' => 1,
            'DBA8302E' => 2, 'DBA7104E' => 2,
            'DBA7105E' => 3, 'DBA7106E' => 3,
            'DBA8601E' => 4, 'DBA7108E' => 4,
            'DBA7109E' => 5, 'DBA7110E' => 5,
            'DBA7111E' => 6,
        ];
        $sort = 1;
        foreach ($subjects as $s) {
            DB::table('curriculum_subjects')->insert([
                'curriculum_id' => $currId,
                'subject_id' => $subjectIds[$s['code']],
                'subject_category_id' => $coreCatId,
                'semester_no' => $termMap[$s['code']],
                'credit_hours' => $s['credits'],
                'is_compulsory' => true,
                'is_elective' => false,
                'is_one_time_requirement' => false,
                'sort_order' => $sort++,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Prerequisite: Dissertation (DBA7111E) requires Advanced Business Research Methods (DBA8601E)
        DB::table('subject_prerequisites')->insert([
            'curriculum_id' => $currId,
            'subject_id' => $subjectIds['DBA7111E'],
            'prerequisite_subject_id' => $subjectIds['DBA8601E'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('subject_prerequisites')
            ->join('subjects as s', 'subject_prerequisites.subject_id', '=', 's.id')
            ->where('s.code', 'like', 'DBA%')
            ->delete();
        DB::table('subject_prerequisites')
            ->join('subjects as s', 'subject_prerequisites.prerequisite_subject_id', '=', 's.id')
            ->where('s.code', 'like', 'DBA%')
            ->delete();

        DB::table('curriculum_subjects')
            ->join('subjects as s', 'curriculum_subjects.subject_id', '=', 's.id')
            ->where('s.code', 'like', 'DBA%')
            ->delete();

        DB::table('subjects')->where('code', 'like', 'DBA%')->delete();
        DB::table('curriculums')->where('code', 'like', 'DBA%')->delete();
        DB::table('programmes')->where('code', 'like', 'DBA%')->delete();
    }
};