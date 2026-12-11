<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace BackOfficeDefaultTwigBundle\DTO\Navigation;

/**
 * The pages a menu entry stands for. The answer is a score, not a yes: when two entries match the
 * same page (/admin/orders is also the start of /admin/orders/picking-slip), the longest, most
 * specific match is the page the administrator is on.
 */
final readonly class NavigationMatch
{
    private const EXACT_BONUS = 100_000;

    private const QUERY_BONUS = 1_000_000;

    /**
     * @param list<string>          $exactPaths   paths that match whole
     * @param list<string>          $pathPrefixes paths that match from their start
     * @param string|null           $pathPattern  a regular expression (with delimiters) the path must satisfy
     * @param array<string, string> $query        query parameters the page must carry with these values
     */
    public function __construct(
        public array $exactPaths = [],
        public array $pathPrefixes = [],
        public ?string $pathPattern = null,
        public array $query = [],
    ) {
    }

    /**
     * @param array<string, mixed> $query
     */
    public function score(string $path, array $query = []): int
    {
        foreach ($this->query as $name => $value) {
            $given = $query[$name] ?? null;

            if (!\is_scalar($given) || (string) $given !== $value) {
                return 0;
            }
        }

        $score = $this->pathScore($path);

        return 0 === $score || [] === $this->query ? $score : $score + self::QUERY_BONUS;
    }

    private function pathScore(string $path): int
    {
        if (\in_array($path, $this->exactPaths, true)) {
            return self::EXACT_BONUS + \strlen($path);
        }

        $best = 0;
        foreach ($this->pathPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $best = max($best, \strlen($prefix));
            }
        }

        if (null !== $this->pathPattern && 1 === preg_match($this->pathPattern, $path)) {
            $best = max($best, \strlen($path));
        }

        return $best;
    }
}
