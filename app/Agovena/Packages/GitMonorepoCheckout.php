<?php

declare(strict_types=1);

namespace App\Agovena\Packages;

use App\Enums\PackageLockBasis;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use ZipArchive;

final class GitMonorepoCheckout implements MonorepoCheckout
{
    /** @var array<string, true> */
    private array $refreshed = [];

    public function __construct(
        private readonly MonorepoPackageMap $packageMap,
        private readonly ZipPackageExtractor $zipExtractor,
    ) {}

    public function resolve(string $repositoryUrl, string $ref, string $subdirectory, bool $refresh = true): string
    {
        $subdirectory = $this->packageMap->assertSubdirectory($subdirectory);
        $checkoutRoot = $this->checkoutRoot($repositoryUrl, $ref);
        $this->ensureCheckout($checkoutRoot, $repositoryUrl, $ref, $refresh);
        $this->verifyResolvedRef($checkoutRoot, $ref);

        $sourceRoot = $this->sourceRoot($checkoutRoot);
        $packagePath = $sourceRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subdirectory);
        $resolved = realpath($packagePath);
        if ($resolved === false || ! is_dir($resolved)) {
            throw ValidationException::withMessages([
                'package' => __('admin.packages.monorepo_subdirectory_missing', ['path' => $subdirectory]),
            ]);
        }

        $root = realpath($sourceRoot);
        if ($root === false || ! str_starts_with($resolved, $root.DIRECTORY_SEPARATOR)) {
            throw ValidationException::withMessages([
                'package' => __('admin.packages.monorepo_invalid_subdirectory'),
            ]);
        }

        return $resolved;
    }

    public function resolvedRef(string $repositoryUrl, string $ref): ResolvedMonorepoRef
    {
        $checkoutRoot = $this->checkoutRoot($repositoryUrl, $ref);
        if (is_file($checkoutRoot.DIRECTORY_SEPARATOR.'.agovena-archive-root')) {
            $kind = trim((string) @file_get_contents($checkoutRoot.DIRECTORY_SEPARATOR.'.agovena-archive-ref-kind'));
            $commit = strtolower(trim((string) @file_get_contents($checkoutRoot.DIRECTORY_SEPARATOR.'.agovena-archive-commit')));

            return new ResolvedMonorepoRef(
                match (true) {
                    $this->isImmutableCommit($ref) => PackageLockBasis::Commit,
                    $kind === 'tag' => PackageLockBasis::Tag,
                    default => PackageLockBasis::Branch,
                },
                $this->isImmutableCommit($commit) ? $commit : null,
            );
        }

        $head = $this->output(['rev-parse', 'HEAD'], $checkoutRoot);
        if ($head === null || ! $this->isImmutableCommit($head)) {
            throw ValidationException::withMessages([
                'package' => __('admin.packages.monorepo_checkout_failed', [
                    'error' => 'The package checkout has no readable commit.',
                ]),
            ]);
        }
        $head = strtolower($head);

        if ($this->isImmutableCommit($ref)) {
            return new ResolvedMonorepoRef(PackageLockBasis::Commit, $head);
        }

        $tagCommit = $this->output(['rev-parse', '--verify', '--quiet', 'refs/tags/'.trim($ref).'^{commit}'], $checkoutRoot);
        if ($tagCommit === null) {
            return new ResolvedMonorepoRef(PackageLockBasis::Branch, $head);
        }
        if (! hash_equals($head, strtolower($tagCommit))) {
            throw ValidationException::withMessages([
                'package' => __('admin.packages.integrity.tag_mismatch', [
                    'ref' => trim($ref),
                    'tag' => substr(strtolower($tagCommit), 0, 12),
                    'commit' => substr($head, 0, 12),
                ]),
            ]);
        }

        return new ResolvedMonorepoRef(PackageLockBasis::Tag, $head);
    }

    /**
     * One cached checkout per repository and ref, so a cached older ref never answers for another ref
     * (for example after a Core upgrade changes the default package ref).
     */
    private function checkoutRoot(string $repositoryUrl, string $ref): string
    {
        return storage_path('app/packages/monorepo-cache/'.hash('sha256', $repositoryUrl."\n".trim($ref)));
    }

    private function ensureCheckout(string $checkoutRoot, string $repositoryUrl, string $ref, bool $refresh): void
    {
        File::ensureDirectoryExists(dirname($checkoutRoot));

        $cacheKey = $checkoutRoot.'|'.$ref;
        if (! $refresh && is_dir($checkoutRoot.DIRECTORY_SEPARATOR.'.git')) {
            return;
        }
        if ($refresh && isset($this->refreshed[$cacheKey])) {
            return;
        }

        $gitDir = $checkoutRoot.DIRECTORY_SEPARATOR.'.git';
        if (is_dir($gitDir) && ! $this->originMatches($checkoutRoot, $repositoryUrl)) {
            File::deleteDirectory($checkoutRoot);
        }

        if (! is_dir($checkoutRoot.DIRECTORY_SEPARATOR.'.git')
            && ! is_file($checkoutRoot.DIRECTORY_SEPARATOR.'.agovena-archive-root')
        ) {
            if (is_dir($checkoutRoot)) {
                File::deleteDirectory($checkoutRoot);
            }

            try {
                $arguments = ['clone', '--depth', '1'];
                if (! $this->isImmutableCommit($ref)) {
                    $arguments[] = '--branch';
                    $arguments[] = $ref;
                }
                $arguments[] = $repositoryUrl;
                $arguments[] = $checkoutRoot;
                $this->run($arguments, dirname($checkoutRoot));

                if ($this->isImmutableCommit($ref)) {
                    $this->run(['fetch', '--depth', '1', 'origin', $ref], $checkoutRoot);
                    $this->run(['checkout', '--force', 'FETCH_HEAD'], $checkoutRoot);
                }
            } catch (\Throwable $gitException) {
                $this->installArchiveCheckout($checkoutRoot, $repositoryUrl, $ref, $gitException);
            }

            $this->refreshed[$cacheKey] = true;

            return;
        }

        if (! $refresh) {
            return;
        }

        try {
            $this->run(['fetch', '--tags', '--depth', '1', 'origin', $ref], $checkoutRoot);
            $this->run(['checkout', '--force', $ref], $checkoutRoot);
            $this->run(['reset', '--hard', 'FETCH_HEAD'], $checkoutRoot);
        } catch (\Throwable $gitException) {
            // Git refuses to move a tag it already has. A release tag that points somewhere else now
            // is not taken from the archive either: the lock check would refuse it, so say why here.
            if (str_contains($this->errorText($gitException), 'would clobber existing tag')) {
                throw ValidationException::withMessages([
                    'package' => __('admin.packages.integrity.tag_moved_upstream', ['ref' => trim($ref)]),
                ]);
            }
            File::deleteDirectory($checkoutRoot);
            $this->installArchiveCheckout($checkoutRoot, $repositoryUrl, $ref, $gitException);
        }
        $this->refreshed[$cacheKey] = true;
    }

    private function sourceRoot(string $checkoutRoot): string
    {
        $marker = $checkoutRoot.DIRECTORY_SEPARATOR.'.agovena-archive-root';
        if (! is_file($marker)) {
            return $checkoutRoot;
        }

        $relative = trim((string) file_get_contents($marker));
        $checkout = realpath($checkoutRoot);
        $root = realpath($checkoutRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative));
        if ($relative === ''
            || str_starts_with($relative, DIRECTORY_SEPARATOR)
            || preg_match('#(^|[\\/])\.\.([\\/]|$)#', $relative) === 1
            || $checkout === false
            || $root === false
            || ! is_dir($root)
            || ! str_starts_with($root, $checkout.DIRECTORY_SEPARATOR)
        ) {
            throw ValidationException::withMessages([
                'package' => __('admin.packages.monorepo_checkout_failed', [
                    'error' => 'Downloaded monorepo archive root is invalid.',
                ]),
            ]);
        }

        return $root;
    }

    private function installArchiveCheckout(string $checkoutRoot, string $repositoryUrl, string $ref, \Throwable $gitException): void
    {
        $candidates = $this->archiveUrls($repositoryUrl, $ref);
        if ($candidates === []) {
            throw $gitException;
        }

        File::deleteDirectory($checkoutRoot);
        $archivePath = $checkoutRoot.'.zip';
        File::delete($archivePath);

        try {
            File::ensureDirectoryExists(dirname($checkoutRoot));
            $archive = null;
            $lastError = 'no archive URL answered';
            foreach ($candidates as $candidateKind => $archiveUrl) {
                try {
                    $response = Http::timeout((float) config('agovena.packages.composer_timeout', 180))
                        ->retry(2, 250, throw: false)
                        ->get($archiveUrl);
                } catch (\Throwable $exception) {
                    $lastError = $exception->getMessage();

                    continue;
                }
                if ($response->successful()) {
                    $archive = ['body' => $response->body(), 'kind' => (string) $candidateKind];

                    break;
                }
                $lastError = 'Monorepo archive download returned HTTP '.$response->status().'.';
            }
            if ($archive === null) {
                throw new \RuntimeException($lastError);
            }
            ['body' => $body, 'kind' => $kind] = $archive;

            $maxBytes = max(1, (int) config('agovena.packages.zip_max_compressed_bytes', 50 * 1024 * 1024));
            if (strlen($body) > $maxBytes) {
                throw new \RuntimeException('Monorepo archive exceeds the configured compressed size limit.');
            }

            File::put($archivePath, $body);
            $commit = $this->archiveCommit($archivePath);
            $this->zipExtractor->extractArchiveTo($archivePath, $checkoutRoot);

            $directories = array_values(array_filter(
                File::directories($checkoutRoot),
                static fn (string $path): bool => ! is_link($path),
            ));
            if (count($directories) !== 1) {
                throw new \RuntimeException('Downloaded monorepo archive has an unexpected root layout.');
            }

            $relative = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, substr($directories[0], strlen($checkoutRoot))), DIRECTORY_SEPARATOR);
            File::put($checkoutRoot.DIRECTORY_SEPARATOR.'.agovena-archive-root', $relative);
            File::put($checkoutRoot.DIRECTORY_SEPARATOR.'.agovena-archive-ref', $ref);
            File::put($checkoutRoot.DIRECTORY_SEPARATOR.'.agovena-archive-ref-kind', $kind);
            if ($commit !== null) {
                File::put($checkoutRoot.DIRECTORY_SEPARATOR.'.agovena-archive-commit', $commit);
            }
        } catch (\Throwable $archiveException) {
            File::deleteDirectory($checkoutRoot);
            throw ValidationException::withMessages([
                'package' => __('admin.packages.monorepo_checkout_failed', [
                    'error' => 'Git checkout failed and the HTTPS monorepo archive fallback also failed: '.$archiveException->getMessage(),
                ]),
            ]);
        } finally {
            File::delete($archivePath);
        }
    }

    /**
     * GitHub writes the commit an archive was made from into the ZIP comment, like git archive does.
     */
    private function archiveCommit(string $archivePath): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($archivePath) !== true) {
            return null;
        }

        try {
            $comment = strtolower(trim((string) $zip->getArchiveComment()));
        } finally {
            $zip->close();
        }

        return $this->isImmutableCommit($comment) ? $comment : null;
    }

    /**
     * The archive URLs to try, keyed by what the ref is when that URL answers: a commit, a tag
     * (tried first for a release-style ref) or a branch.
     *
     * @return array<string, string>
     */
    private function archiveUrls(string $repositoryUrl, string $ref): array
    {
        $parts = parse_url($repositoryUrl);
        if (strtolower((string) ($parts['host'] ?? '')) !== 'github.com') {
            return [];
        }

        $segments = array_values(array_filter(explode('/', trim((string) ($parts['path'] ?? ''), '/'))));
        if (count($segments) !== 2) {
            return [];
        }

        $repository = preg_replace('/\.git\z/i', '', $segments[1]);
        if (! is_string($repository) || $repository === '') {
            return [];
        }

        $base = "https://codeload.github.com/{$segments[0]}/{$repository}/zip/";
        $encodedRef = str_replace('%2F', '/', rawurlencode(trim($ref)));
        if ($this->isImmutableCommit($ref)) {
            return ['commit' => $base.$encodedRef];
        }

        $tag = $base.'refs/tags/'.$encodedRef;
        $branch = $base.'refs/heads/'.$encodedRef;

        return MonorepoDefaultRef::looksLikeReleaseTag($ref)
            ? ['tag' => $tag, 'branch' => $branch]
            : ['branch' => $branch, 'tag' => $tag];
    }

    private function originMatches(string $checkoutRoot, string $repositoryUrl): bool
    {
        $process = new Process(['git', '-c', 'core.longpaths=true', 'remote', 'get-url', 'origin'], $checkoutRoot, timeout: 30.0);
        $process->run();
        if (! $process->isSuccessful()) {
            return false;
        }

        return $this->normalizeRemoteUrl(trim($process->getOutput())) === $this->normalizeRemoteUrl($repositoryUrl);
    }

    private function verifyResolvedRef(string $checkoutRoot, string $requestedRef): void
    {
        if (! $this->isImmutableCommit($requestedRef)) {
            return;
        }

        $archiveRef = $checkoutRoot.DIRECTORY_SEPARATOR.'.agovena-archive-ref';
        if (is_file($archiveRef)) {
            $resolved = trim((string) file_get_contents($archiveRef));
            if (! hash_equals(strtolower(trim($requestedRef)), strtolower($resolved))) {
                throw ValidationException::withMessages([
                    'package' => __('admin.packages.monorepo_checkout_failed', [
                        'error' => 'Downloaded package archive did not match the requested immutable ref.',
                    ]),
                ]);
            }

            return;
        }

        $process = new Process(['git', '-c', 'core.longpaths=true', 'rev-parse', 'HEAD'], $checkoutRoot, timeout: 30.0);
        $process->run();
        $resolved = trim($process->getOutput());
        if (! $process->isSuccessful() || ! hash_equals(strtolower(trim($requestedRef)), strtolower($resolved))) {
            throw ValidationException::withMessages([
                'package' => __('admin.packages.monorepo_checkout_failed', [
                    'error' => 'Checked-out package commit did not match the requested immutable ref.',
                ]),
            ]);
        }
    }

    private function normalizeRemoteUrl(string $url): string
    {
        $url = strtolower(rtrim($url));
        if (str_ends_with($url, '.git')) {
            $url = substr($url, 0, -4);
        }

        return $url;
    }

    /**
     * @param  list<string>  $arguments
     */
    private function output(array $arguments, string $workingDir): ?string
    {
        if (! is_dir($workingDir)) {
            return null;
        }

        $process = new Process(array_merge(['git', '-c', 'core.longpaths=true'], $arguments), $workingDir, timeout: 30.0);
        $process->run();
        $output = trim($process->getOutput());

        return $process->isSuccessful() && $output !== '' ? $output : null;
    }

    private function errorText(\Throwable $exception): string
    {
        $text = $exception->getMessage();
        if ($exception instanceof ValidationException) {
            $text .= ' '.implode(' ', array_map('strval', array_merge(...array_values($exception->errors()))));
        }

        return $text;
    }

    private function isImmutableCommit(string $ref): bool
    {
        return preg_match('/\A[0-9a-f]{40}\z/i', trim($ref)) === 1;
    }

    /**
     * @param  list<string>  $arguments
     */
    private function run(array $arguments, string $workingDir): void
    {
        $command = array_merge(['git', '-c', 'core.longpaths=true'], $arguments);
        $process = new Process($command, $workingDir, timeout: (float) config('agovena.packages.composer_timeout', 180));
        $process->run();

        if (! $process->isSuccessful()) {
            throw ValidationException::withMessages([
                'package' => __('admin.packages.monorepo_checkout_failed', [
                    'error' => trim($process->getErrorOutput().' '.$process->getOutput()),
                ]),
            ]);
        }
    }
}
