<?php

if (!defined('TYPO3')) {
    die('Access denied.');
}

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin(
    'ap_docchecklogin',
    'DocCheckAuthentication',
    [
        \Antwerpes\ApDocchecklogin\Controller\DocCheckAuthenticationController::class => 'main',
    ],
    // non-cacheable actions
    [
        \Antwerpes\ApDocchecklogin\Controller\DocCheckAuthenticationController::class => 'main',
    ]
);

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addService(
    'ap_docchecklogin', 'auth', \Antwerpes\ApDocchecklogin\DocCheckAuthenticationService::class,
    [
        'title' => 'DocCheckAuthenticationService',
        'subtype' => 'getUserFE,authUserFE',
        'available' => true,
        'priority' => 80,
        'quality' => 60,
        'className' => \Antwerpes\ApDocchecklogin\DocCheckAuthenticationService::class,
    ]
);
