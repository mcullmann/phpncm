<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Validation;

use PhpIpam\Ncm\NcmException;

/**
 * Raised when user input does not satisfy the service catalog.
 * Carries one message per offending parameter.
 */
final class ValidationException extends NcmException
{
    /** @param array<string, string> $errors parameter name => message */
    public function __construct(public readonly array $errors)
    {
        $lines = [];
        foreach ($errors as $param => $message) {
            $lines[] = $param.': '.$message;
        }
        parent::__construct('Invalid input: '.implode('; ', $lines));
    }
}
