<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a package lock was recorded from, and so how far its origin is verified.
 */
enum PackageLockBasis: string
{
    /** A release tag of the package repository, resolved to the commit it points at. */
    case Tag = 'tag';
    /** A branch of the package repository: the files can change between installs. For development only. */
    case Branch = 'branch';
    /** A commit SHA of the package repository. */
    case Commit = 'commit';
    /** A local directory (AGOVENA_OPTIONAL_PACKAGES_PATH or a path source): no repository ref. */
    case LocalPath = 'local';
    /** A ZIP uploaded in Admin: Agovena cannot tell where it came from. */
    case Upload = 'upload';
    /** A Composer or VCS package: Composer resolved it, Agovena did not compare it with a source. */
    case Composer = 'composer';
    /** Recorded from the files that were installed when the lock was built, not from a source. */
    case Adopted = 'adopted';

    /** Whether the lock ties the files to a ref and commit of the package repository. */
    public function verifiesOrigin(): bool
    {
        return in_array($this, [self::Tag, self::Commit, self::Branch], true);
    }
}
