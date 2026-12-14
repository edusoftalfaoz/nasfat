<?php

namespace Tests\Support;

use App\Models\Branch;
use App\Models\GradingSystem;
use App\Models\Permission;
use App\Models\ResultRoot;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\DB;

trait SchoolFixtures
{
    protected function branch(): Branch
    {
        return Branch::firstOrCreate(['slug' => 'main'], ['name' => 'Main Campus', 'address' => '1 School Road']);
    }

    protected function staff(array $permissions = [], bool $admin = false, array $roles = []): User
    {
        $user = User::create([
            'name' => 'Staff ' . uniqid(),
            'email' => uniqid('staff') . '@school.test',
            'password' => 'password',
            'branch_id' => $this->branch()->id,
            'is_admin' => $admin,
        ]);

        if ($permissions) {
            $user->directPermissions()->sync(Permission::whereIn('name', $permissions)->pluck('id'));
        }
        if ($roles) {
            $user->roles()->sync(Role::whereIn('name', $roles)->pluck('id'));
        }

        return $user->fresh();
    }

    /** @return array{0: SchoolClass, 1: \Illuminate\Support\Collection<int, User>} */
    protected function classWithStudents(array $names = ['Ada Obi', 'Bola Ade', 'Chidi Eze'], string $className = 'JSS 1A'): array
    {
        $teacher = $this->staff();
        $class = new SchoolClass();
        $class->forceFill(['name' => $className, 'class_teacher_id' => $teacher->id, 'branch_ids' => [(string) $this->branch()->id], 'capacity' => 40])->save();

        $students = collect($names)->map(function ($name, $i) use ($class) {
            $user = User::create([
                'name' => $name,
                'email' => 'stu' . uniqid() . '@school.test',
                'password' => 'password',
                'branch_id' => $this->branch()->id,
                'student_class' => $class->id,
            ]);
            Student::create([
                'user_id' => $user->id,
                'parent_contact' => '0800000000',
                'roll_number' => 'REG/' . str_pad($i + 1, 3, '0', STR_PAD_LEFT),
                'guardian_name' => 'Guardian',
                'guardian_phone' => '0800000000',
                'admission_date' => '2024-09-01',
            ]);

            return $user;
        });

        return [$class, $students];
    }

    protected function subject(string $name = 'Mathematics'): Subject
    {
        return Subject::create(['name' => $name, 'branch_ids' => [(string) $this->branch()->id], 'credits' => 1, 'is_active' => true]);
    }

    protected function resultRoot(array $columns = null): ResultRoot
    {
        $grading = GradingSystem::create([
            'name' => 'Standard',
            'branch_ids' => [(string) $this->branch()->id],
            'grading_system' => [
                ['min_score' => 70, 'max_score' => 100, 'grade' => 'A', 'remark' => 'Excellent'],
                ['min_score' => 60, 'max_score' => 69, 'grade' => 'B', 'remark' => 'Very Good'],
                ['min_score' => 50, 'max_score' => 59, 'grade' => 'C', 'remark' => 'Credit'],
                ['min_score' => 40, 'max_score' => 49, 'grade' => 'D', 'remark' => 'Pass'],
                ['min_score' => 0, 'max_score' => 39, 'grade' => 'F', 'remark' => 'Fail'],
            ],
        ]);

        $root = new ResultRoot();
        $root->forceFill([
            'name' => 'First Term 2026',
            'description' => 'Test term',
            'branch_ids' => [(string) $this->branch()->id],
            'exam_score_columns' => $columns ?? [
                ['label' => '1st CA', 'overall_score' => 20],
                ['label' => '2nd CA', 'overall_score' => 20],
                ['label' => 'Exam', 'overall_score' => 60],
            ],
            'grading_system_id' => $grading->id,
            'next_term' => '2027-01-10',
        ])->save();

        return $root->fresh();
    }

    protected function seedPermissions(): void
    {
        \App\Support\PermissionRegistry::sync();
        \App\Support\PermissionRegistry::seedDefaultRoles();
    }
}
