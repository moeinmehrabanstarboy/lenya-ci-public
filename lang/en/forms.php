<?php

return [
    'projects' => [
        'project' => [
            'create' => [
                'title' => 'Create project',
                'description' => 'Enter the project basics. The project identifier is generated automatically, and the final record is created only after preview and approval.',
                'fields' => [
                    'title' => ['label' => 'Project title'],
                    'branch_id' => ['label' => 'Branch ID (optional)'],
                    'client_party_id' => ['label' => 'Client ID (optional)'],
                    'contractor_party_id' => ['label' => 'Contractor ID (optional)'],
                    'location' => ['label' => 'Project location'],
                    'starts_on' => ['label' => 'Start date'],
                    'ends_on' => ['label' => 'End date'],
                ],
            ],
        ],
    ],
    'workspace' => [
        'branch' => [
            'create' => [
                'title' => 'Create branch',
                'description' => 'Enter the branch name and details. The branch identifier is generated automatically, and the final record is created only after preview and approval.',
                'fields' => [
                    'name' => ['label' => 'Branch name', 'placeholder' => 'For example: Central branch'],
                    'phone' => ['label' => 'Phone'],
                    'email' => ['label' => 'Email'],
                    'country_code' => ['label' => 'Country code'],
                    'province' => ['label' => 'Province or state'],
                    'city' => ['label' => 'City'],
                    'address' => ['label' => 'Address'],
                    'postal_code' => ['label' => 'Postal code'],
                    'is_main' => ['label' => 'Main branch'],
                    'status' => [
                        'label' => 'Status',
                        'options' => ['active' => 'Active', 'inactive' => 'Inactive'],
                    ],
                ],
            ],
            'update' => [
                'title' => 'Update branch details',
                'description' => 'Select a branch by name from the authorized workspace list. If names are duplicated, specify the branch’s current city or province to identify it; no code or ID is required. Then update its name, province, or city. Changes are applied only after preview and approval.',
                'fields' => [
                    'branch_name' => ['label' => 'Branch name from the authorized list', 'placeholder' => 'Use the exact branch name from the branch list'],
                    'branch_city' => ['label' => 'Current branch city (only if names are duplicated)'],
                    'branch_province' => ['label' => 'Current branch province (if needed)'],
                    'name' => ['label' => 'New branch name'],
                    'province' => ['label' => 'New province or state'],
                    'city' => ['label' => 'New city'],
                ],
            ],
        ],
    ],
];
