<?php
// Copy this file to config.php (same folder) and edit it. config.php is never committed.
return [
    // Where the database and uploaded files live. Keep it OUTSIDE the web root.
    'data_dir' => __DIR__ . '/data',

    // Largest upload accepted, in megabytes. Your host's PHP upload_max_filesize
    // and post_max_size must be at least this big (see docs/DEPLOY.md).
    'max_upload_mb' => 50,

    // Sessions: how long a login lasts, in days.
    'session_days' => 30,

    // Set to true only while you are debugging; it shows PHP errors in API replies.
    'debug' => false,
];
