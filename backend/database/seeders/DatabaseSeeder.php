<?php

namespace Database\Seeders;

use App\Models\AcademicSemester;
use App\Models\Curriculum;
use App\Models\CurriculumSubject;
use App\Models\Enrolment;
use App\Models\EnrolmentImport;
use App\Models\Programme;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentSubjectHistory;
use App\Models\StudyPlan;
use App\Models\StudyPlanSubject;
use App\Models\Subject;
use App\Models\SubjectCategory;
use App\Models\SubjectPrerequisite;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $studentRole = Role::firstOrCreate(['name' => 'student']);

        $admin = User::create([
            'role_id' => $adminRole->id,
            'name' => 'Admin Staff',
            'email' => 'admin001@newinti.edu.my',
            'password' => Hash::make('password'),
            'status' => 'active',
        ]);

        $categories = collect([
            ['code' => 'CORE', 'name' => 'Programme Core'],
            ['code' => 'MPU', 'name' => 'MPU'],
        ])->mapWithKeys(fn ($c) => [$c['code'] => SubjectCategory::create($c)]);

        // 12 terms over ~2 years (7 weeks each, 2 subjects/term = 4 credits/term, 48 credits total)
        $semesterModels = [];
        for ($i = 1; $i <= 12; $i++) {
            $session = $i <= 6 ? '2026/2027' : '2027/2028';
            $semesterModels[$session.'-'.$i] = AcademicSemester::create([
                'academic_session' => $session,
                'semester_no' => $i,
                'label' => "Term $i ($session)",
                'allow_add_drop' => true,
            ]);
        }

        $programmes = [
            'DIB' => Programme::create(['code' => 'DIB-ODL', 'name' => 'Diploma in Business (ODL)', 'level' => 'Diploma', 'status' => 'active']),
            'BCSI' => Programme::create(['code' => 'BCSI-ODL', 'name' => 'Bachelor of Computer Science (ODL)', 'level' => 'Degree', 'status' => 'active']),
            'MBA' => Programme::create(['code' => 'MBA-ODL', 'name' => 'Master of Business Administration (ODL)', 'level' => 'Masters', 'status' => 'active']),
        ];

        // Shared MPU subjects (required by all programmes)
        $sharedSubjects = [
            ['code'=>'MPU101','name'=>'Philosophy and Current Issues','default_credit_hours'=>2,'cat'=>'MPU'],
            ['code'=>'MPU102','name'=>'Penghayatan Etika dan Peradaban','default_credit_hours'=>2,'cat'=>'MPU'],
            ['code'=>'MPU103','name'=>'National Language / Communication','default_credit_hours'=>2,'cat'=>'MPU'],
            ['code'=>'MPU104','name'=>'Entrepreneurship Skills','default_credit_hours'=>2,'cat'=>'MPU'],
            ['code'=>'MPU105','name'=>'Community Service','default_credit_hours'=>2,'cat'=>'MPU'], // extra option
        ];

        // Programme-specific core subjects (18 each) + 4 MPU in curriculum slots
        $core = [
            'DIB' => [
                ['DIB101','Principles of Management'],['DIB102','Business Mathematics'],
                ['DIB103','Microeconomics'],['DIB104','Macroeconomics'],
                ['DIB105','Financial Accounting'],['DIB106','Cost Accounting'],
                ['DIB107','Marketing Fundamentals'],['DIB108','Business Communication'],
                ['DIB109','Business Law'],['DIB110','Organizational Behaviour'],
                ['DIB111','Human Resource Management'],['DIB112','Operations Management'],
                ['DIB113','E-Commerce Fundamentals'],['DIB114','Business Statistics'],
                ['DIB115','Entrepreneurship'],['DIB116','International Business'],
                ['DIB117','Strategic Management'],['DIB118','Business Ethics'],
                ['DIB119','Fundamentals of Digital Business'],
            ],
            'BCSI' => [
                ['BCS101','Programming Fundamentals'],['BCS102','Discrete Mathematics'],
                ['BCS103','Computer Organization'],['BCS104','Data Structures'],
                ['BCS105','Object-Oriented Programming'],['BCS106','Database Systems'],
                ['BCS107','Operating Systems'],['BCS108','Computer Networks'],
                ['BCS109','Web Application Development'],['BCS110','Software Engineering'],
                ['BCS111','Algorithms Analysis'],['BCS112','Human Computer Interaction'],
                ['BCS113','Mobile Application Development'],['BCS114','Information Security'],
                ['BCS115','Cloud Computing'],['BCS116','Data Analytics'],
                ['BCS117','Artificial Intelligence Basics'],['BCS118','Capstone Project'],
                ['BCS119','Professional Ethics in Computing'],
            ],
            'MBA' => [
                ['MBA101','Managerial Economics'],['MBA102','Accounting for Managers'],
                ['MBA103','Organizational Leadership'],['MBA104','Marketing Management'],
                ['MBA105','Corporate Finance'],['MBA106','Business Research Methods'],
                ['MBA107','Operations & Supply Chain'],['MBA108','Strategic Management'],
                ['MBA109','Human Capital Management'],['MBA110','Business Analytics'],
                ['MBA111','International Business Strategy'],['MBA112','Digital Transformation'],
                ['MBA113','Entrepreneurship & Innovation'],['MBA114','Project Management'],
                ['MBA115','Corporate Governance & Ethics'],['MBA116','Change Management'],
                ['MBA117','Negotiation & Conflict Management'],['MBA118','MBA Research Project'],
                ['MBA119','Sustainable Business Practices'],
            ],
        ];

        $subjects = [];
        foreach ($sharedSubjects as $sd) {
            $subjects[$sd['code']] = Subject::create(['code'=>$sd['code'],'name'=>$sd['name'],'default_credit_hours'=>$sd['default_credit_hours'],'status'=>'active']);
        }
        foreach ($core as $prog => $list) {
            foreach ($list as [$code,$name]) {
                $subjects[$code] = Subject::create(['code'=>$code,'name'=>$name,'default_credit_hours'=>2,'status'=>'active']);
            }
        }

        $curriculums = [];
        foreach (['DIB','BCSI','MBA'] as $pk) {
            $curriculums[$pk] = Curriculum::create([
                'programme_id'=>$programmes[$pk]->id,
                'code'=>$programmes[$pk]->code.'-CUR-2026',
                'version'=>'2026',
                'effective_intake'=>'2026/01',
                'total_semesters'=>12,
                'total_credit_hours'=>48,
                'status'=>'active',
            ]);
        }

        $assign = function ($progKey, $code, $cat, $term, $credits=2, $comp=true, $elec=false, $sort=0) use ($curriculums,$subjects,$categories) {
            CurriculumSubject::create([
                'curriculum_id'=>$curriculums[$progKey]->id,
                'subject_id'=>$subjects[$code]->id,
                'subject_category_id'=>$categories[$cat]->id,
                'semester_no'=>$term,
                'credit_hours'=>$credits,
                'is_compulsory'=>$comp,
                'is_elective'=>$elec,
                'is_one_time_requirement'=>false,
                'sort_order'=>$sort,
            ]);
        };

        // Build 12-term structure per programme: 2 subjects/term, include 4 MPU (terms 1,3,5,7)
        foreach (['DIB','BCSI','MBA'] as $pk) {
            $cores = $core[$pk];
            $c = 0;
            // Term 1: core + MPU
            $assign($pk, $cores[$c++][0], 'CORE', 1, 2, true, false, 1);
            $assign($pk, 'MPU101', 'MPU', 1, 2, true, false, 2);
            // Term 2: core + MPU
            $assign($pk, $cores[$c++][0], 'CORE', 2, 2, true, false, 1);
            $assign($pk, 'MPU105', 'MPU', 2, 2, true, false, 2);
            // Term 3
            $assign($pk, $cores[$c++][0], 'CORE', 3, 2, true, false, 1);
            $assign($pk, 'MPU102', 'MPU', 3, 2, true, false, 2);
            // Term 4
            $assign($pk, $cores[$c++][0], 'CORE', 4, 2, true, false, 1);
            $assign($pk, $cores[$c++][0], 'CORE', 4, 2, true, false, 2);
            // Term 5
            $assign($pk, $cores[$c++][0], 'CORE', 5, 2, true, false, 1);
            $assign($pk, 'MPU103', 'MPU', 5, 2, true, false, 2);
            // Term 6
            $assign($pk, $cores[$c++][0], 'CORE', 6, 2, true, false, 1);
            $assign($pk, $cores[$c++][0], 'CORE', 6, 2, true, false, 2);
            // Term 7
            $assign($pk, $cores[$c++][0], 'CORE', 7, 2, true, false, 1);
            $assign($pk, 'MPU104', 'MPU', 7, 2, true, false, 2);
            // Term 8
            $assign($pk, $cores[$c++][0], 'CORE', 8, 2, true, false, 1);
            $assign($pk, $cores[$c++][0], 'CORE', 8, 2, true, false, 2);
            // Term 9
            $assign($pk, $cores[$c++][0], 'CORE', 9, 2, true, false, 1);
            $assign($pk, $cores[$c++][0], 'CORE', 9, 2, true, false, 2);
            // Term 10
            $assign($pk, $cores[$c++][0], 'CORE', 10, 2, true, false, 1);
            $assign($pk, $cores[$c++][0], 'CORE', 10, 2, true, false, 2);
            // Term 11
            $assign($pk, $cores[$c++][0], 'CORE', 11, 2, true, false, 1);
            $assign($pk, $cores[$c++][0], 'CORE', 11, 2, true, false, 2);
            // Term 12
            $assign($pk, $cores[$c++][0], 'CORE', 12, 2, true, false, 1);
            $assign($pk, $cores[$c++][0], 'CORE', 12, 2, true, false, 2);
        }

        // A few sensible prerequisites
        SubjectPrerequisite::create(['curriculum_id'=>$curriculums['BCSI']->id,'subject_id'=>$subjects['BCS104']->id,'prerequisite_subject_id'=>$subjects['BCS101']->id]);
        SubjectPrerequisite::create(['curriculum_id'=>$curriculums['BCSI']->id,'subject_id'=>$subjects['BCS105']->id,'prerequisite_subject_id'=>$subjects['BCS101']->id]);
        SubjectPrerequisite::create(['curriculum_id'=>$curriculums['BCSI']->id,'subject_id'=>$subjects['BCS111']->id,'prerequisite_subject_id'=>$subjects['BCS104']->id]);
        SubjectPrerequisite::create(['curriculum_id'=>$curriculums['BCSI']->id,'subject_id'=>$subjects['BCS118']->id,'prerequisite_subject_id'=>$subjects['BCS110']->id]);
        SubjectPrerequisite::create(['curriculum_id'=>$curriculums['DIB']->id,'subject_id'=>$subjects['DIB106']->id,'prerequisite_subject_id'=>$subjects['DIB105']->id]);
        SubjectPrerequisite::create(['curriculum_id'=>$curriculums['DIB']->id,'subject_id'=>$subjects['DIB117']->id,'prerequisite_subject_id'=>$subjects['DIB101']->id]);
        SubjectPrerequisite::create(['curriculum_id'=>$curriculums['MBA']->id,'subject_id'=>$subjects['MBA108']->id,'prerequisite_subject_id'=>$subjects['MBA101']->id]);
        SubjectPrerequisite::create(['curriculum_id'=>$curriculums['MBA']->id,'subject_id'=>$subjects['MBA118']->id,'prerequisite_subject_id'=>$subjects['MBA106']->id]);

        $studentsSpec = [
            ['INTISTUDENT001','Aina Rahman','DIB','2026/01',1,'active'],
            ['INTISTUDENT002','Bryan Lim','DIB','2026/01',2,'active'],
            ['INTISTUDENT003','Chloe Tan','DIB','2026/01',3,'active'],
            ['INTISTUDENT004','Daniel Wong','BCSI','2026/01',1,'active'],
            ['INTISTUDENT005','Esha Kumar','BCSI','2026/01',2,'active'],
            ['INTISTUDENT006','Farid Azman','BCSI','2026/01',3,'active'],
            ['INTISTUDENT007','Grace Lee','MBA','2026/01',1,'active'],
            ['INTISTUDENT008','Hafiz Ali','MBA','2026/01',2,'active'],
            ['INTISTUDENT009','Irene Chan','MBA','2026/01',3,'active'],
        ];

        $studentModels = [];
        foreach ($studentsSpec as $i => [$code,$name,$prog,$intake,$term,$status]) {
            $u = User::create([
                'role_id'=>$studentRole->id,
                'name'=>$name,
                'email'=>strtolower($code).'@newinti.edu.my',
                'password'=>Hash::make('password'),
                'status'=>'active',
            ]);
            $studentModels[$code] = Student::create([
                'user_id'=>$u->id,'student_code'=>$code,'full_name'=>$name,'email'=>$u->email,
                'contact_number'=>'01'.(20000000 + $i),'programme_id'=>$programmes[$prog]->id,
                'intake'=>$intake,'curriculum_id'=>$curriculums[$prog]->id,'current_semester'=>$term,
                'study_mode'=>'full_time',
                'academic_status'=>$status,'admission_date'=>'2026-01-12',
            ]);
        }

        $generatePlan = function(Student $student, $generatedBy=null) {
            $plan = StudyPlan::create([
                'student_id'=>$student->id,'curriculum_id'=>$student->curriculum_id,
                'generated_at'=>now(),'status'=>'active','generated_by'=>$generatedBy,'notes'=>null,
            ]);
            $cs = CurriculumSubject::where('curriculum_id',$student->curriculum_id)->get();
            foreach ($cs as $row) {
                StudyPlanSubject::create([
                    'study_plan_id'=>$plan->id,'subject_id'=>$row->subject_id,'academic_semester_id'=>null,
                    'planned_semester_no'=>$row->semester_no,'subject_category_id'=>$row->subject_category_id,
                    'credit_hours'=>$row->credit_hours,'status'=>'planned','source'=>'generated',
                ]);
            }
            return $plan;
        };

        foreach ($studentModels as $code => $student) {
            $plan = $generatePlan($student,$admin->id);
            // Seed some completed/enrolled history for term 1/2 students to demo portal behavior
            if (in_array($code, ['INTISTUDENT002','INTISTUDENT005','INTISTUDENT008'], true)) {
                // completed term 1
                $term1 = $plan->studyPlanSubjects()->where('planned_semester_no',1)->get();
                foreach ($term1 as $sps) {
                    StudentSubjectHistory::create(['student_id'=>$student->id,'subject_id'=>$sps->subject_id,'grade'=>'B','result_status'=>'passed','credit_hours_earned'=>$sps->credit_hours,'completed_at'=>'2026-03-01']);
                    $sps->update(['status'=>'completed']);
                }
                // enrolled term 2 (selected/enrolled)
                $term2 = $plan->studyPlanSubjects()->where('planned_semester_no',2)->where('source','generated')->take(2)->get();
                foreach ($term2 as $sps) {
                    Enrolment::create(['student_id'=>$student->id,'subject_id'=>$sps->subject_id,'academic_session'=>'2026/2027','semester_no'=>2,'enrolment_status'=>'Enrolled','source'=>'manual']);
                }
            }
            if (in_array($code, ['INTISTUDENT003','INTISTUDENT006','INTISTUDENT009'], true)) {
                // completed term 1 and term 2
                foreach ([1,2] as $t) {
                    $rows = $plan->studyPlanSubjects()->where('planned_semester_no',$t)->get();
                    foreach ($rows as $sps) {
                        StudentSubjectHistory::create(['student_id'=>$student->id,'subject_id'=>$sps->subject_id,'grade'=>'A','result_status'=>'passed','credit_hours_earned'=>$sps->credit_hours,'completed_at'=>'2026-04-01']);
                        $sps->update(['status'=>'completed']);
                    }
                }
            }
        }

        EnrolmentImport::create([
            'uploaded_by'=>$admin->id,'file_name'=>'sample_tcms_import.csv','file_path'=>null,
            'academic_session'=>'2026/2027','status'=>'completed','total_rows'=>4,'valid_rows'=>4,'invalid_rows'=>0,'duplicate_rows'=>0,'imported_at'=>now(),
        ]);
    }
}
