<?php

return [
    'projects' => [
        'project' => [
            'create' => [
                'title' => '创建项目',
                'description' => '填写项目基本信息。项目编号将自动生成，只有在预览并确认后才会创建正式记录。',
                'fields' => [
                    'title' => ['label' => '项目名称'],
                    'branch_id' => ['label' => '分支编号（可选）'],
                    'client_party_id' => ['label' => '客户编号（可选）'],
                    'contractor_party_id' => ['label' => '承包商编号（可选）'],
                    'location' => ['label' => '项目地点'],
                    'starts_on' => ['label' => '开始日期'],
                    'ends_on' => ['label' => '结束日期'],
                ],
            ],
        ],
    ],
    'workspace' => [
        'branch' => [
            'create' => [
                'title' => '创建分支',
                'description' => '填写分支名称和详细信息。分支编号将自动生成，只有在预览并确认后才会创建正式记录。',
                'fields' => [
                    'name' => ['label' => '分支名称', 'placeholder' => '例如：中央分支'],
                    'phone' => ['label' => '电话'],
                    'email' => ['label' => '电子邮件'],
                    'country_code' => ['label' => '国家代码'],
                    'province' => ['label' => '省份或州'],
                    'city' => ['label' => '城市'],
                    'address' => ['label' => '地址'],
                    'postal_code' => ['label' => '邮政编码'],
                    'is_main' => ['label' => '主分支'],
                    'status' => [
                        'label' => '状态',
                        'options' => ['active' => '启用', 'inactive' => '停用'],
                    ],
                ],
            ],
            'update' => [
                'title' => '更新分支信息',
                'description' => '请从已授权的工作区列表中按名称选择分支。如果名称重复，请填写该分支当前的城市或省份以便识别；无需输入代码或编号。然后修改名称、省份或城市。只有在预览并确认后才会应用更改。',
                'fields' => [
                    'branch_name' => ['label' => '从授权列表中选择的分支名称', 'placeholder' => '请使用分支列表中的准确名称'],
                    'branch_city' => ['label' => '分支当前城市（仅在名称重复时填写）'],
                    'branch_province' => ['label' => '分支当前省份（如有需要）'],
                    'name' => ['label' => '新的分支名称'],
                    'province' => ['label' => '新的省份或州'],
                    'city' => ['label' => '新的城市'],
                ],
            ],
        ],
    ],
];
