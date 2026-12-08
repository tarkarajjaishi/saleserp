<?php

return [
    // Layout selection is contextual and starts in Classic. Installations that
    // previously added pos_setting.default_experience may retain that legacy
    // column, but it no longer controls POS entry.
    'fast_retail' => [
        'default_presentation' => env('POS_NEXTGEN_RETAIL_PRESENTATION', 'barcode'),
    ],
];
