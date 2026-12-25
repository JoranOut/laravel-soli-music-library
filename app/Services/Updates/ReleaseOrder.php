<?php

namespace App\Services\Updates;

/**
 * Decides whether a release holds newer code than the installed one, so the updater
 * never offers a downgrade. Builds compare by build number, stable releases by version.
 */
class ReleaseOrder
{
    private const BUILD = '/^(?:r|nightly\.)(\d+)$/';

    private const STABLE = '/^v(\d+\.\d+\.\d+)$/';

    public function __construct(private ReleaseRepository $releases) {}

    public function isNewer(ReleaseInfo $candidate, ?ReleaseInfo $installed): bool
    {
        if (! $installed || $candidate->tag === $installed->tag) {
            return false;
        }

        $byTag = self::compareTags($candidate->tag, $installed->tag);
        if ($byTag !== null) {
            return $byTag > 0;
        }

        // A stable release and a build cannot be ordered by tag (after a channel switch),
        // so GitHub decides whether the candidate's commit comes after the installed one.
        if (! $candidate->commit || ! $installed->commit) {
            return false;
        }

        return $this->releases->commitIsAhead($installed->commit, $candidate->commit);
    }

    /** Null when the tags are of different kinds. */
    public static function compareTags(string $a, string $b): ?int
    {
        if (preg_match(self::BUILD, $a, $x) && preg_match(self::BUILD, $b, $y)) {
            return (int) $x[1] <=> (int) $y[1];
        }
        if (preg_match(self::STABLE, $a, $x) && preg_match(self::STABLE, $b, $y)) {
            return version_compare($x[1], $y[1]);
        }

        return null;
    }

    public static function isBuild(string $tag): bool
    {
        return (bool) preg_match(self::BUILD, $tag);
    }
}
