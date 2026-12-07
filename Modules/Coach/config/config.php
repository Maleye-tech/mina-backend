<?php

return [
    'name' => 'Coach',

    'bakeli' => [
        'url' => rtrim((string) env('BAKELI_AI_URL', 'https://ai.bakeli.tech'), '/'),
        'api_key' => env('BAKELI_AI_API_KEY'),
        'model' => env('BAKELI_AI_MODEL', 'openai/gpt-oss-20b'),
        'file_model' => env('BAKELI_AI_FILE_MODEL', 'openai/gpt-oss-20b'),
        'timeout' => (int) env('BAKELI_AI_TIMEOUT', 30),
    ],
];
