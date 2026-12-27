<?php

namespace App\Services;

class Secrets
{
    public const HIDDEN = '••••••';

    /** Masks secret-looking values in commands, YAML, env files and output. */
    public static function mask(string $text): string
    {
        $h = self::HIDDEN;
        $word = '[\w.-]*(?:pass|pwd|secret|token|key|credential|auth|dsn|url)[\w.-]*';

        return preg_replace([
            '/^(\s*env\s*=).*$/mi',
            '/((?:^|\s)(?:-e|--env)[\s=]+[\'"]?\w+=)[^\s\'"]+/m',
            '/^(\s*-?\s*value\s*:\s*).+$/mi',
            "/({$word}[\"']?\\s*[=:]\\s*)[^\\s,]+/i",
            '/^(\s*-?\s*[A-Z][A-Z0-9_]+\s*[=:]\s*).+$/m',
            '#(://[^/\s:]+:)[^@\s]+(@)#',
        ], ["$1$h", "$1$h", "$1$h", "$1$h", "$1$h", "$1$h$2"], $text);
    }
}
