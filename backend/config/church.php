<?php

/*
|--------------------------------------------------------------------------
| Church Management System - domain configuration
|--------------------------------------------------------------------------
|
| Hierarchy levels, roles/abilities, and the registry of syncable entities.
| Every entity listed in `entities` is exposed through:
|   - the generic REST API  (/api/entities/{entity})
|   - the offline sync API  (/api/sync/pull, /api/sync/push)
|
*/

return [

    // Default hierarchy. Labels are editable at runtime (unit_levels table)
    // so a deployment can call level 3 "Parish" or "Mission", etc.
    'levels' => [
        1 => ['key' => 'diocese', 'label' => 'Diocese'],
        2 => ['key' => 'deanery', 'label' => 'Deanery'],
        3 => ['key' => 'parish',  'label' => 'Parish'],
        4 => ['key' => 'church',  'label' => 'Church / Outstation'],
    ],

    'currency' => env('CHURCH_CURRENCY', 'KES'),

    /*
    | Modules group entities for permission purposes.
    | Abilities are "{module}.read" and "{module}.write".
    */
    'modules' => [
        'structure', 'members', 'groups', 'finance', 'projects',
        'contributions', 'communications', 'pastoral', 'bookings',
    ],

    /*
    | Roles are assigned to a user ON an org unit, and apply to that unit and
    | every unit beneath it (a parish admin manages all churches in the parish).
    */
    'roles' => [
        'admin' => [
            'label' => 'Administrator',
            'abilities' => ['*'],
        ],
        'priest' => [
            'label' => 'Priest',
            'abilities' => [
                'structure.read', 'members.*', 'groups.*', 'finance.read', 'projects.*',
                'contributions.read', 'communications.*', 'pastoral.*', 'bookings.*',
            ],
        ],
        'secretary' => [
            'label' => 'Secretary / Parish Office',
            'abilities' => [
                'structure.read', 'members.*', 'groups.*', 'projects.read',
                'contributions.read', 'communications.*', 'pastoral.read', 'bookings.*',
            ],
        ],
        'treasurer' => [
            'label' => 'Treasurer / Finance',
            'abilities' => [
                'structure.read', 'members.read', 'groups.read', 'finance.*', 'projects.*',
                'contributions.*', 'communications.read', 'pastoral.read', 'bookings.read',
            ],
        ],
        'auditor' => [
            'label' => 'Auditor / Viewer',
            'abilities' => ['*.read'],
        ],
        'member' => [
            'label' => 'Faithful (self-service)',
            'abilities' => [
                'structure.read', 'communications.read', 'pastoral.read', 'bookings.request',
            ],
        ],
    ],

    /*
    | Group / SCC officials (leadership_positions) get rights over records
    | owned by their group or SCC, even without a unit-level role.
    */
    'official_abilities' => [
        'moderator' => ['groups.*', 'finance.read', 'projects.*', 'contributions.read', 'communications.*'],
        'chairperson' => ['groups.*', 'finance.read', 'projects.*', 'contributions.read', 'communications.*'],
        'secretary' => ['groups.*', 'finance.read', 'projects.read', 'contributions.read', 'communications.*'],
        'treasurer' => ['groups.read', 'finance.*', 'projects.*', 'contributions.*'],
        'vice_moderator' => ['groups.*', 'finance.read', 'projects.read', 'communications.*'],
        'member' => ['groups.read'],
    ],

    'official_roles' => [
        'moderator' => 'Moderator',
        'vice_moderator' => 'Vice Moderator',
        'secretary' => 'Secretary',
        'treasurer' => 'Treasurer',
        'chairperson' => 'Chairperson',
    ],

    /*
    | Syncable entity registry: sync name => [model, module, flags]
    |  - broadcast: visible to units BELOW the owning unit as well (e.g. a
    |    diocesan announcement is seen by every church).
    |  - strict:    financial records; concurrent offline edits are rejected
    |    instead of merged, so money is never silently overwritten.
    |  - order:     push application order (parents before children).
    */
    'entities' => [
        'org_units' => ['model' => App\Models\OrgUnit::class, 'module' => 'structure', 'broadcast' => true],
        'sccs' => ['model' => App\Models\Scc::class, 'module' => 'members', 'public' => true],
        'families' => ['model' => App\Models\Family::class, 'module' => 'members'],
        'members' => ['model' => App\Models\Member::class, 'module' => 'members'],
        'groups' => ['model' => App\Models\Group::class, 'module' => 'groups', 'public' => true],
        'group_members' => ['model' => App\Models\GroupMember::class, 'module' => 'groups'],
        'leadership_positions' => ['model' => App\Models\LeadershipPosition::class, 'module' => 'groups', 'public' => true],
        'finance_categories' => ['model' => App\Models\FinanceCategory::class, 'module' => 'finance', 'broadcast' => true],
        'accounts' => ['model' => App\Models\Account::class, 'module' => 'finance'],
        'transactions' => ['model' => App\Models\Transaction::class, 'module' => 'finance', 'strict' => true],
        'projects' => ['model' => App\Models\Project::class, 'module' => 'projects', 'public' => true],
        'project_budget_items' => ['model' => App\Models\ProjectBudgetItem::class, 'module' => 'projects'],
        'project_milestones' => ['model' => App\Models\ProjectMilestone::class, 'module' => 'projects'],
        'project_funding_sources' => ['model' => App\Models\ProjectFundingSource::class, 'module' => 'projects'],
        'campaigns' => ['model' => App\Models\Campaign::class, 'module' => 'contributions', 'public' => true],
        'donors' => ['model' => App\Models\Donor::class, 'module' => 'contributions'],
        'pledges' => ['model' => App\Models\Pledge::class, 'module' => 'contributions', 'strict' => true],
        'contributions' => ['model' => App\Models\Contribution::class, 'module' => 'contributions', 'strict' => true],
        'announcements' => ['model' => App\Models\Announcement::class, 'module' => 'communications', 'broadcast' => true],
        'events' => ['model' => App\Models\Event::class, 'module' => 'communications', 'broadcast' => true],
        'liturgical_days' => ['model' => App\Models\LiturgicalDay::class, 'module' => 'pastoral', 'broadcast' => true],
        'service_types' => ['model' => App\Models\ServiceType::class, 'module' => 'bookings', 'broadcast' => true],
        'service_slots' => ['model' => App\Models\ServiceSlot::class, 'module' => 'bookings', 'broadcast' => true],
        'bookings' => ['model' => App\Models\Booking::class, 'module' => 'bookings'],
    ],
];
