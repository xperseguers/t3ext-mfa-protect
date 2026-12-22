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

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Base class for functional tests rendering a frontend page with protected content elements
 * as a logged-in frontend user.
 */
abstract class AbstractFrontendTestCase extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'b13/container',
        'causal/mfa-protect',
        __DIR__ . '/Fixtures/Extensions/container_test',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $siteDirectory = Environment::getConfigPath() . '/sites/test';
        GeneralUtility::mkdir_deep($siteDirectory);
        copy(__DIR__ . '/Fixtures/sites/test/config.yaml', $siteDirectory . '/config.yaml');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/container.csv');
        $this->setUpFrontendRootPage(1, ['EXT:mfa_protect/Tests/Functional/Fixtures/container.typoscript']);
    }

    protected function render(?InternalRequest $request = null): string
    {
        $response = $this->request($request);
        self::assertSame(200, $response->getStatusCode());

        return (string)$response->getBody();
    }

    protected function request(?InternalRequest $request = null): ResponseInterface
    {
        return $this->executeFrontendSubRequest(
            $request ?? new InternalRequest('https://example.com/'),
            (new InternalRequestContext())->withFrontendUserId(1)
        );
    }
}
