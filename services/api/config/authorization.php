<?php

return [
    'policy_version' => '2026-12-08.1',
    'default_effect' => 'DENY',
    'roles' => [
        'OWNER' => ['*'],
        'ADMIN' => ['business.read', 'records.read', 'records.create', 'records.delete'],
        'MANAGER' => ['business.read', 'records.read', 'records.create'],
        'ACCOUNTANT' => ['business.read', 'records.read', 'records.create'],
        'INVENTORY_OPERATOR' => ['records.read', 'records.create'],
        'VIEWER' => ['business.read', 'records.read'],
    ],
];
