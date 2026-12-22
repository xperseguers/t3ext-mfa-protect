<?php

defined('TYPO3') || die();

\TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin(
    'ContainerTest',
    'Guarded',
    [\Causal\MfaProtect\Tests\Functional\Fixtures\Controller\GuardedController::class => 'open,delete'],
    [\Causal\MfaProtect\Tests\Functional\Fixtures\Controller\GuardedController::class => 'open,delete']
);
