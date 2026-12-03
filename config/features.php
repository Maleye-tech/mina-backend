<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Drapeaux de fonctionnalités
    |--------------------------------------------------------------------------
    |
    | Exposés publiquement via GET /api/config/features afin que les clients
    | puissent masquer les fonctionnalités désactivées.
    |
    */

    'anatomy_3d' => (bool) env('ANATOMY_3D_ENABLED', true),

    'mental_tests' => (bool) env('MENTAL_TESTS_ENABLED', true),

];
