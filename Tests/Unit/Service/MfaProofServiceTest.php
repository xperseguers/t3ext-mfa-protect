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

namespace Causal\MfaProtect\Tests\Unit\Service;

use Causal\MfaProtect\Service\MfaProofService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

class MfaProofServiceTest extends TestCase
{
    private const NOW = 1700000000;

    public static function recentProvider(): \Generator
    {
        yield 'no proof at all' => [[], 1800, false];
        yield 'verified just now' => [['mfa_protect.time' => self::NOW], 1800, true];
        yield 'verified within validity' => [['mfa_protect.time' => self::NOW - 1799], 1800, true];
        yield 'verified exactly at the limit' => [['mfa_protect.time' => self::NOW - 1800], 1800, true];
        yield 'verification expired' => [['mfa_protect.time' => self::NOW - 1801], 1800, false];
        yield 'authenticated with MFA at login' => [['mfa_frontend.authenticated_at' => self::NOW - 60], 1800, true];
        yield 'login with MFA expired' => [['mfa_frontend.authenticated_at' => self::NOW - 3600], 1800, false];
        yield 'most recent proof wins' => [
            ['mfa_protect.time' => self::NOW - 3600, 'mfa_frontend.authenticated_at' => self::NOW - 10],
            1800,
            true,
        ];
        yield 'zero validity only accepts a proof of the current second' => [['mfa_protect.time' => self::NOW - 1], 0, false];
    }

    #[Test]
    #[DataProvider('recentProvider')]
    public function isRecentOnlyTrustsTheSessionProof(array $sessionData, int $maxAge, bool $expected): void
    {
        $user = self::createStub(FrontendUserAuthentication::class);
        $user->method('getSessionData')->willReturnCallback(static fn(string $key) => $sessionData[$key] ?? null);

        self::assertSame($expected, $this->createService()->isRecent($user, $maxAge));
    }

    #[Test]
    public function isRecentIgnoresProofStoredInTheUserRecord(): void
    {
        $user = self::createStub(FrontendUserAuthentication::class);
        $user->user = [
            'uid' => 1,
            'mfa_frontend' => json_encode(['totp' => ['active' => true, 'lastUsed' => self::NOW]]),
        ];

        self::assertFalse($this->createService()->isRecent($user, 1800));
    }

    #[Test]
    public function markVerifiedStoresTheCurrentTimeInTheSession(): void
    {
        $user = $this->createMock(FrontendUserAuthentication::class);
        $user->expects($this->once())->method('setSessionData')->with('mfa_protect.time', self::NOW);

        $this->createService()->markVerified($user);
    }

    #[Test]
    public function verifyRejectsMalformedCodesWithoutTouchingTheUser(): void
    {
        $user = self::createStub(FrontendUserAuthentication::class);
        $service = $this->createService();

        self::assertFalse($service->verify($user, ''));
        self::assertFalse($service->verify($user, 'abcdef'));
        self::assertFalse($service->verify($user, '12345'));
        self::assertFalse($service->verify($user, '1234567'));
    }

    private function createService(): MfaProofService
    {
        $context = new Context();
        $context->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . self::NOW)));

        return new MfaProofService(
            $context,
            self::createStub(ConnectionPool::class),
            self::createStub(EventDispatcherInterface::class),
            self::createStub(ExtensionConfiguration::class)
        );
    }
}
