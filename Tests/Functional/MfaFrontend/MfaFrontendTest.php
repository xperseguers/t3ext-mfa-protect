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

namespace Causal\MfaProtect\Tests\Functional\MfaFrontend;

use Causal\MfaProtect\Tests\Functional\AbstractFrontendTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\Mfa\Provider\Totp;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Functional test cases checking the verification of one-time passwords
 * with EXT:mfa_frontend.
 */
class MfaFrontendTest extends AbstractFrontendTestCase
{
    /**
     * Base32-encoded secret of the frontend user
     */
    private const SECRET = 'JBSWY3DPEHPK3PXP';

    protected array $testExtensionsToLoad = [
        'b13/container',
        'causal/mfa-protect',
        'causal/mfa-frontend',
        __DIR__ . '/../Fixtures/Extensions/container_test',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->getConnectionPool()->getConnectionForTable('fe_users')->update(
            'fe_users',
            [
                'mfa_frontend' => json_encode([
                    'totp' => ['active' => true, 'secret' => self::SECRET, 'attempts' => 0, 'lastUsed' => 0],
                ]),
            ],
            ['uid' => 1]
        );
    }

    #[Test]
    public function validCodeRedirectsInsteadOfServingContentFromThePostRequest(): void
    {
        $response = $this->request($this->postCode($this->currentCode()));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('https://example.com/', $response->getHeaderLine('Location'));
        self::assertStringNotContainsString('Secret top-level', (string)$response->getBody());
    }

    #[Test]
    public function validCodeIsStoredAsProofInTheSession(): void
    {
        $this->request($this->postCode($this->currentCode()));

        $sessions = $this->getConnectionPool()->getConnectionForTable('fe_sessions')
            ->select(['ses_data'], 'fe_sessions', ['ses_userid' => 1])
            ->fetchFirstColumn();
        $proofs = array_filter(array_map(
            static fn(string $data): int => (int)(unserialize($data, ['allowed_classes' => false])['mfa_protect.time'] ?? 0),
            $sessions
        ));
        self::assertCount(1, $proofs);
        self::assertEqualsWithDelta(time(), reset($proofs), 10);
    }

    #[Test]
    public function validCodeIsRecordedForTheUser(): void
    {
        $this->request($this->postCode($this->currentCode()));

        $mfa = $this->getMfaOfUser();
        self::assertGreaterThan(0, $mfa['totp']['lastUsed']);
        self::assertSame(0, $mfa['totp']['attempts']);
    }

    #[Test]
    public function invalidCodeKeepsContentProtectedAndCountsTheAttempt(): void
    {
        $body = $this->render($this->postCode('000000'));

        self::assertStringNotContainsString('Secret top-level', $body);
        self::assertStringNotContainsString('Secret child', $body);
        self::assertStringContainsString('mfaprotect__error', $body);
        self::assertSame(1, $this->getMfaOfUser()['totp']['attempts']);
    }

    #[Test]
    public function recentVerificationOfTheUserOnAnotherSessionDoesNotUnlockTheContent(): void
    {
        // The user verified a code a minute ago, but on another device: this very session has no proof
        $this->getConnectionPool()->getConnectionForTable('fe_users')->update(
            'fe_users',
            [
                'mfa_frontend' => json_encode([
                    'totp' => ['active' => true, 'secret' => self::SECRET, 'attempts' => 0, 'lastUsed' => time() - 60],
                ]),
            ],
            ['uid' => 1]
        );

        $body = $this->render();

        self::assertStringNotContainsString('Secret top-level', $body);
        self::assertStringNotContainsString('Secret child', $body);
        self::assertSame(2, substr_count($body, 'class="mfaprotect"'));
    }

    #[Test]
    public function validCodeIsRejectedWhileTheUserIsLockedOut(): void
    {
        $this->setMfa(['attempts' => 5, 'updated' => time()]);

        $body = $this->render($this->postCode($this->currentCode()));

        self::assertStringNotContainsString('Secret top-level', $body);
        self::assertStringContainsString('Too many invalid codes', $body);
        self::assertStringNotContainsString('name="totp"', $body);
    }

    #[Test]
    public function lockoutIsShownInsteadOfTheFormBeforeAnyAttempt(): void
    {
        $this->setMfa(['attempts' => 7, 'updated' => time() - 60]);

        $body = $this->render();

        self::assertStringContainsString('Too many invalid codes', $body);
        self::assertStringNotContainsString('name="totp"', $body);
    }

    #[Test]
    public function validCodeIsAcceptedOnceTheLockoutIsOver(): void
    {
        $this->setMfa(['attempts' => 5, 'updated' => time() - 16 * 60]);

        $response = $this->request($this->postCode($this->currentCode()));

        self::assertSame(303, $response->getStatusCode());
    }

    private function setMfa(array $totp): void
    {
        $this->getConnectionPool()->getConnectionForTable('fe_users')->update(
            'fe_users',
            ['mfa_frontend' => json_encode(['totp' => array_merge(['active' => true, 'secret' => self::SECRET, 'lastUsed' => 0], $totp)])],
            ['uid' => 1]
        );
    }

    private function postCode(string $code): InternalRequest
    {
        return (new InternalRequest('https://example.com/'))
            ->withMethod('POST')
            ->withParsedBody(['provider' => 'totp', 'totp' => $code]);
    }

    private function currentCode(): string
    {
        return (new Totp(self::SECRET, 'sha1'))->generateTotp((int)floor(time() / 30));
    }

    private function getMfaOfUser(): array
    {
        $json = $this->getConnectionPool()->getConnectionForTable('fe_users')
            ->select(['mfa_frontend'], 'fe_users', ['uid' => 1])
            ->fetchOne();

        return json_decode((string)$json, true);
    }
}
