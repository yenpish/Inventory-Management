<?php

return [
    'proxies' => env('RAILWAY_ENVIRONMENT_ID') ? '*' : [],
];
