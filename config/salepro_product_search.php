<?php

return [
    // Universal is safe on restricted hosting. Opt in to ready-index discovery with auto.
    'backend' => env('SALEPRO_PRODUCT_SEARCH_BACKEND', 'universal'),

    // Internal maintenance guard, enabled temporarily by the explicit CLI command.
    // This setting alone never installs the optional index during normal migrations.
    'allow_supervised_backfill' => env('SALEPRO_PRODUCT_SEARCH_SUPERVISED_BACKFILL', false),
];
