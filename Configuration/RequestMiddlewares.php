<?php

return [
    'frontend' => [
        'antwerpes/doccheck-callback' => [
            'target' => \Antwerpes\ApDocchecklogin\Callback::class,
            'after' => ['typo3/cms-frontend/authentication'],
            'before' => ['typo3/cms-frontend/page-resolver'],
        ],
    ],
];
