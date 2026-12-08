<?php

return [
    'policy_version' => '2026-12-08.1',
    'default_effect' => 'DENY',
    'roles' => [
        'OWNER' => ['*'],
        'ADMIN' => ['workspace.read', 'business.read', 'records.read', 'records.create', 'records.delete'],
        'MANAGER' => ['workspace.read', 'business.read', 'records.read', 'records.create'],
        'ACCOUNTANT' => ['workspace.read', 'business.read', 'records.read', 'records.create'],
        'INVENTORY_OPERATOR' => ['workspace.read', 'records.read', 'records.create'],
        'VIEWER' => ['workspace.read', 'business.read', 'records.read'],
    ],
];
