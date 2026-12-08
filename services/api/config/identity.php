<?php

return [
    // Generate and manage separately from APP_KEY; rotate with a versioned migration plan.
    'email_lookup_key' => env('EMAIL_LOOKUP_KEY'),
    'email_verification_ttl_minutes' => 60,
    'password_reset_ttl_minutes' => 30,
    'challenge_max_attempts' => 5,
    // Sessions have a 30-day absolute expiry and a 7-day idle timeout.
    'session_idle_timeout_days' => 7,
    'session_last_used_write_interval_minutes' => 5,
];
