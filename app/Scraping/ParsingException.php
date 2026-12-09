<?php

namespace App\Scraping;

use RuntimeException;

/**
 * O HTML não tem a estrutura esperada (elemento ausente ou valor desconhecido).
 */
class ParsingException extends RuntimeException
{
    public static function missing(string $what): self
    {
        return new self("Could not find {$what} in the page.");
    }

    public static function unexpected(string $what, string $value): self
    {
        return new self("Unexpected {$what}: \"{$value}\".");
    }
}
