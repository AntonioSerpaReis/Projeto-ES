<?php

namespace App\Support\Eventos;

/**
 * Regras de uma exchange `topic` do RabbitMQ: palavras separadas por ponto,
 * `*` = exatamente uma palavra, `#` = zero ou mais palavras.
 */
final class TopicMatcher
{
    public static function matches(string $binding, string $routingKey): bool
    {
        return self::match(explode('.', $binding), explode('.', $routingKey));
    }

    /**
     * @param  array<int, string>  $pattern
     * @param  array<int, string>  $words
     */
    private static function match(array $pattern, array $words): bool
    {
        if ($pattern === []) {
            return $words === [];
        }

        $head = array_shift($pattern);

        if ($head === '#') {
            for ($i = 0; $i <= count($words); $i++) {
                if (self::match($pattern, array_slice($words, $i))) {
                    return true;
                }
            }

            return false;
        }

        if ($words === []) {
            return false;
        }

        $word = array_shift($words);

        return ($head === '*' || $head === $word) && self::match($pattern, $words);
    }

    /**
     * @param  array<int, string>  $bindings
     */
    public static function matchesAny(array $bindings, string $routingKey): bool
    {
        foreach ($bindings as $binding) {
            if (self::matches($binding, $routingKey)) {
                return true;
            }
        }

        return false;
    }
}
