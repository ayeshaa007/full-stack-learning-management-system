<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoAccountSeeder extends Seeder
{
    /**
     * Shared portfolio demonstration accounts. These credentials are public
     * and intentionally documented in the repository README.
     *
     * Existing accounts are never modified. If an address is already present,
     * the seeder leaves that record exactly as it is.
     */
    public function run(): void
    {
        $faculty = Faculty::query()->where('slug', 'computing-engineering')->first();
        $softwareDepartment = Department::query()->where('slug', 'software-engineering')->first();
        $computerScienceDepartment = Department::query()->where('slug', 'computer-science')->first();
        $computerScienceProgram = Program::query()->where('slug', 'bsc-computer-science')->first();

        $accounts = [
            [
                'email' => User::DEMO_STUDENT_EMAIL,
                'name' => 'Demo Student',
                'password' => 'demostu1234',
                'role' => UserRole::Student,
                'faculty_id' => $faculty?->id,
                'department_id' => $computerScienceDepartment?->id,
                'program_id' => $computerScienceProgram?->id,
                'academic_identifier' => 'DEMO-STU-2026-001',
            ],
            [
                'email' => User::DEMO_TEACHER_EMAIL,
                'name' => 'Demo Instructor',
                'password' => 'demotea1234',
                'role' => UserRole::Instructor,
                'faculty_id' => $faculty?->id,
                'department_id' => $softwareDepartment?->id,
                'program_id' => null,
                'academic_identifier' => 'DEMO-INS-2026-001',
            ],
            [
                'email' => User::DEMO_ADMIN_EMAIL,
                'name' => 'Demo Administrator',
                'password' => 'demoadm1234',
                'role' => UserRole::Admin,
                'faculty_id' => null,
                'department_id' => null,
                'program_id' => null,
                'academic_identifier' => null,
            ],
        ];

        foreach ($accounts as $account) {
            if (User::query()->where('email', $account['email'])->exists()) {
                continue;
            }

            $user = new User();
            $user->name = $account['name'];
            $user->email = $account['email'];
            $user->password = $account['password'];
            $user->role = $account['role'];
            $user->is_active = true;
            $user->deactivated_at = null;
            $user->email_verified_at = now();
            $user->faculty_id = $account['faculty_id'];
            $user->department_id = $account['department_id'];
            $user->program_id = $account['program_id'];
            $user->academic_identifier = $account['academic_identifier'];
            $user->save();
        }
    }
}
