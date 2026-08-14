<?php

return [
    'dbHost' => 'localhost',
    'dbName' => 'household_app',
    'dbUser' => 'root',
    'dbPassword' => '',
    'dbCharset' => 'utf8mb4',

    // Used when create.php returns the invitation URL.
    'frontendUrl' => 'http://localhost:3000',

    // Default invitation lifetime in days.
    'invitationExpiresDays' => 7,

    // CORS origins. Use your web app URL and local mobile dev URLs here.
    'allowedOrigins' => [
        'http://localhost:3000',
        'http://localhost:5173'
    ]
];
