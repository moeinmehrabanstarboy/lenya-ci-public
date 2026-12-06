<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Official statutory-source hosts
    |--------------------------------------------------------------------------
    |
    | A source URL is necessary but not sufficient evidence for activating a
    | statutory rule. Activation also records the authority, document number,
    | document date, reviewer and effective interval. Reviewers must verify the
    | actual document before activating a rule.
    |
    */
    'official_rule_source_hosts' => [
        'income_tax' => [
            'tax.gov.ir',
            'intamedia.ir',
            'tp.tax.gov.ir',
            'rrk.ir',
        ],
        'social_insurance' => [
            'tamin.ir',
            'news.tamin.ir',
        ],
    ],
];
