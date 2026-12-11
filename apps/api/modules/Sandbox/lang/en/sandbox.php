<?php

// The public sandbox's door (POST /api/v1/public/sandbox).
return [
    'refused' => 'The demo account could not be made.',
    // The roles of a sandbox (its band's switcher, the "wrong account" page).
    'roles' => [
        'owner' => 'Academy management (owner)',
        'scheduler' => 'Scheduler',
        'accountant' => 'Accountant',
        'sales' => 'Sales',
        'teacher' => 'Teacher',
        'guardian' => 'Guardian',
        'student_kids' => 'Student (kids)',
        'student_middle' => 'Student (middle school)',
        'student_teen' => 'Student (teen)',
        'student_adult' => 'Student (adult)',
    ],
    // Why the form was refused (POST public/sandbox).
    'errors' => [
        'name' => 'Please enter your name (at least two letters).',
        'email_required' => 'Please enter your email address: the sign-in details are sent there.',
        'email' => 'Please check the email address: it must be a valid address on a domain that receives mail.',
    ],
    'switch' => 'Sign in as another role:',
    'enter_as' => 'Enter as :role',
];
