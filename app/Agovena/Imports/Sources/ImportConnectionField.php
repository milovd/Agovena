<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Sources;

/**
 * A connection detail an import source asks for. Values are strings; a secret field is a
 * password input that is never shown again once saved.
 */
final readonly class ImportConnectionField
{
    public const TYPES = ['text', 'number', 'password'];

    public function __construct(
        public string $key,
        public string $label,
        public string $type = 'text',
        public bool $required = true,
        public string $default = '',
        public string $help = '',
        public int $maxLength = 255,
    ) {
        if (preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $key) !== 1) {
            throw new \InvalidArgumentException('Import connection field keys are lowercase identifiers.');
        }
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unknown import connection field type.');
        }
    }

    public function isSecret(): bool
    {
        return $this->type === 'password';
    }
}
