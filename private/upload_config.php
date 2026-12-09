<?php

// All upload rules live here. Change a limit once and every module follows it.
// "mimes" maps the REAL file type (detected from the file's contents) to the
// extension we store it with. Nothing the browser sends is trusted.

return [
    'base_dir' => __DIR__ . '/uploads',
    'max_certificates' => 10,

    'types' => [

        'profile_picture' => [
            'label' => 'Profile picture',
            'folder' => 'profile_pictures',
            'max_size' => 2 * 1024 * 1024,
            'mimes' => [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ],
        ],

        'resume' => [
            'label' => 'Resume',
            'folder' => 'resumes',
            'max_size' => 5 * 1024 * 1024,
            'mimes' => [
                'application/pdf' => 'pdf',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            ],
        ],

        'certificate' => [
            'label' => 'Certificate',
            'folder' => 'certificates',
            'max_size' => 5 * 1024 * 1024,
            'mimes' => [
                'application/pdf' => 'pdf',
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
            ],
        ],
    ],
];
