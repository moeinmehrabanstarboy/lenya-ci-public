<?php

return [
    'projects' => [
        'project' => [
            'create' => [
                'title' => 'Créer un projet',
                'description' => 'Saisissez les informations de base du projet. Son identifiant est généré automatiquement et l’enregistrement définitif n’a lieu qu’après prévisualisation et approbation.',
                'fields' => [
                    'title' => ['label' => 'Titre du projet'],
                    'branch_id' => ['label' => 'Identifiant de la succursale (facultatif)'],
                    'client_party_id' => ['label' => 'Identifiant du client (facultatif)'],
                    'contractor_party_id' => ['label' => 'Identifiant du prestataire (facultatif)'],
                    'location' => ['label' => 'Lieu du projet'],
                    'starts_on' => ['label' => 'Date de début'],
                    'ends_on' => ['label' => 'Date de fin'],
                ],
            ],
        ],
    ],
    'workspace' => [
        'branch' => [
            'create' => [
                'title' => 'Créer une succursale',
                'description' => 'Saisissez le nom et les informations de la succursale. Son identifiant est généré automatiquement et l’enregistrement définitif n’a lieu qu’après prévisualisation et approbation.',
                'fields' => [
                    'name' => ['label' => 'Nom de la succursale', 'placeholder' => 'Par exemple : succursale centrale'],
                    'phone' => ['label' => 'Téléphone'],
                    'email' => ['label' => 'E-mail'],
                    'country_code' => ['label' => 'Code pays'],
                    'province' => ['label' => 'Province ou région'],
                    'city' => ['label' => 'Ville'],
                    'address' => ['label' => 'Adresse'],
                    'postal_code' => ['label' => 'Code postal'],
                    'is_main' => ['label' => 'Succursale principale'],
                    'status' => [
                        'label' => 'Statut',
                        'options' => ['active' => 'Active', 'inactive' => 'Inactive'],
                    ],
                ],
            ],
            'update' => [
                'title' => 'Modifier les informations de la succursale',
                'description' => 'Sélectionnez une succursale par son nom dans la liste autorisée de l’espace de travail. Si plusieurs succursales portent le même nom, indiquez sa ville ou province actuelle pour l’identifier ; aucun code ni identifiant n’est nécessaire. Modifiez ensuite son nom, sa province ou sa ville. Les changements ne sont appliqués qu’après prévisualisation et approbation.',
                'fields' => [
                    'branch_name' => ['label' => 'Nom de la succursale dans la liste autorisée', 'placeholder' => 'Utilisez le nom exact figurant dans la liste des succursales'],
                    'branch_city' => ['label' => 'Ville actuelle de la succursale (uniquement si les noms sont identiques)'],
                    'branch_province' => ['label' => 'Province actuelle de la succursale (si nécessaire)'],
                    'name' => ['label' => 'Nouveau nom de la succursale'],
                    'province' => ['label' => 'Nouvelle province ou région'],
                    'city' => ['label' => 'Nouvelle ville'],
                ],
            ],
        ],
    ],
];
