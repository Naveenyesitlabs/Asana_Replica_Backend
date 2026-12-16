<?php

return [
    'action_token_ttl_minutes' => (int) env('ACCOUNT_ACTION_TOKEN_TTL', 60),
    'session_ttl_minutes' => (int) env('ACCOUNT_SESSION_TTL', 1440),
];
