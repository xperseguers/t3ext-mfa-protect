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

use Causal\MfaProtect\Attribute\RequiresMfa;
use Causal\MfaProtect\Event\MfaStepUpRequired;
use Causal\MfaProtect\Service\MfaProofService;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Use in an Extbase ActionController to guard actions with #[RequiresMfa]:
 *
 *     class OrderController extends ActionController
 *     {
 *         use GuardsActionsTrait;
 *
 *         #[RequiresMfa(maxAge: 300)]
 *         public function deleteAction(): ResponseInterface { ... }
 *     }
 *
 * The check happens before the arguments are validated and the action is called. If the
 * session has no proof of MFA younger than maxAge, the action is not called and
 * MfaStepUpRequired is dispatched to let a listener provide a response (default: 403),
 * which is then propagated as the response of the whole request.
 */
trait GuardsActionsTrait
{
    protected function callActionMethod(RequestInterface $request): ResponseInterface
    {
        $requirement = $this->getMfaRequirement();
        if ($requirement !== null) {
            $user = $request->getAttribute('frontend.user');
            $proofService = GeneralUtility::makeInstance(MfaProofService::class);
            if (!$user instanceof FrontendUserAuthentication || !$proofService->isRecent($user, $requirement->maxAge)) {
                // Propagate the response so that its status code (or redirect) is not lost when the
                // plugin output gets embedded in the page, which depends on the TYPO3 version.
                throw new PropagateResponseException($this->createMfaRequiredResponse($request, $user, $requirement), 1766400001);
            }
        }

        return parent::callActionMethod($request);
    }

    protected function getMfaRequirement(): ?RequiresMfa
    {
        $reflections = [new \ReflectionMethod($this, $this->actionMethodName), new \ReflectionClass($this)];
        foreach ($reflections as $reflection) {
            $attributes = $reflection->getAttributes(RequiresMfa::class);
            if ($attributes !== []) {
                return $attributes[0]->newInstance();
            }
        }

        return null;
    }

    protected function createMfaRequiredResponse(RequestInterface $request, mixed $user, RequiresMfa $requirement): ResponseInterface
    {
        $response = null;
        if ($user instanceof FrontendUserAuthentication) {
            $event = new MfaStepUpRequired(
                $user,
                static::class . '::' . $this->actionMethodName,
                $requirement->maxAge,
                $request
            );
            GeneralUtility::makeInstance(EventDispatcherInterface::class)->dispatch($event);
            $response = $event->getResponse();
        }

        return $response ?? new HtmlResponse('Multi-factor authentication required.', 403);
    }
}
