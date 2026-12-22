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

namespace Causal\MfaProtect\Service;

use TYPO3\CMS\Core\Authentication\Mfa\Provider\Totp;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

class MfaProofService implements MfaProofServiceInterface
{
    /**
     * Session key holding the time of the last verification done by EXT:mfa_protect.
     */
    public const SESSION_KEY = 'mfa_protect.time';

    /**
     * Session key EXT:mfa_frontend (or any other MFA provider) may use to tell when the session
     * has been authenticated with MFA at login.
     */
    public const SESSION_KEY_AUTHENTICATED_AT = 'mfa_frontend.authenticated_at';

    public function __construct(
        private readonly Context $context,
        private readonly ConnectionPool $connectionPool
    ) {}

    public function isRecent(FrontendUserAuthentication $user, int $maxAgeSeconds): bool
    {
        $lastProof = max(
            (int)$user->getSessionData(self::SESSION_KEY),
            (int)$user->getSessionData(self::SESSION_KEY_AUTHENTICATED_AT)
        );

        return $lastProof > 0 && $lastProof >= $this->getTimestamp() - $maxAgeSeconds;
    }

    public function markVerified(FrontendUserAuthentication $user): void
    {
        $user->setSessionData(self::SESSION_KEY, $this->getTimestamp());
    }

    public function verify(FrontendUserAuthentication $user, string $otp): bool
    {
        if (!preg_match('/^[0-9]{6}$/', $otp)) {
            return false;
        }
        if (!ExtensionManagementUtility::isLoaded('mfa_frontend')) {
            throw new \RuntimeException('Sorry, we currently don\'t know how to validate your MFA token', 1696525584);
        }

        $mfa = json_decode($user->user['mfa_frontend'] ?? '', true) ?? [];
        if (!($mfa['totp']['active'] ?? false)) {
            return false;
        }

        $now = $this->getTimestamp();
        $totp = GeneralUtility::makeInstance(Totp::class, $mfa['totp']['secret'] ?? '', 'sha1');
        $valid = $totp->verifyTotp($otp, 2) === true; // Same grace period as TYPO3 core
        if ($valid) {
            // Store last usage of TOTP
            $mfa['totp']['lastUsed'] = $now;
            // Reset failed attempts
            $mfa['totp']['attempts'] = 0;
        } else {
            // Increase failed attempts
            $mfa['totp']['attempts'] = ($mfa['totp']['attempts'] ?? 0) + 1;
        }
        $mfa['totp']['updated'] = $now;
        $this->persistMfa($user, $mfa);

        return $valid;
    }

    /**
     * BEWARE: this method is only supposed to be called if EXT:mfa_frontend is loaded.
     */
    protected function persistMfa(FrontendUserAuthentication $user, array $mfa): void
    {
        $encoded = json_encode($mfa);
        $this->connectionPool
            ->getConnectionForTable('fe_users')
            ->update('fe_users', ['mfa_frontend' => $encoded], ['uid' => $user->user['uid']]);
        $user->user['mfa_frontend'] = $encoded;
    }

    protected function getTimestamp(): int
    {
        return (int)$this->context->getPropertyFromAspect('date', 'timestamp');
    }
}
