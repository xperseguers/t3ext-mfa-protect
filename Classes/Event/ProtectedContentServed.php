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

namespace Causal\MfaProtect\Event;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Dispatched when protected content has been served to a frontend user (MFA proof was recent).
 */
final class ProtectedContentServed
{
    public function __construct(
        private readonly FrontendUserAuthentication $user,
        private readonly int $contentUid,
        private readonly ?ServerRequestInterface $request = null
    ) {}

    public function getUser(): FrontendUserAuthentication
    {
        return $this->user;
    }

    public function getContentUid(): int
    {
        return $this->contentUid;
    }

    public function getRequest(): ?ServerRequestInterface
    {
        return $this->request;
    }
}
