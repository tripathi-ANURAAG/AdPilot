<?php
declare(strict_types=1);

namespace Portal\Config;

use RuntimeException;

final class Env
{
    public static function get(string $key, ?string $fallback = null): string
    {
        $value = getenv($key);
        if ($value === false || $value === '') {
            return $fallback ?? throw new RuntimeException("Missing configuration $key");
        }
        return $value;
    }

    public static function clientId(): int
    {
        return filter_var(self::get('PORTAL_CLIENT_ID', '1'), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]) ?: throw new RuntimeException('Invalid client configuration');
    }

    public static function sample(): string
    {
        $root = dirname(__DIR__, 2);
        return is_file("$root/sample_ads.csv") ? "$root/sample_ads.csv" : "$root/../database/seeds/sample_ads.csv";
    }

    public static function guide(): string
    {
        return dirname(self::sample()) . '/trailmark_us_guidelines.pdf';
    }
}
