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

namespace Causal\MfaProtect\Attribute;

/**
 * Marks an Extbase action (or a whole controller) as requiring a recent proof of MFA
 * for the current frontend session.
 *
 * The controller must use {@see \Causal\MfaProtect\Traits\GuardsActionsTrait} for the
 * attribute to be evaluated.
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_CLASS)]
final class RequiresMfa
{
    /**
     * @param int $maxAge Maximum age of the proof, in seconds
     */
    public function __construct(
        public readonly int $maxAge = 300
    ) {}
}
