<?php

return [
    'action_token_ttl_minutes' => (int) env('ACCOUNT_ACTION_TOKEN_TTL', 60),
    'session_ttl_minutes' => (int) env('ACCOUNT_SESSION_TTL', 1440),
    'frontend_local_url' => env('FRONTEND_LOCAL_URL', 'http://localhost:5173'),
    'frontend_deployed_url' => env('FRONTEND_DEPLOYED_URL', 'https://asana-replica-omega.vercel.app'),
];
