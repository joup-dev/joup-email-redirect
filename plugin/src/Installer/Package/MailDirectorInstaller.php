<?php

/**
 * Joup MailDirector
 *
 * Install package source and apply schema changes by version.
 *
 * File: MailDirectorInstaller.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\EmailRedirect\Installer\Package;

use JOUP\EmailRedirect\Info\Version as InstalledVersion;
use JOUP\EmailRedirect\Installer\Package\Info\Version as PackageVersion;
use JOUP\EmailRedirect\Installer\Package\Schema\SchemaInstaller;
use JOUP\EmailRedirect\Installer\Package\Source\SourceInstaller;

final class MailDirectorInstaller {

    private SchemaInstaller $schema;
    private InstallLock $lock;
    private ?SourceInstaller $source;

    public function __construct(?SchemaInstaller $schema = null, ?SourceInstaller $source = null,
            ?InstallLock $lock = null) {
        $this->source = $source;
        $this->schema = $schema ?? SchemaInstaller::create();
        $this->lock = $lock ?? InstallLock::create();
    }

    public static function forPluginDirectory(string $directory): self {
        return new self(null, new SourceInstaller($directory));
    }

    public function run(bool $force = false): void {
        if (!$force && InstalledVersion::getSchemaVersion() === PackageVersion::getSchemaVersion()
                && ($this->source === null || InstalledVersion::getPluginVersion() === PackageVersion::getPluginVersion())) {
            return;
        }

        $this->lock->run(function () use ($force): void {
            $installedSchema = InstalledVersion::getSchemaVersion();
            $targetSchema = PackageVersion::getSchemaVersion();
            $schemaCurrent = self::isCurrent($installedSchema, $targetSchema, 'schema');

            $installedSource = $this->source === null ? null : InstalledVersion::getPluginVersion();
            $targetSource = PackageVersion::getPluginVersion();
            $sourceCurrent = $this->source === null || self::isCurrent($installedSource, $targetSource, 'source package');

            if ($force || !$schemaCurrent) {
                if ($force || $installedSchema === null) {
                    $this->schema->install();
                } else {
                    $this->schema->update($installedSchema, $targetSchema);
                }
                InstalledVersion::saveSchemaVersion($targetSchema);
            }
            if ($this->source !== null && ($force || !$sourceCurrent)) {
                if ($force || $installedSource === null) {
                    $this->source->install();
                } else {
                    $this->source->update($installedSource, $targetSource);
                }
                InstalledVersion::savePluginVersion($targetSource);
            }
        });
    }

    private static function isCurrent(?string $installed, string $target, string $component): bool {
        $comparison = $installed === null ? -1 : \version_compare($installed, $target);
        if ($comparison > 0) {
            throw new \RuntimeException("Installed MailDirector {$component} {$installed} is newer than package {$component} {$target}.");
        }
        return $comparison === 0;
    }
}
