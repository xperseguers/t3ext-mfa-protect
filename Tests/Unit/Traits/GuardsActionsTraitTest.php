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

namespace Causal\MfaProtect\Tests\Unit\Traits;

use Causal\MfaProtect\Attribute\RequiresMfa;
use Causal\MfaProtect\Event\MfaStepUpRequired;
use Causal\MfaProtect\Service\MfaProofService;
use Causal\MfaProtect\Traits\GuardsActionsTrait;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

class GuardsActionsTraitTest extends TestCase
{
    protected bool $resetSingletonInstances = true;

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    #[Test]
    public function unguardedActionIsCalled(): void
    {
        $response = $this->call('openAction', $this->createUser(), recent: false);

        self::assertSame('action called', (string)$response->getBody());
    }

    #[Test]
    public function guardedActionIsCalledWithRecentProof(): void
    {
        $response = $this->call('guardedAction', $this->createUser(), recent: true, expectedMaxAge: 120);

        self::assertSame('action called', (string)$response->getBody());
    }

    #[Test]
    public function guardedActionIsDeniedWithoutRecentProof(): void
    {
        $response = $this->call('guardedAction', $this->createUser(), recent: false, expectedMaxAge: 120);

        self::assertSame(403, $response->getStatusCode());
        self::assertStringNotContainsString('action called', (string)$response->getBody());
    }

    #[Test]
    public function guardedActionIsDeniedForAnonymousVisitor(): void
    {
        $response = $this->call('guardedAction', null, recent: true);

        self::assertSame(403, $response->getStatusCode());
    }

    #[Test]
    public function attributeOnClassGuardsAllActionsWithDefaultMaxAge(): void
    {
        $response = $this->call('openAction', $this->createUser(), recent: false, expectedMaxAge: 300, class: GuardedClass::class);

        self::assertSame(403, $response->getStatusCode());
    }

    #[Test]
    public function listenerMayProvideTheResponse(): void
    {
        $listener = static function (MfaStepUpRequired $event): void {
            $event->setResponse(new HtmlResponse('step-up page', 401));
        };

        $response = $this->call('guardedAction', $this->createUser(), recent: false, expectedMaxAge: 120, listener: $listener);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('step-up page', (string)$response->getBody());
    }

    private function call(
        string $actionMethodName,
        ?FrontendUserAuthentication $user,
        bool $recent,
        ?int $expectedMaxAge = null,
        string $class = GuardedController::class,
        ?callable $listener = null
    ): ResponseInterface {
        $proofService = self::createStub(MfaProofService::class);
        $proofService->method('isRecent')->willReturnCallback(
            function (FrontendUserAuthentication $u, int $maxAge) use ($recent, $expectedMaxAge): bool {
                if ($expectedMaxAge !== null) {
                    self::assertSame($expectedMaxAge, $maxAge);
                }
                return $recent;
            }
        );
        GeneralUtility::addInstance(MfaProofService::class, $proofService);

        $dispatcher = self::createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(static function (object $event) use ($listener): object {
            if ($listener !== null) {
                $listener($event);
            }
            return $event;
        });
        GeneralUtility::addInstance(EventDispatcherInterface::class, $dispatcher);

        $request = self::createStub(RequestInterface::class);
        $request->method('getAttribute')->willReturnCallback(
            static fn(string $name): mixed => $name === 'frontend.user' ? $user : null
        );

        $controller = new $class();
        $controller->actionMethodName = $actionMethodName;

        try {
            return $controller->run($request);
        } catch (PropagateResponseException $exception) {
            return $exception->getResponse();
        }
    }

    private function createUser(): FrontendUserAuthentication
    {
        return self::createStub(FrontendUserAuthentication::class);
    }
}

abstract class FakeActionController
{
    public string $actionMethodName = 'openAction';

    public function run(RequestInterface $request): ResponseInterface
    {
        return $this->callActionMethod($request);
    }

    protected function callActionMethod(RequestInterface $request): ResponseInterface
    {
        return new HtmlResponse('action called');
    }
}

class GuardedController extends FakeActionController
{
    use GuardsActionsTrait;

    public function openAction(): void {}

    #[RequiresMfa(maxAge: 120)]
    public function guardedAction(): void {}
}

#[RequiresMfa]
class GuardedClass extends FakeActionController
{
    use GuardsActionsTrait;

    public function openAction(): void {}
}
