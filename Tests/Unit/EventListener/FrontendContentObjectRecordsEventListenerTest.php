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

namespace Causal\MfaProtect\Tests\Unit\EventListener;

use Causal\MfaProtect\EventListener\FrontendContentObjectRecordsEventListener;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;
use TYPO3\CMS\Frontend\ContentObject\Event\ModifyRecordsAfterFetchingContentEvent;

class FrontendContentObjectRecordsEventListenerTest extends TestCase
{
    private CacheInstruction $cacheInstruction;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cacheInstruction = new CacheInstruction();
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest())
            ->withAttribute('frontend.cache.instruction', $this->cacheInstruction);
        $GLOBALS['EXEC_TIME'] = 1700000000;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST'], $GLOBALS['EXEC_TIME']);
        parent::tearDown();
    }

    #[Test]
    public function protectedRecordsAreReplacedWithTheWrapperPlugin(): void
    {
        $event = $this->createEvent([
            ['uid' => 1, 'CType' => 'text', 'header_layout' => 0, 'tx_mfaprotect_enable' => 1],
            ['uid' => 2, 'CType' => 'text', 'header_layout' => 0, 'tx_mfaprotect_enable' => 0],
        ]);

        (new FrontendContentObjectRecordsEventListener())->modifyDBRow($event);

        $records = $event->getRecords();
        self::assertSame('mfaprotect_content', $records[0]['CType']);
        self::assertSame(100, $records[0]['header_layout']);
        self::assertSame(1700000000, $records[0]['tstamp']);
        self::assertSame('text', $records[1]['CType']);
        self::assertSame(0, $records[1]['header_layout']);
    }

    #[Test]
    public function cacheIsDisabled(): void
    {
        $event = $this->createEvent([['uid' => 1, 'CType' => 'text', 'tx_mfaprotect_enable' => 1]]);

        (new FrontendContentObjectRecordsEventListener())->modifyDBRow($event);

        self::assertFalse($this->cacheInstruction->isCachingAllowed());
    }

    #[Test]
    public function otherTablesAreIgnored(): void
    {
        $records = [['uid' => 1, 'CType' => 'text', 'tx_mfaprotect_enable' => 1]];
        $event = $this->createEvent($records, 'pages');

        (new FrontendContentObjectRecordsEventListener())->modifyDBRow($event);

        self::assertSame($records, $event->getRecords());
        self::assertTrue($this->cacheInstruction->isCachingAllowed());
    }

    private function createEvent(array $records, string $table = 'tt_content'): ModifyRecordsAfterFetchingContentEvent
    {
        return new ModifyRecordsAfterFetchingContentEvent($records, '', 0, 0, false, false, ['table' => $table]);
    }
}
