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

use Causal\MfaProtect\Event\MfaStepUpFailed;
use Causal\MfaProtect\Event\MfaStepUpLockedOut;
use Causal\MfaProtect\Event\MfaStepUpSucceeded;
use Causal\MfaProtect\Service\MfaProofService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Authentication\Mfa\Provider\Totp;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

class MfaProofServiceLockoutTest extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXP';

    private \DateTimeImmutable $now;

    /** @var list<object> */
    private array $events = [];

    private array $persisted = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = new \DateTimeImmutable();
        $this->events = [];
        $this->persisted = [];
    }

    public static function lockoutProvider(): \Generator
    {
        yield 'no failure' => [0, 0, false];
        yield 'below the threshold' => [4, 0, false];
        yield 'threshold reached just now' => [5, 0, true];
        yield 'above the threshold 14 minutes ago' => [9, 14 * 60, true];
        yield 'lockout expired' => [5, 15 * 60, false];
    }

    #[Test]
    #[DataProvider('lockoutProvider')]
    public function userIsLockedOutAfterTooManyFailedAttempts(int $attempts, int $secondsSinceLastAttempt, bool $expected): void
    {
        $user = $this->createUser($attempts, $this->now->getTimestamp() - $secondsSinceLastAttempt);

        self::assertSame($expected, $this->createService()->isLockedOut($user));
    }

    #[Test]
    public function lockoutCanBeDisabled(): void
    {
        $user = $this->createUser(100, $this->now->getTimestamp());

        self::assertFalse($this->createService(maxFailedAttempts: 0)->isLockedOut($user));
    }

    #[Test]
    public function validCodeIsRejectedWhileLockedOut(): void
    {
        $user = $this->createUser(5, $this->now->getTimestamp());

        self::assertFalse($this->createService()->verify($user, $this->currentCode()));
        self::assertCount(1, $this->events);
        self::assertInstanceOf(MfaStepUpLockedOut::class, $this->events[0]);
        self::assertSame([], $this->persisted, 'A locked out user must not be updated (no extension of the lockout)');
    }

    #[Test]
    public function validCodeSucceedsAndResetsFailedAttempts(): void
    {
        $user = $this->createUser(3, $this->now->getTimestamp() - 10);

        self::assertTrue($this->createService()->verify($user, $this->currentCode()));
        self::assertCount(1, $this->events);
        self::assertInstanceOf(MfaStepUpSucceeded::class, $this->events[0]);
        self::assertSame(0, $this->persisted['totp']['attempts']);
        self::assertSame($user, $this->events[0]->getUser());
    }

    #[Test]
    public function invalidCodeFailsAndCountsTheAttempt(): void
    {
        $user = $this->createUser(3, $this->now->getTimestamp() - 10);

        self::assertFalse($this->createService()->verify($user, $this->wrongCode()));
        self::assertCount(1, $this->events);
        self::assertInstanceOf(MfaStepUpFailed::class, $this->events[0]);
        self::assertSame(4, $this->persisted['totp']['attempts']);
    }

    private function currentCode(): string
    {
        return (new Totp(self::SECRET, 'sha1'))->generateTotp((int)floor($this->now->getTimestamp() / 30));
    }

    private function wrongCode(): string
    {
        return $this->currentCode() === '000000' ? '000001' : '000000';
    }

    private function createUser(int $attempts, int $updated): FrontendUserAuthentication
    {
        $user = self::createStub(FrontendUserAuthentication::class);
        $user->user = [
            'uid' => 1,
            'mfa_frontend' => json_encode([
                'totp' => ['active' => true, 'secret' => self::SECRET, 'attempts' => $attempts, 'updated' => $updated],
            ]),
        ];

        return $user;
    }

    private function createService(int $maxFailedAttempts = 5): MfaProofService
    {
        $context = new Context();
        $context->setAspect('date', new DateTimeAspect($this->now));
        // The TOTP implementation of TYPO3 uses the context as well
        GeneralUtility::setSingletonInstance(Context::class, $context);

        $connection = self::createStub(Connection::class);
        $connection->method('update')->willReturnCallback(function (string $table, array $data) {
            $this->persisted = json_decode($data['mfa_frontend'], true);
            return 1;
        });
        $connectionPool = self::createStub(ConnectionPool::class);
        $connectionPool->method('getConnectionForTable')->willReturn($connection);

        $dispatcher = self::createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(function (object $event) {
            $this->events[] = $event;
            return $event;
        });

        $configuration = self::createStub(ExtensionConfiguration::class);
        $configuration->method('get')->willReturnCallback(
            static fn(string $extension, string $path) => match ($path) {
                'maxFailedAttempts' => $maxFailedAttempts,
                'lockoutDuration' => 15,
            }
        );

        return new class ($context, $connectionPool, $dispatcher, $configuration) extends MfaProofService {
            protected function isMfaFrontendLoaded(): bool
            {
                return true;
            }
        };
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }
}
