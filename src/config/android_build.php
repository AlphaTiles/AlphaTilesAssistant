<?php

return [
    'source' => env('ANDROID_BUILD_SOURCE', base_path('../AndroidBuild')),
    'timeout' => (int) env('ANDROID_BUILD_TIMEOUT', 1800),
];
