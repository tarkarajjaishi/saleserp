<?php

namespace App\Services\Addons;

use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Installs the SalePro SaaS add-on package into a standalone SalePro install.
 *
 * The package is a ZIP whose root mirrors the application tree, plus an
 * `addon.json` manifest:
 *
 *   {
 *     "format": 1,
 *     "product": "salepro-saas-addon",
 *     "version": "6.3.2",
 *     "requires_core": "6.3.2",
 *     "minimum_php": "8.3.0",
 *     "files": { "app/Providers/TenancyServiceProvider.php": "<sha256>", ... },
 *     "retire": [ "database/migrations/2018_..._create_users_table.php", ... ]
 *   }
 *
 * Every ZIP entry must be listed in `files` with its SHA-256, and every listed
 * file must be present. `retire` names core files that the SaaS layout does
 * not use; they are moved into the backup, never deleted.
 *
 * Nothing in the application changes until the whole package has been
 * validated and staged. Every file that is overwritten or retired is copied to
 * a private backup first, and any failure while applying restores the
 * previous tree. The installer never touches .env, storage/, bootstrap/cache
 * contents (other than clearing the framework manifests afterwards) or uploads.
 */
class SaasAddonInstaller
{
    public const PRODUCT = 'salepro-saas-addon';
    public const MANIFEST = 'addon.json';
    public const FORMAT = 1;

    private const MAX_ENTRIES = 60000;
    private const MAX_UNCOMPRESSED_BYTES = 1073741824; // 1 GiB

    /** Package paths may never write into these (case-insensitive prefixes or exact names). */
    private const PROTECTED_PREFIXES = [
        'storage/', 'bootstrap/cache/', 'public/uploads/', 'public/tenants/', 'public/storage/',
        '.git/', 'node_modules/', 'Modules/Tailoring/',
    ];
    private const PROTECTED_NAMES = ['.env', '.htaccess', 'public/.htaccess', 'modules_statuses.json'];

    /** Framework manifests that must be rebuilt for new packages and providers. */
    private const FRAMEWORK_CACHES = ['packages.php', 'services.php', 'config.php', 'events.php', 'routes-v7.php'];

    private string $basePath;
    private string $workRoot;

    public function __construct(?string $basePath = null, ?string $workRoot = null)
    {
        $this->basePath = rtrim($basePath ?? base_path(), '\\/');
        $this->workRoot = rtrim($workRoot ?? storage_path('app/addon-installations'), '\\/');
    }

    /**
     * Validate a package without changing anything.
     *
     * @return array{version: string, files: array<string, string>, retire: list<string>}
     */
    public function inspect(string $archivePath, string $coreVersion): array
    {
        $zip = $this->open($archivePath);
        try {
            return $this->validate($zip, $coreVersion);
        } finally {
            $zip->close();
        }
    }

    /**
     * Validate, stage and apply the package.
     *
     * @return array{version: string, installation: string, written: int, retired: int}
     */
    public function install(string $archivePath, string $coreVersion): array
    {
        $this->ensureDirectory($this->workRoot);
        $lock = fopen($this->workRoot . DIRECTORY_SEPARATOR . 'install.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new AddonPackageException(__('Another add-on installation is already running.'));
        }

        $id = date('Ymd-His') . '-' . Str::lower(Str::random(8));
        $installation = $this->workRoot . DIRECTORY_SEPARATOR . $id;
        $staging = $installation . DIRECTORY_SEPARATOR . 'staging';
        $backup = $installation . DIRECTORY_SEPARATOR . 'backup';

        try {
            $zip = $this->open($archivePath);
            try {
                $manifest = $this->validate($zip, $coreVersion);
                $this->ensureDirectory($staging);
                $this->stage($zip, $manifest['files'], $staging);
            } finally {
                $zip->close();
            }

            $journal = $this->apply($manifest, $staging, $backup, $installation);
            $this->clearFrameworkCaches();
            $this->deleteDirectory($staging);

            $this->writeJson($installation . DIRECTORY_SEPARATOR . 'result.json', [
                'status' => 'installed',
                'product' => self::PRODUCT,
                'version' => $manifest['version'],
                'core_version' => $coreVersion,
                'finished_at' => date(DATE_ATOM),
                'written' => count($journal['created']) + count($journal['replaced']),
                'retired' => count($journal['retired']),
            ]);

            return [
                'version' => $manifest['version'],
                'installation' => $id,
                'written' => count($journal['created']) + count($journal['replaced']),
                'retired' => count($journal['retired']),
            ];
        } catch (Throwable $e) {
            if (is_dir($staging)) {
                $this->deleteDirectory($staging);
            }
            if ($e instanceof AddonPackageException) {
                throw $e;
            }
            report($e);
            throw new AddonPackageException(__('The add-on could not be installed: :reason', ['reason' => $e->getMessage()]), 0, $e);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function open(string $archivePath): ZipArchive
    {
        if (!is_file($archivePath) || !is_readable($archivePath)) {
            throw new AddonPackageException(__('The add-on package file could not be read.'));
        }
        $zip = new ZipArchive();
        if ($zip->open($archivePath, ZipArchive::CHECKCONS) !== true) {
            throw new AddonPackageException(__('The add-on package is not a valid ZIP file.'));
        }

        return $zip;
    }

    /**
     * @return array{version: string, files: array<string, string>, retire: list<string>}
     */
    private function validate(ZipArchive $zip, string $coreVersion): array
    {
        if ($zip->numFiles < 2 || $zip->numFiles > self::MAX_ENTRIES) {
            throw new AddonPackageException(__('The add-on package has an invalid number of files.'));
        }

        $entries = [];
        $seen = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = is_array($stat) ? (string) ($stat['name'] ?? '') : '';
            if (str_ends_with($name, '/')) {
                $this->assertSafePath(rtrim($name, '/'));
                continue; // Directories are created as needed.
            }
            $path = $this->assertSafePath($name);
            if ($this->isSymlink($zip, $i)) {
                throw new AddonPackageException(__('The add-on package contains a link, which is not allowed: :path', ['path' => $path]));
            }
            $key = strtolower($path);
            if (isset($seen[$key])) {
                throw new AddonPackageException(__('The add-on package lists the same file twice: :path', ['path' => $path]));
            }
            $seen[$key] = true;
            $total += (int) ($stat['size'] ?? 0);
            if ($total > self::MAX_UNCOMPRESSED_BYTES) {
                throw new AddonPackageException(__('The add-on package is too large.'));
            }
            $entries[$path] = $i;
        }

        if (!isset($entries[self::MANIFEST])) {
            throw new AddonPackageException(__('This is not a SalePro SaaS add-on package (addon.json is missing).'));
        }
        $raw = $zip->getFromIndex($entries[self::MANIFEST]);
        $manifest = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($manifest)) {
            throw new AddonPackageException(__('The add-on manifest (addon.json) is not valid JSON.'));
        }

        if (($manifest['format'] ?? null) !== self::FORMAT || ($manifest['product'] ?? null) !== self::PRODUCT) {
            throw new AddonPackageException(__('This package is not the SalePro SaaS add-on.'));
        }
        $version = (string) ($manifest['version'] ?? '');
        $requires = (string) ($manifest['requires_core'] ?? '');
        if ($requires === '' || $version === '') {
            throw new AddonPackageException(__('The add-on manifest does not say which SalePro version it is for.'));
        }
        if (trim($coreVersion) !== $requires) {
            throw new AddonPackageException(__('This add-on is for SalePro :required, but this installation is SalePro :current. Update SalePro first, or use the add-on for your version.', [
                'required' => $requires,
                'current' => trim($coreVersion) !== '' ? trim($coreVersion) : __('(unknown version)'),
            ]));
        }
        $minimumPhp = (string) ($manifest['minimum_php'] ?? '8.3.0');
        if (version_compare(PHP_VERSION, $minimumPhp, '<')) {
            throw new AddonPackageException(__('The add-on needs PHP :required or newer; this server runs PHP :current.', ['required' => $minimumPhp, 'current' => PHP_VERSION]));
        }

        $files = $manifest['files'] ?? null;
        if (!is_array($files) || $files === []) {
            throw new AddonPackageException(__('The add-on manifest has no file list.'));
        }
        $normalizedFiles = [];
        foreach ($files as $path => $hash) {
            $path = $this->assertSafePath((string) $path);
            if (!is_string($hash) || preg_match('/\A[a-f0-9]{64}\z/', $hash) !== 1) {
                throw new AddonPackageException(__('The add-on manifest has an invalid checksum for :path', ['path' => $path]));
            }
            if ($path === self::MANIFEST) {
                throw new AddonPackageException(__('The add-on manifest may not list itself.'));
            }
            $normalizedFiles[$path] = $hash;
        }

        $packaged = array_diff(array_keys($entries), [self::MANIFEST]);
        $unlisted = array_diff($packaged, array_keys($normalizedFiles));
        $missing = array_diff(array_keys($normalizedFiles), $packaged);
        if ($unlisted !== []) {
            throw new AddonPackageException(__('The add-on package contains files that its manifest does not list, for example :path', ['path' => reset($unlisted)]));
        }
        if ($missing !== []) {
            throw new AddonPackageException(__('The add-on package is incomplete; for example :path is missing.', ['path' => reset($missing)]));
        }

        $retire = [];
        foreach ((array) ($manifest['retire'] ?? []) as $path) {
            $path = $this->assertSafePath((string) $path);
            if (isset($normalizedFiles[$path])) {
                throw new AddonPackageException(__('The add-on manifest both installs and retires :path', ['path' => $path]));
            }
            $retire[] = $path;
        }

        return ['version' => $version, 'files' => $normalizedFiles, 'retire' => array_values(array_unique($retire))];
    }

    /** Extract every file to the staging folder and check its SHA-256. */
    private function stage(ZipArchive $zip, array $files, string $staging): void
    {
        foreach ($files as $path => $expected) {
            $target = $staging . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
            $this->ensureDirectory(dirname($target));
            $input = $zip->getStream($path);
            $output = fopen($target, 'xb');
            if ($input === false || $output === false) {
                throw new AddonPackageException(__('The add-on file :path could not be unpacked.', ['path' => $path]));
            }
            $context = hash_init('sha256');
            while (!feof($input)) {
                $chunk = fread($input, 1048576);
                if ($chunk === false) {
                    break;
                }
                hash_update($context, $chunk);
                fwrite($output, $chunk);
            }
            fclose($input);
            fclose($output);
            if (!hash_equals($expected, hash_final($context))) {
                throw new AddonPackageException(__('The add-on file :path is damaged (checksum mismatch). Download the package again.', ['path' => $path]));
            }
        }
    }

    /**
     * Back up, then write every staged file and retire listed files. Restores
     * the previous tree if anything fails.
     *
     * @return array{created: list<string>, replaced: list<string>, retired: list<string>}
     */
    private function apply(array $manifest, string $staging, string $backup, string $installation): array
    {
        $journal = ['created' => [], 'replaced' => [], 'retired' => [], 'directories' => []];
        $journalPath = $installation . DIRECTORY_SEPARATOR . 'journal.json';

        try {
            foreach ($manifest['files'] as $path => $hash) {
                $target = $this->target($path);
                $this->guardInsideBase($target);
                if (is_link($target) || is_dir($target)) {
                    throw new AddonPackageException(__('Cannot replace :path because it is a folder or a link.', ['path' => $path]));
                }
                if (is_file($target)) {
                    if (hash_file('sha256', $target) === $hash) {
                        continue; // Already identical.
                    }
                    $this->copyFile($target, $backup . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path));
                    $journal['replaced'][] = $path;
                } else {
                    $journal['directories'] = array_merge($journal['directories'], $this->ensureDirectoryTracked(dirname($target)));
                    $journal['created'][] = $path;
                }
                $this->writeJson($journalPath, $journal);
                $this->replaceFile($staging . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path), $target);
            }

            foreach ($manifest['retire'] as $path) {
                $target = $this->target($path);
                $this->guardInsideBase($target);
                if (!is_file($target) || is_link($target)) {
                    continue;
                }
                $destination = $backup . DIRECTORY_SEPARATOR . 'retired' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
                $this->ensureDirectory(dirname($destination));
                if (!@rename($target, $destination)) {
                    throw new AddonPackageException(__('Could not move :path into the backup.', ['path' => $path]));
                }
                $journal['retired'][] = $path;
                $this->writeJson($journalPath, $journal);
            }
        } catch (Throwable $e) {
            $this->rollback($journal, $backup);
            $journal['status'] = 'rolled_back';
            $journal['error'] = $e->getMessage();
            $this->writeJson($journalPath, $journal);
            if ($e instanceof AddonPackageException) {
                throw new AddonPackageException(__('The add-on installation failed and all changes were undone: :reason', ['reason' => $e->getMessage()]), 0, $e);
            }
            throw new AddonPackageException(__('The add-on installation failed and all changes were undone: :reason', ['reason' => $e->getMessage()]), 0, $e);
        }

        $journal['status'] = 'applied';
        $this->writeJson($journalPath, $journal);

        return $journal;
    }

    private function rollback(array $journal, string $backup): void
    {
        foreach (array_reverse($journal['retired']) as $path) {
            $source = $backup . DIRECTORY_SEPARATOR . 'retired' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
            if (is_file($source)) {
                $this->ensureDirectory(dirname($this->target($path)));
                @rename($source, $this->target($path));
            }
        }
        foreach (array_reverse($journal['replaced']) as $path) {
            $source = $backup . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
            if (is_file($source)) {
                $this->replaceFile($source, $this->target($path), true);
            }
        }
        foreach (array_reverse($journal['created']) as $path) {
            $target = $this->target($path);
            if (is_file($target)) {
                @unlink($target);
            }
        }
        foreach (array_reverse($journal['directories']) as $directory) {
            if (is_dir($directory) && count(scandir($directory) ?: []) === 2) {
                @rmdir($directory);
            }
        }
    }

    private function clearFrameworkCaches(): void
    {
        foreach (self::FRAMEWORK_CACHES as $file) {
            $path = $this->basePath . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . $file;
            if (is_file($path)) {
                @unlink($path);
            }
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private function assertSafePath(string $name): string
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\') || str_starts_with($name, '/')
            || preg_match('/\A[a-zA-Z]:/', $name) || preg_match('/[\x00-\x1F:*?"<>|]/', $name)) {
            throw new AddonPackageException(__('The add-on package contains an unsafe path: :path', ['path' => $name]));
        }
        foreach (explode('/', $name) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || preg_match('/[ .]\z/', $segment)
                || preg_match('/\A(con|prn|aux|nul|com[1-9]|lpt[1-9])(\..*)?\z/i', $segment)) {
                throw new AddonPackageException(__('The add-on package contains an unsafe path: :path', ['path' => $name]));
            }
        }
        $lower = strtolower($name);
        foreach (self::PROTECTED_PREFIXES as $prefix) {
            if (str_starts_with($lower, strtolower($prefix)) || $lower === rtrim(strtolower($prefix), '/')) {
                throw new AddonPackageException(__('The add-on package may not change :path', ['path' => $name]));
            }
        }
        foreach (self::PROTECTED_NAMES as $protected) {
            if ($lower === strtolower($protected)) {
                throw new AddonPackageException(__('The add-on package may not change :path', ['path' => $name]));
            }
        }

        return $name;
    }

    private function isSymlink(ZipArchive $zip, int $index): bool
    {
        if (!$zip->getExternalAttributesIndex($index, $opsys, $attributes)) {
            return false;
        }

        return $opsys === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000;
    }

    private function target(string $path): string
    {
        return $this->basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    }

    /** Refuse targets whose existing parent folders resolve outside the application. */
    private function guardInsideBase(string $target): void
    {
        $base = realpath($this->basePath);
        $probe = dirname($target);
        while (!file_exists($probe) && dirname($probe) !== $probe) {
            $probe = dirname($probe);
        }
        $resolved = realpath($probe);
        if ($base === false || $resolved === false) {
            throw new AddonPackageException(__('The application folder could not be resolved.'));
        }
        $base = rtrim($base, '\\/') . DIRECTORY_SEPARATOR;
        if (rtrim($resolved, '\\/') . DIRECTORY_SEPARATOR !== $base && !str_starts_with($resolved . DIRECTORY_SEPARATOR, $base)) {
            throw new AddonPackageException(__('Refusing to write outside the application folder.'));
        }
    }

    private function replaceFile(string $source, string $target, bool $quiet = false): void
    {
        $temporary = $target . '.addon-' . Str::lower(Str::random(6)) . '.tmp';
        if (!@copy($source, $temporary)) {
            if ($quiet) {
                return;
            }
            throw new AddonPackageException(__('Could not write :path. Check that the application folder is writable.', ['path' => $this->relative($target)]));
        }
        if (!@rename($temporary, $target)) {
            @unlink($target);
            if (!@rename($temporary, $target)) {
                @unlink($temporary);
                if ($quiet) {
                    return;
                }
                throw new AddonPackageException(__('Could not write :path. Check that the application folder is writable.', ['path' => $this->relative($target)]));
            }
        }
    }

    private function copyFile(string $source, string $destination): void
    {
        $this->ensureDirectory(dirname($destination));
        if (!@copy($source, $destination)) {
            throw new AddonPackageException(__('Could not back up :path.', ['path' => $this->relative($source)]));
        }
    }

    /** @return list<string> directories that were created, outermost first */
    private function ensureDirectoryTracked(string $directory): array
    {
        $missing = [];
        $probe = $directory;
        while (!is_dir($probe) && dirname($probe) !== $probe) {
            $missing[] = $probe;
            $probe = dirname($probe);
        }
        $this->ensureDirectory($directory);

        return array_reverse($missing);
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new AddonPackageException(__('Could not create the folder :path. Check folder permissions.', ['path' => $this->relative($directory)]));
        }
    }

    private function deleteDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($directory);
    }

    private function writeJson(string $path, array $data): void
    {
        $this->ensureDirectory(dirname($path));
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    private function relative(string $path): string
    {
        $prefix = $this->basePath . DIRECTORY_SEPARATOR;

        return str_starts_with($path, $prefix) ? str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($prefix))) : $path;
    }
}
