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

namespace Causal\MfaProtect\Tests\Functional\Container;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test cases checking the protection of content elements, in particular within
 * containers of EXT:container (v3 and v4).
 */
class ContainerProtectionTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'b13/container',
        'causal/mfa-protect',
        __DIR__ . '/../Fixtures/Extensions/container_test',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $siteDirectory = Environment::getConfigPath() . '/sites/test';
        GeneralUtility::mkdir_deep($siteDirectory);
        copy(__DIR__ . '/../Fixtures/sites/test/config.yaml', $siteDirectory . '/config.yaml');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/container.csv');
        $this->setUpFrontendRootPage(1, ['EXT:mfa_protect/Tests/Functional/Fixtures/container.typoscript']);
    }

    #[Test]
    public function protectedContentInContainerIsReplacedWithCover(): void
    {
        $body = $this->render();

        self::assertStringContainsString('test-container', $body);
        self::assertStringContainsString('Public child', $body);
        self::assertStringNotContainsString('Secret child', $body);
        self::assertStringContainsString('class="mfaprotect"', $body);
    }

    #[Test]
    public function protectedContentOutsideOfContainerIsReplacedWithCover(): void
    {
        $body = $this->render();

        self::assertStringContainsString('Public top-level', $body);
        self::assertStringNotContainsString('Secret top-level', $body);
        // One cover for the protected content element in the container and one for the one outside
        self::assertSame(2, substr_count($body, 'class="mfaprotect"'));
    }

    #[Test]
    public function coverShowsTheCodeFormWithoutErrorMessageInitially(): void
    {
        $body = $this->render();

        self::assertStringContainsString('name="totp"', $body);
        self::assertStringContainsString('autocomplete="one-time-code"', $body);
        self::assertStringNotContainsString('mfaprotect__error', $body);
    }

    #[Test]
    public function coverShowsAnErrorMessageAfterAnInvalidCode(): void
    {
        $request = (new InternalRequest('https://example.com/'))
            ->withMethod('POST')
            ->withParsedBody(['provider' => 'totp', 'totp' => 'abc']);

        $body = $this->render($request);

        self::assertStringContainsString('mfaprotect__error', $body);
        self::assertStringContainsString('aria-invalid="true"', $body);
        self::assertStringNotContainsString('Secret top-level', $body);
    }

    private function render(?InternalRequest $request = null): string
    {
        $response = $this->executeFrontendSubRequest(
            $request ?? new InternalRequest('https://example.com/'),
            (new InternalRequestContext())->withFrontendUserId(1)
        );
        self::assertSame(200, $response->getStatusCode());

        return (string)$response->getBody();
    }
}
