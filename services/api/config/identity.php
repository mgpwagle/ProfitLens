<?php

return [
    // Generate and manage separately from APP_KEY; rotate with a versioned migration plan.
    'email_lookup_key' => env('EMAIL_LOOKUP_KEY'),
    'email_verification_ttl_minutes' => 60,
    'password_reset_ttl_minutes' => 30,
    'challenge_max_attempts' => 5,
];
