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

namespace Causal\MfaProtect\Tests\Unit\Xclass\Container\DataProcessing;

use B13\Container\DataProcessing\ContainerProcessor as BaseContainerProcessor;
use Causal\MfaProtect\Xclass\Container\DataProcessing\ContainerProcessor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ContainerProcessorTest extends TestCase
{
    #[Test]
    public function xclassIsCompatibleWithInstalledVersionOfContainer(): void
    {
        // Loading the class fails with a fatal error if it is not compatible with the parent class
        self::assertTrue(class_exists(ContainerProcessor::class));
        self::assertTrue(is_subclass_of(ContainerProcessor::class, BaseContainerProcessor::class));
    }
}
