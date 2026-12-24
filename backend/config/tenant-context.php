<?php

return [
    'key_id' => env('RICEFLOW_TENANT_CONTEXT_KEY_ID', ''),
    // Dedicated HMAC material. Never fall back to APP_KEY or a source default.
    'signing_key' => env('RICEFLOW_TENANT_CONTEXT_SIGNING_KEY', ''),
    'audience' => env('RICEFLOW_TENANT_CONTEXT_AUDIENCE', ''),
];
