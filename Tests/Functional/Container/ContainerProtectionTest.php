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

use Causal\MfaProtect\Tests\Functional\AbstractFrontendTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Functional test cases checking the protection of content elements, in particular within
 * containers of EXT:container (v3 and v4).
 */
class ContainerProtectionTest extends AbstractFrontendTestCase
{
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
}
