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

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Dispatched when an action guarded with #[RequiresMfa] is called without a recent proof of MFA.
 *
 * A listener may provide the response to return instead of the action, typically a redirect
 * to a page asking for a one-time password. Without a response, "403 Forbidden" is returned.
 */
final class MfaStepUpRequired
{
    private ?ResponseInterface $response = null;

    public function __construct(
        private readonly FrontendUserAuthentication $user,
        private readonly string $action,
        private readonly int $maxAge,
        private readonly ServerRequestInterface $request
    ) {}

    public function getUser(): FrontendUserAuthentication
    {
        return $this->user;
    }

    /**
     * Guarded action, as "ControllerClass::actionMethod"
     */
    public function getAction(): string
    {
        return $this->action;
    }

    public function getMaxAge(): int
    {
        return $this->maxAge;
    }

    public function getRequest(): ServerRequestInterface
    {
        return $this->request;
    }

    public function getResponse(): ?ResponseInterface
    {
        return $this->response;
    }

    public function setResponse(?ResponseInterface $response): void
    {
        $this->response = $response;
    }
}
