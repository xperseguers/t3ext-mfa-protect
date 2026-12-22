<?php

declare(strict_types=1);

use B13\Container\Tca\ContainerConfiguration;
use B13\Container\Tca\Registry;
use TYPO3\CMS\Core\Utility\GeneralUtility;

defined('TYPO3') || die();

GeneralUtility::makeInstance(Registry::class)->configureContainer(
    new ContainerConfiguration(
        'test-container',
        'Test container',
        'Container used by the functional tests',
        [
            [
                ['name' => 'Content', 'colPos' => 201],
            ],
        ]
    )
);
