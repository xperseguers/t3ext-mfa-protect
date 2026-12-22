<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace Causal\MfaProtect\Tests\Functional;

use Causal\MfaProtect\Controller\ContentController;
use Causal\MfaProtect\EventListener\FrontendContentObjectRecordsEventListener;
use Causal\MfaProtect\Hooks\DataHandler;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test cases checking the wiring of the extension within TYPO3.
 */
class ExtensionWiringTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['causal/mfa-protect'];

    #[Test]
    public function servicesCanBeAutowired(): void
    {
        self::assertInstanceOf(
            FrontendContentObjectRecordsEventListener::class,
            $this->get(FrontendContentObjectRecordsEventListener::class)
        );
    }

    #[Test]
    public function dataHandlerHookIsRegistered(): void
    {
        self::assertContains(
            DataHandler::class,
            $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']
        );
    }

    #[Test]
    public function contentPluginIsRegistered(): void
    {
        self::assertArrayHasKey(
            ContentController::class,
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['extbase']['extensions']['MfaProtect']['plugins']['Content']['controllers'] ?? []
        );
    }

    #[Test]
    public function protectionFieldIsAvailableInContentElementForm(): void
    {
        self::assertArrayHasKey('tx_mfaprotect_enable', $GLOBALS['TCA']['tt_content']['columns']);
        self::assertStringContainsString(
            'tx_mfaprotect_enable',
            $GLOBALS['TCA']['tt_content']['palettes']['hidden']['showitem']
        );
    }
}
