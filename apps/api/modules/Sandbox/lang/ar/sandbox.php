<?php

// The public sandbox's door (POST /api/v1/public/sandbox).
return [
    'refused' => 'تعذّر إنشاء الحساب التجريبي.',
    // The roles of a sandbox (its band's switcher, the "wrong account" page).
    'roles' => [
        'owner' => 'إدارة الأكاديمية (المالك)',
        'scheduler' => 'منسّق الجدول',
        'accountant' => 'المحاسب',
        'sales' => 'المبيعات',
        'teacher' => 'معلّم',
        'guardian' => 'ولي أمر',
        'student_kids' => 'طالب (أطفال)',
        'student_middle' => 'طالب (متوسط)',
        'student_teen' => 'طالب (ثانوي)',
        'student_adult' => 'طالب (بالغ)',
    ],
    // Why the form was refused (POST public/sandbox).
    'errors' => [
        'name' => 'اكتب اسمك (حرفان على الأقل).',
        'email_required' => 'اكتب بريدك الإلكتروني: نرسل إليه بيانات الدخول.',
        'email' => 'تحقق من البريد الإلكتروني: يجب أن يكون عنوانًا صحيحًا له نطاق يستقبل البريد.',
    ],
    'switch' => 'ادخل بدور آخر:',
    'enter_as' => 'ادخل بدور :role',
];
