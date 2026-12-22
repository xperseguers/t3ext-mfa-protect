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

namespace Causal\MfaProtect\Tests\Unit\Hooks;

use Causal\MfaProtect\Hooks\DataHandler as DataHandlerHook;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\DataHandling\DataHandler;

class DataHandlerTest extends TestCase
{
    #[Test]
    public function protectionRequiresLoggedInUsers(): void
    {
        $fieldArray = ['tx_mfaprotect_enable' => 1, 'fe_group' => ''];

        $this->process('tt_content', $fieldArray);

        self::assertSame('-2', $fieldArray['fe_group']);
    }

    #[Test]
    public function existingUserGroupRestrictionIsKept(): void
    {
        $fieldArray = ['tx_mfaprotect_enable' => 1, 'fe_group' => '1,2'];

        $this->process('tt_content', $fieldArray);

        self::assertSame('1,2', $fieldArray['fe_group']);
    }

    #[Test]
    public function protectionIsDisabledWhenHiddenAtLogin(): void
    {
        $fieldArray = ['tx_mfaprotect_enable' => 1, 'fe_group' => '-1'];

        $this->process('tt_content', $fieldArray);

        self::assertSame(0, $fieldArray['tx_mfaprotect_enable']);
        self::assertSame('-1', $fieldArray['fe_group']);
    }

    #[Test]
    public function unprotectedRecordsAreLeftUntouched(): void
    {
        $fieldArray = ['tx_mfaprotect_enable' => 0, 'fe_group' => ''];

        $this->process('tt_content', $fieldArray);

        self::assertSame(['tx_mfaprotect_enable' => 0, 'fe_group' => ''], $fieldArray);
    }

    #[Test]
    public function otherTablesAreIgnored(): void
    {
        $fieldArray = ['tx_mfaprotect_enable' => 1, 'fe_group' => ''];

        $this->process('pages', $fieldArray);

        self::assertSame(['tx_mfaprotect_enable' => 1, 'fe_group' => ''], $fieldArray);
    }

    private function process(string $table, array &$fieldArray): void
    {
        (new DataHandlerHook())->processDatamap_postProcessFieldArray(
            'new',
            $table,
            'NEW123',
            $fieldArray,
            self::createStub(DataHandler::class)
        );
    }
}
