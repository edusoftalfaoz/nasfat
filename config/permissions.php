<?php

/*
|--------------------------------------------------------------------------
| Permission catalogue
|--------------------------------------------------------------------------
| Every feature a staff member can be granted. Permission names are
| "<group>.<ability>" (e.g. fee_payments.record). After editing this file run:
|
|     php artisan permissions:sync
|
| to push new permissions into the database. Existing role/user grants are
| never removed by a sync (use --prune to delete permissions that no longer
| exist in this file).
*/

return [
    'groups' => [
        'students' => [
            'label' => 'Students',
            'section' => 'People',
            'abilities' => [
                'view' => 'View students',
                'create' => 'Create students',
                'edit' => 'Edit students',
                'delete' => 'Delete students',
            ],
        ],
        'teachers' => [
            'label' => 'Teachers & Staff',
            'section' => 'People',
            'abilities' => [
                'view' => 'View staff accounts',
                'create' => 'Create staff accounts',
                'edit' => 'Edit staff accounts',
                'delete' => 'Delete staff accounts',
            ],
        ],
        'roles' => [
            'label' => 'Roles & Access Control',
            'section' => 'People',
            'abilities' => [
                'view' => 'View roles',
                'create' => 'Create roles',
                'edit' => 'Edit roles',
                'delete' => 'Delete roles',
                'assign' => 'Assign roles & permissions to staff',
            ],
        ],
        'classes' => [
            'label' => 'Classes',
            'section' => 'Academics',
            'abilities' => [
                'view' => 'View classes',
                'create' => 'Create classes',
                'edit' => 'Edit classes',
                'delete' => 'Delete classes',
            ],
        ],
        'sections' => [
            'label' => 'Sections',
            'section' => 'Academics',
            'abilities' => [
                'view' => 'View sections',
                'create' => 'Create sections',
                'edit' => 'Edit sections',
                'delete' => 'Delete sections',
            ],
        ],
        'subjects' => [
            'label' => 'Subjects',
            'section' => 'Academics',
            'abilities' => [
                'view' => 'View subjects',
                'create' => 'Create subjects',
                'edit' => 'Edit subjects',
                'delete' => 'Delete subjects',
            ],
        ],
        'timetables' => [
            'label' => 'Timetables',
            'section' => 'Academics',
            'abilities' => [
                'view' => 'View timetables',
                'create' => 'Create timetables',
                'edit' => 'Edit timetables',
                'delete' => 'Delete timetables',
            ],
        ],
        'homework' => [
            'label' => 'Homework',
            'section' => 'Academics',
            'abilities' => [
                'view' => 'View homework',
                'create' => 'Create homework',
                'edit' => 'Edit homework',
                'delete' => 'Delete homework',
            ],
        ],
        'exams' => [
            'label' => 'Exams',
            'section' => 'Examinations',
            'abilities' => [
                'view' => 'View exams',
                'create' => 'Create exams',
                'edit' => 'Edit exams',
                'delete' => 'Delete exams',
            ],
        ],
        'grading_systems' => [
            'label' => 'Grading Systems',
            'section' => 'Examinations',
            'abilities' => [
                'view' => 'View grading systems',
                'create' => 'Create grading systems',
                'edit' => 'Edit grading systems',
                'delete' => 'Delete grading systems',
            ],
        ],
        'skill_behaviours' => [
            'label' => 'Skills & Behaviours',
            'section' => 'Examinations',
            'abilities' => [
                'view' => 'View skills & behaviours',
                'create' => 'Create skills & behaviours',
                'edit' => 'Edit skills & behaviours',
                'delete' => 'Delete skills & behaviours',
            ],
        ],
        'result_roots' => [
            'label' => 'Result Roots',
            'section' => 'Examinations',
            'abilities' => [
                'view' => 'View result roots',
                'create' => 'Create result roots',
                'edit' => 'Edit result roots',
                'delete' => 'Delete result roots',
            ],
        ],
        'result_uploads' => [
            'label' => 'Result Uploads',
            'section' => 'Examinations',
            'abilities' => [
                'view' => 'View result uploads',
                'create' => 'Create result uploads',
                'edit' => 'Edit result uploads',
                'delete' => 'Delete result uploads',
                'manual_entry' => 'Enter results manually',
                'download_template' => 'Download result templates',
            ],
        ],
        'report_cards' => [
            'label' => 'Report Cards & Remarks',
            'section' => 'Examinations',
            'abilities' => [
                'view' => 'View report cards & broadsheets',
                'download' => 'Download report card PDFs',
                'manage_remarks' => 'Write teacher / head-of-school remarks',
            ],
        ],
        'attendance' => [
            'label' => 'Attendance',
            'section' => 'Records',
            'abilities' => [
                'view' => 'View attendance',
                'create' => 'Create attendance',
                'edit' => 'Edit attendance',
                'delete' => 'Delete attendance',
            ],
        ],
        'fee_structures' => [
            'label' => 'Fee Structures',
            'section' => 'Fees',
            'abilities' => [
                'view' => 'View fee structures',
                'create' => 'Create fee structures',
                'edit' => 'Edit fee structures',
                'delete' => 'Delete fee structures',
                'generate_invoices' => 'Generate invoices from a fee structure',
            ],
        ],
        'fee_invoices' => [
            'label' => 'Student Fee Invoices',
            'section' => 'Fees',
            'abilities' => [
                'view' => 'View student fee invoices',
                'create' => 'Create invoices',
                'edit' => 'Edit invoices',
                'discount' => 'Apply discounts / waivers',
                'cancel' => 'Cancel invoices',
            ],
        ],
        'fee_payments' => [
            'label' => 'Fee Payments',
            'section' => 'Fees',
            'abilities' => [
                'view' => 'View payment ledger',
                'record' => 'Record offline payments (cash / transfer / POS)',
                'reverse' => 'Reverse payments',
                'export' => 'Export payments & debtors',
            ],
        ],
        'notices' => [
            'label' => 'Notices',
            'section' => 'Communication',
            'abilities' => [
                'view' => 'View notices',
                'create' => 'Create notices',
                'edit' => 'Edit notices',
                'delete' => 'Delete notices',
            ],
        ],
        'noticeboards' => [
            'label' => 'Noticeboards',
            'section' => 'Communication',
            'abilities' => [
                'view' => 'View noticeboards',
                'create' => 'Create noticeboards',
                'edit' => 'Edit noticeboards',
                'delete' => 'Delete noticeboards',
            ],
        ],
        'communications' => [
            'label' => 'Communications',
            'section' => 'Communication',
            'abilities' => [
                'view' => 'View communications',
                'create' => 'Create communications',
                'edit' => 'Edit communications',
                'delete' => 'Delete communications',
            ],
        ],
        'books' => [
            'label' => 'Library Books',
            'section' => 'Facilities',
            'abilities' => [
                'view' => 'View books',
                'create' => 'Create books',
                'edit' => 'Edit books',
                'delete' => 'Delete books',
            ],
        ],
        'buses' => [
            'label' => 'Transport',
            'section' => 'Facilities',
            'abilities' => [
                'view' => 'View buses',
                'create' => 'Create buses',
                'edit' => 'Edit buses',
                'delete' => 'Delete buses',
            ],
        ],
        'hostels' => [
            'label' => 'Hostels',
            'section' => 'Facilities',
            'abilities' => [
                'view' => 'View hostels',
                'create' => 'Create hostels',
                'edit' => 'Edit hostels',
                'delete' => 'Delete hostels',
            ],
        ],
        'inventory' => [
            'label' => 'Inventory',
            'section' => 'Facilities',
            'abilities' => [
                'view' => 'View inventory',
                'create' => 'Create inventory',
                'edit' => 'Edit inventory',
                'delete' => 'Delete inventory',
            ],
        ],
        'branches' => [
            'label' => 'Branches',
            'section' => 'Administration',
            'abilities' => [
                'view' => 'View branches',
                'create' => 'Create branches',
                'edit' => 'Edit branches',
                'delete' => 'Delete branches',
            ],
        ],
        'settings' => [
            'label' => 'School Settings',
            'section' => 'Administration',
            'abilities' => [
                'view' => 'View settings',
                'edit' => 'Change settings',
            ],
        ],
        'audit_logs' => [
            'label' => 'Audit Logs',
            'section' => 'Administration',
            'abilities' => [
                'view' => 'View audit logs',
            ],
        ],
        'board_members' => [
            'label' => 'Board & Membership',
            'section' => 'Website',
            'abilities' => [
                'view' => 'View board/membership records',
                'create' => 'Create board/membership records',
                'edit' => 'Edit board/membership records',
                'delete' => 'Delete board/membership records',
            ],
        ],
    ],

    // Starter roles created once (only if a role with that name does not exist yet).
    // Patterns: 'group.*' grants every ability in the group.
    'default_roles' => [
        'Bursar' => [
            'description' => 'Full control of school fees: structures, invoices, payments and reports.',
            'permissions' => ['students.view', 'fee_structures.*', 'fee_invoices.*', 'fee_payments.*', 'classes.view'],
        ],
        'Accounts Clerk' => [
            'description' => 'Can view invoices and record offline payments, but cannot reverse payments or change fee structures.',
            'permissions' => ['students.view', 'fee_invoices.view', 'fee_payments.view', 'fee_payments.record'],
        ],
        'Class Teacher' => [
            'description' => 'Uploads results, writes remarks and takes attendance.',
            'permissions' => ['students.view', 'classes.view', 'subjects.view', 'result_roots.view', 'result_uploads.view', 'result_uploads.create', 'result_uploads.edit', 'result_uploads.manual_entry', 'result_uploads.download_template', 'report_cards.view', 'report_cards.manage_remarks', 'attendance.view', 'attendance.create', 'homework.*'],
        ],
        'Exam Officer' => [
            'description' => 'Manages result roots, uploads and report cards for the whole school.',
            'permissions' => ['students.view', 'classes.view', 'subjects.view', 'grading_systems.*', 'skill_behaviours.*', 'result_roots.*', 'result_uploads.*', 'report_cards.*', 'exams.*'],
        ],
        'Registrar' => [
            'description' => 'Manages student and staff records, classes and sections.',
            'permissions' => ['students.*', 'teachers.view', 'classes.*', 'sections.*', 'subjects.*', 'branches.view'],
        ],
    ],
];
