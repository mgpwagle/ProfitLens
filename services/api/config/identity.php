<?php

return [
    // Generate and manage separately from APP_KEY; rotate with a versioned migration plan.
    'email_lookup_key' => env('EMAIL_LOOKUP_KEY'),
];
