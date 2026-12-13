<?php

declare(strict_types=1);

namespace IndianOpinion\SpendMeter\Tests\Support;

use WpStub;

/**
 * The slice of $wpdb the uninstaller's transient sweep uses. It records
 * every query and applies "DELETE ... LIKE" to the stub's transients, so a
 * test can check what a real options table would keep.
 */
final class TransientWpdb
{
    public string $sitemeta = 'wp_sitemeta';
    /** @var list<string> */
    public array $queries = [];

    public function get_blog_prefix(int $blogId = 0): string // phpcs:ignore PSR1.Methods.CamelCapsMethodName
    {
        return $blogId > 1 ? 'wp_' . $blogId . '_' : 'wp_';
    }

    public function esc_like(string $text): string // phpcs:ignore PSR1.Methods.CamelCapsMethodName
    {
        return addcslashes($text, '_%\\');
    }

    public function prepare(string $query, mixed ...$args): string
    {
        $i = 0;
        return (string) preg_replace_callback('/%s/', static function () use (&$i, $args): string {
            return "'" . addslashes((string) ($args[$i++] ?? '')) . "'";
        }, $query);
    }

    public function query(string $sql): int
    {
        $this->queries[] = $sql;
        preg_match_all("/LIKE '((?:[^'\\\\]|\\\\.)*)'/", $sql, $m);
        $removed = 0;
        foreach ($m[1] as $pattern) {
            $prefix = stripslashes(stripslashes(rtrim($pattern, '%')));
            $map = [
                '_transient_timeout_' => null,
                '_site_transient_timeout_' => null,
                '_transient_' => 't:',
                '_site_transient_' => 's:',
            ];
            foreach ($map as $wpPrefix => $stubPrefix) {
                if (!str_starts_with($prefix, $wpPrefix)) {
                    continue;
                }
                if (null !== $stubPrefix) {
                    $name = $stubPrefix . substr($prefix, strlen($wpPrefix));
                    foreach (array_keys(WpStub::$transients) as $key) {
                        if (str_starts_with($key, $name)) {
                            unset(WpStub::$transients[$key]);
                            $removed++;
                        }
                    }
                }
                break;
            }
        }

        return $removed;
    }
}
