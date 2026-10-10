<?php

return [
    // Hostinger keeps Laravel's public files in public_html, outside the app root.
    'public_path' => env('PUBLIC_PATH', public_path()),
];
