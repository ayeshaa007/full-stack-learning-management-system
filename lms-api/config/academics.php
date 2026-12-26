<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Institutional grading and GPA rules
    |--------------------------------------------------------------------------
    |
    | Percentages are mapped to letter grades and 4.0-scale grade points with
    | grade_scale_entries (seeded by migration, optionally institution-specific).
    | Cumulative GPA = sum(grade_points * credit_units) / sum(credit_units)
    | over finalized course grades only. Courses without credit_units use the
    | default_credit_units value below.
    |
    */
    'default_credit_units' => 3,

    'grade_boundaries' => [
        ['letter' => 'A', 'min' => 90, 'max' => 100, 'points' => 4.0, 'passing' => true],
        ['letter' => 'B', 'min' => 80, 'max' => 89.99, 'points' => 3.0, 'passing' => true],
        ['letter' => 'C', 'min' => 70, 'max' => 79.99, 'points' => 2.0, 'passing' => true],
        ['letter' => 'D', 'min' => 60, 'max' => 69.99, 'points' => 1.0, 'passing' => true],
        ['letter' => 'F', 'min' => 0, 'max' => 59.99, 'points' => 0.0, 'passing' => false],
    ],

    /*
    |--------------------------------------------------------------------------
    | Attendance rules
    |--------------------------------------------------------------------------
    |
    | Attendance percentage counts present as 1.0, late as 0.5, absent as 0.0
    | and excludes excused sessions from the denominator. A warning is raised
    | when percentage falls below warning_threshold (default 75%).
    |
    */
    'attendance' => [
        'present_weight' => 1.0,
        'late_weight' => 0.5,
        'absent_weight' => 0.0,
        'warning_threshold' => 75.0,
    ],

    /*
    | Gradebook component weights used only to suggest a score for instructors.
    | The finalized course grade remains an explicit instructor decision.
    */
    'gradebook_weights' => [
        'assignments' => 40,
        'assessments' => 40,
        'attendance' => 20,
    ],

    'uploads' => [
        'max_kb' => 10240,
        'mimes' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt', 'csv', 'zip', 'png', 'jpg', 'jpeg', 'webp'],
    ],
];
