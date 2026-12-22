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

namespace Causal\MfaProtect\Traits;

use Causal\MfaProtect\Event\ProtectedContentServed;
use Causal\MfaProtect\Service\MfaProofService;
use Causal\MfaProtect\Service\MfaProofServiceInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\TypoScript\TypoScriptService;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

trait MfaProtectTrait
{
    protected static int $instances = 0;

    /**
     * Validity of a MFA verification, in seconds
     */
    protected static ?int $tokenValidity = null;

    /**
     * Whether a one-time password has been submitted in the current request but was not valid.
     */
    protected static bool $verificationFailed = false;

    protected function registerProtectedContentElement(): void
    {
        $request = $GLOBALS['TYPO3_REQUEST'];
        $instancesObject = $request->getAttribute('mfa_protect.instances');
        if ($instancesObject === null) {
            $instancesObject = new \stdClass();
            $instancesObject->instances = 0;
            $GLOBALS['TYPO3_REQUEST'] = $request = $request->withAttribute('mfa_protect.instances', $instancesObject);
        }
        static::$instances = ++$instancesObject->instances;
        if (static::$instances === 1) {
            static::$verificationFailed = false;
        }
    }

    protected function checkNewMfaToken(): bool
    {
        if ($this->getRequest()->getMethod() === 'POST' && static::$instances === 1) {
            $oneTimePassword = $this->getRequest()->getParsedBody()['totp'] ?? '';
            if (!is_string($oneTimePassword)) {
                $oneTimePassword = '';
            }
            static::$verificationFailed = $oneTimePassword !== '';

            $user = $this->getFrontendUserAuthentication();
            $proofService = $this->getMfaProofService();
            if ($oneTimePassword !== '' && $proofService->verify($user, $oneTimePassword, $this->getRequest())) {
                $proofService->markVerified($user);
                static::$verificationFailed = false;

                // Do not serve the content from a POST request (resubmission): redirect to the same URL.
                // The response is propagated right away, bypassing the middlewares that would normally
                // persist the session data, so we have to do it ourselves.
                $user->storeSessionData();
                throw new PropagateResponseException(new RedirectResponse($this->getRequest()->getUri(), 303), 1766400000);
            }
        }

        return false;
    }

    protected function isMfaTokenRecent(): bool
    {
        return $this->getMfaProofService()->isRecent(
            $this->getFrontendUserAuthentication(),
            $this->getTokenValidity()
        );
    }

    protected function isMfaLockedOut(): bool
    {
        return $this->getMfaProofService()->isLockedOut($this->getFrontendUserAuthentication());
    }

    protected function dispatchProtectedContentServed(int $contentUid): void
    {
        GeneralUtility::makeInstance(EventDispatcherInterface::class)->dispatch(
            new ProtectedContentServed($this->getFrontendUserAuthentication(), $contentUid, $this->getRequest())
        );
    }

    protected function getMfaProofService(): MfaProofServiceInterface
    {
        return GeneralUtility::makeInstance(MfaProofService::class);
    }

    protected function getAvailableMfaProviders(): array
    {
        $user = $this->getFrontendUserAuthentication()->user;

        if (ExtensionManagementUtility::isLoaded('mfa_frontend')) {
            // TODO: add support for any kind of MFA
            $mfa = json_decode($user['mfa_frontend'] ?? '', true) ?? [];
            $hasTotp = $mfa['totp']['active'] ?? false;
        } else {
            // NOTE: This part is not supposed to be working until that bug gets fixed:
            //       https://forge.typo3.org/issues/102081
            $mfa = json_decode($user['mfa'] ?? '', true) ?? [];
            $hasTotp = $mfa['totp']['active'] ?? false;
        }

        return $hasTotp ? ['totp'] : [];
    }

    protected function getTokenValidity(): int
    {
        if (static::$tokenValidity !== null) {
            return static::$tokenValidity;
        }

        $pluginSettings = $this->getSettings();

        $tsKey = 'tokenValidity';
        $tokenValidity = $pluginSettings[$tsKey] ?? null;
        if (is_array($tokenValidity)) {
            // Dynamic value
            $typoScriptService = GeneralUtility::makeInstance(TypoScriptService::class);
            $pluginSettings = $typoScriptService->convertPlainArrayToTypoScriptArray($pluginSettings);
        }
        if (array_key_exists($tsKey . '.', $pluginSettings)) {
            $tokenValidity = $this->getContentObjectRenderer()->cObjGetSingle(
                $pluginSettings[$tsKey] ?? '',
                $pluginSettings[$tsKey . '.'] ?? []
            );
        }

        $tokenValidity = max(0, (int)$tokenValidity);
        static::$tokenValidity = 60 * $tokenValidity;
        return static::$tokenValidity;
    }

    protected function getFrontendUserAuthentication(): FrontendUserAuthentication
    {
        return $this->getRequest()->getAttribute('frontend.user');
    }

    abstract protected function getSettings(): array;

    abstract protected function getContentObjectRenderer(): ContentObjectRenderer;

    abstract protected function getRequest(): ServerRequestInterface;
}
