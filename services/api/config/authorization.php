<?php

return [
    'policy_version' => '2026-12-08.1',
    'default_effect' => 'DENY',
    'roles' => [
        'OWNER' => ['*'],
        'ADMIN' => ['workspace.read', 'business.read', 'business.manage', 'branch.manage', 'records.read', 'records.create'],
        'MANAGER' => ['workspace.read', 'business.read', 'records.read', 'records.create'],
        'ACCOUNTANT' => ['workspace.read', 'business.read', 'records.read', 'records.create'],
        'INVENTORY_OPERATOR' => ['workspace.read', 'records.read', 'records.create'],
        'VIEWER' => ['workspace.read', 'business.read', 'records.read'],
        // Generic staff accounts are read-only until assigned a narrower operational role.
        'STAFF' => ['workspace.read', 'business.read', 'records.read'],
        // Support has no standing business-data access. Any future break-glass flow must be separately approved, time-bound and audited.
        'SUPPORT' => [],
    ],
];
