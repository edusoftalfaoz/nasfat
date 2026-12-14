<?php

namespace App\Http\Controllers;

use App\Models\Homework;

class HomeworkController extends Controller
{
    public function download(Homework $homework)
    {
        $user = auth()->user();

        $allowed = $user->hasPermission('homework.view')
            || ($user->student()->exists() && in_array((string) $user->student_class, array_map('strval', $homework->class_ids ?? []), true));

        abort_unless($allowed, 403);

        return $homework->download();
    }
}
