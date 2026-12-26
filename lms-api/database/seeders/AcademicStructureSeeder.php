<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Semester;
use Illuminate\Database\Seeder;

class AcademicStructureSeeder extends Seeder
{
    /**
     * Seed the reference university hierarchy. No users, courses or
     * enrollments are created; courses can be attached later by instructors.
     */
    public function run(): void
    {
        $institution = Institution::query()->firstOrCreate(
            ['slug' => 'eduvia-university'],
            [
                'name' => 'Eduvia University',
                'short_name' => 'Eduvia',
                'email' => 'registry@eduvia.example',
                'website' => 'https://eduvia.example',
                'timezone' => 'UTC',
            ],
        );

        $structure = [
            [
                'name' => 'Faculty of Computing & Engineering',
                'code' => 'FCE',
                'slug' => 'computing-engineering',
                'description' => 'Software, data, systems and engineering disciplines.',
                'departments' => [
                    [
                        'name' => 'Department of Computer Science',
                        'code' => 'CS',
                        'slug' => 'computer-science',
                        'description' => 'Programming, algorithms, software engineering and intelligent systems.',
                        'programs' => [
                            ['name' => 'BSc Computer Science', 'code' => 'BSC-CS', 'slug' => 'bsc-computer-science', 'degree_type' => 'Bachelor', 'duration_years' => 4],
                            ['name' => 'MSc Data Science', 'code' => 'MSC-DS', 'slug' => 'msc-data-science', 'degree_type' => 'Master', 'duration_years' => 2],
                        ],
                    ],
                    [
                        'name' => 'Department of Software Engineering',
                        'code' => 'SE',
                        'slug' => 'software-engineering',
                        'description' => 'Applied software design, architecture and delivery.',
                        'programs' => [
                            ['name' => 'BSc Software Engineering', 'code' => 'BSC-SE', 'slug' => 'bsc-software-engineering', 'degree_type' => 'Bachelor', 'duration_years' => 4],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Faculty of Business & Economics',
                'code' => 'FBE',
                'slug' => 'business-economics',
                'description' => 'Management, finance, analytics and entrepreneurship.',
                'departments' => [
                    [
                        'name' => 'Department of Business Administration',
                        'code' => 'BA',
                        'slug' => 'business-administration',
                        'description' => 'Leadership, operations and strategy.',
                        'programs' => [
                            ['name' => 'BBA Business Administration', 'code' => 'BBA', 'slug' => 'bba-business-administration', 'degree_type' => 'Bachelor', 'duration_years' => 4],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Faculty of Arts & Design',
                'code' => 'FAD',
                'slug' => 'arts-design',
                'description' => 'Visual communication, media and human-centred design.',
                'departments' => [
                    [
                        'name' => 'Department of Design',
                        'code' => 'DES',
                        'slug' => 'design',
                        'description' => 'Graphic, product and interaction design.',
                        'programs' => [
                            ['name' => 'BA Graphic Design', 'code' => 'BA-GD', 'slug' => 'ba-graphic-design', 'degree_type' => 'Bachelor', 'duration_years' => 4],
                        ],
                    ],
                ],
            ],
        ];

        foreach ($structure as $facultyData) {
            $faculty = Faculty::query()->firstOrCreate(
                ['institution_id' => $institution->id, 'slug' => $facultyData['slug']],
                [
                    'name' => $facultyData['name'],
                    'code' => $facultyData['code'],
                    'description' => $facultyData['description'],
                ],
            );

            foreach ($facultyData['departments'] as $departmentData) {
                $department = Department::query()->firstOrCreate(
                    ['faculty_id' => $faculty->id, 'slug' => $departmentData['slug']],
                    [
                        'name' => $departmentData['name'],
                        'code' => $departmentData['code'],
                        'description' => $departmentData['description'],
                    ],
                );

                foreach ($departmentData['programs'] as $programData) {
                    Program::query()->firstOrCreate(
                        ['department_id' => $department->id, 'slug' => $programData['slug']],
                        [
                            'name' => $programData['name'],
                            'code' => $programData['code'],
                            'degree_type' => $programData['degree_type'],
                            'duration_years' => $programData['duration_years'],
                        ],
                    );
                }
            }
        }

        $session = AcademicSession::query()->firstOrCreate(
            ['institution_id' => $institution->id, 'name' => '2026/2027'],
            [
                'starts_on' => '2026-09-01',
                'ends_on' => '2027-06-30',
                'status' => 'active',
                'is_current' => true,
            ],
        );

        $semesters = [
            ['name' => 'First Semester', 'sequence' => 1, 'starts_on' => '2026-09-01', 'ends_on' => '2027-01-22', 'is_current' => true],
            ['name' => 'Second Semester', 'sequence' => 2, 'starts_on' => '2027-02-08', 'ends_on' => '2027-06-30', 'is_current' => false],
        ];

        foreach ($semesters as $semesterData) {
            Semester::query()->firstOrCreate(
                ['academic_session_id' => $session->id, 'sequence' => $semesterData['sequence']],
                [
                    'name' => $semesterData['name'],
                    'starts_on' => $semesterData['starts_on'],
                    'ends_on' => $semesterData['ends_on'],
                    'is_current' => $semesterData['is_current'],
                ],
            );
        }
    }
}
