<?php

/**
 * Joup MailDirector
 *
 * Install the packaged source tree into the plugin directory.
 *
 * File: SourceInstaller.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\EmailRedirect\Installer\Package\Source;

final class SourceInstaller {

    private string $pluginDirectory;
    private string $sourceDirectory;

    public function __construct(string $pluginDirectory, string $sourceDirectory = __DIR__ . '/CurrentSource') {
        $this->pluginDirectory = $pluginDirectory;
        $this->sourceDirectory = $sourceDirectory;
    }

    public function install(): void {
        $this->copyPackage(false);
    }

    public function update(string $currentVersion, string $targetVersion): void {
        if (!\version_compare($currentVersion, $targetVersion, '<')) {
            throw new \InvalidArgumentException('A source package update requires a newer target version.');
        }
        $this->copyPackage(true);
    }

    private function copyPackage(bool $skipUnchanged): void {
        $destination = \realpath($this->pluginDirectory);
        if ($destination === false || !\is_dir($destination)) {
            throw new \InvalidArgumentException('The source installer requires an existing plugin directory.');
        }
        $this->copyDirectory($this->sourceDirectory, $destination, $skipUnchanged);
    }

    private function copyDirectory(string $source, string $destination, bool $skipUnchanged): void {
        foreach (new \FilesystemIterator($source, \FilesystemIterator::SKIP_DOTS) as $entry) {
            $target = $destination . DIRECTORY_SEPARATOR . $entry->getFilename();
            if ($entry->isLink() || \is_link($target)) {
                throw new \RuntimeException('Cannot install a source package through a symbolic link: ' . $target);
            }

            if ($entry->isDir()) {
                if (!\is_dir($target) && !\mkdir($target) && !\is_dir($target)) {
                    throw new \RuntimeException('Could not create the source package directory: ' . $target);
                }
                $this->copyDirectory($entry->getPathname(), $target, $skipUnchanged);
            } elseif ($entry->isFile()) {
                if (!$skipUnchanged || !self::sameContents($entry->getPathname(), $target)) {
                    $this->copyFile($entry->getPathname(), $target);
                }
            } else {
                throw new \RuntimeException('Unsupported source package entry: ' . $entry->getPathname());
            }
        }
    }

    private static function sameContents(string $source, string $destination): bool {
        if (!\is_file($destination) || !\is_readable($destination)) {
            return false;
        }
        $hash = \hash_file('sha256', $source);
        return $hash !== false && $hash === \hash_file('sha256', $destination);
    }

    private function copyFile(string $source, string $destination): void {
        $permissions = \fileperms(\is_file($destination) ? $destination : $source);
        if ($permissions === false) {
            throw new \RuntimeException('Could not read source package file permissions: ' . $destination);
        }

        $directory = \dirname($destination);
        $temporary = \tempnam($directory, '.joup-package-');
        if ($temporary === false) {
            throw new \RuntimeException('Could not stage source package file: ' . $destination);
        }
        try {
            if (\dirname($temporary) !== $directory || !\copy($source, $temporary)
                    || !\chmod($temporary, $permissions & 0777)
                    || !\rename($temporary, $destination)) {
                throw new \RuntimeException('Could not install source package file: ' . $destination);
            }
        } finally {
            if (\is_file($temporary)) {
                \unlink($temporary);
            }
        }
    }
}
