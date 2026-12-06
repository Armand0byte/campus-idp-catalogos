<?php

return [
    'llaves_sha256' => array_filter(array_map('trim', explode(',', (string) env('CATALOGOS_LLAVES_SHA256', '')))),
    'demo' => (bool) env('CATALOGOS_DEMO', false),
];
