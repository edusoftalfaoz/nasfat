<?php

namespace App\Support\Results;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * "Student_ID" throughout the results system is users.id, and a student's class is users.student_class.
 * Everything that needs "the students of class X" (template, import, manual entry) goes through here.
 */
class ClassRoster
{
    /** @return Collection<int, User> students of the class, A–Z, with the `student` relation loaded */
    public static function forClass(int $classId): Collection
    {
        return User::query()
            ->whereHas('student')
            ->where('student_class', $classId)
            ->with('student')
            ->orderBy('name')
            ->get();
    }
}
