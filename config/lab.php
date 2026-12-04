<?php

return [
    // Query logging lives in the lab/sqlsrv-connector package (config/sqlsrv-connector.php, env QUERY_LOG).

    // Seeded lab accounts (Phase 9). Values come from .env; never hard-code them.
    'superadmin_email' => env('LAB_SUPERADMIN_EMAIL'),
    'superadmin_password' => env('LAB_SUPERADMIN_PASSWORD'),
    'user_password' => env('LAB_USER_PASSWORD'),
];
