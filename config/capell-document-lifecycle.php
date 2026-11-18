<?php

declare(strict_types=1);

return [
    'reacceptance' => [
        'enabled' => false,
        // Null uses the host application's default authentication guard. Guests pass through.
        'guard' => null,
        'documents' => [],
        // Laravel route-name and request-path patterns, e.g. 'account.*' or 'members/*'.
        'routes' => [],
        'paths' => [],
    ],
];
