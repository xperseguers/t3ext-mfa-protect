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

namespace Causal\MfaProtect\Tests\Functional\Guard;

use Causal\MfaProtect\Tests\Functional\AbstractFrontendTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Functional test cases checking actions guarded with #[RequiresMfa].
 */
class GuardedActionTest extends AbstractFrontendTestCase
{
    protected array $configurationToUseInTestInstance = [
        'FE' => ['cacheHash' => ['enforceValidation' => false]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFrontendRootPage(1, ['EXT:mfa_protect/Tests/Functional/Fixtures/guard.typoscript']);
    }

    #[Test]
    public function unguardedActionIsExecuted(): void
    {
        $body = $this->render($this->createRequest('open'));

        self::assertStringContainsString('open action executed', $body);
    }

    #[Test]
    public function guardedActionIsDeniedWithoutProofInSession(): void
    {
        $response = $this->request($this->createRequest('delete'));

        self::assertSame(403, $response->getStatusCode());
        self::assertStringNotContainsString('delete action executed', (string)$response->getBody());
    }

    private function createRequest(string $action): InternalRequest
    {
        return new InternalRequest('https://example.com/?tx_containertest_guarded[action]=' . $action . '&tx_containertest_guarded[controller]=Guarded');
    }
}
