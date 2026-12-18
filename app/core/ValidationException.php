<?php

declare(strict_types=1);

/**
 * Form input was rejected. Holds one message per field (key '' for form-wide messages);
 * all messages are written for the person filling in the form and are safe to show.
 */
final class ValidationException extends RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }

    public static function single(string $field, string $message): self
    {
        return new self([$field => $message]);
    }
}
