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

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Session-bound proof of a recent MFA verification ("step-up").
 *
 * Other extensions may use this service to guard sensitive actions with the very same
 * proof as the one used for protected content elements.
 */
interface MfaProofServiceInterface
{
    /**
     * Returns whether the given frontend user session has been proven with MFA within the last
     * $maxAgeSeconds seconds.
     *
     * Only the proof stored in the session is taken into account, never a property of the user
     * record, as the latter may stem from a completely different session (device).
     */
    public function isRecent(FrontendUserAuthentication $user, int $maxAgeSeconds): bool;

    /**
     * Stores the proof for the current session.
     */
    public function markVerified(FrontendUserAuthentication $user): void;

    /**
     * Verifies a one-time password of the given (logged-in) frontend user.
     *
     * Too many consecutive failures lock the user out for a while (see isLockedOut()): during
     * that time, even a valid code is rejected.
     *
     * This does not mark the session as verified, see markVerified().
     *
     * PSR-14 events are dispatched on success, failure and lockout.
     */
    public function verify(FrontendUserAuthentication $user, string $otp, ?ServerRequestInterface $request = null): bool;

    /**
     * Returns whether the user is currently locked out because of too many failed attempts.
     */
    public function isLockedOut(FrontendUserAuthentication $user): bool;
}
