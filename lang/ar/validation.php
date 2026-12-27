<?php

return [
    'required' => 'حقل :attribute مطلوب.',
    'email' => 'أدخل عنوان بريد إلكتروني صالحاً في حقل :attribute.',
    'string' => 'يجب أن يكون حقل :attribute نصاً.',
    'date' => 'أدخل تاريخاً صالحاً في حقل :attribute.',
    'date_format' => 'يجب أن يطابق حقل :attribute التنسيق :format.',
    'after_or_equal' => 'يجب أن يكون تاريخ :attribute في :date أو بعده.',
    'not_regex' => 'يحتوي حقل :attribute على أحرف غير مسموح بها.',
    'min' => [
        'string' => 'يجب ألا يقل حقل :attribute عن :min أحرف.',
    ],
    'max' => [
        'string' => 'يجب ألا يزيد حقل :attribute على :max حرفاً.',
    ],
    'attributes' => [
        'email' => 'البريد الإلكتروني',
        'password' => 'كلمة المرور',
        'reason' => 'السبب',
        'from' => 'تاريخ البداية',
        'until' => 'تاريخ النهاية',
    ],
];
