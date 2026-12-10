<?php

/**
 * Joup MailDirector
 *
 * Define schema operations and validate the migration path.
 *
 * File: SchemaInstaller.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\EmailRedirect\Installer\Package\Schema;

use JOUP\EmailRedirect\WP\Installer\Package\Schema\WpSchemaInstaller;

abstract class SchemaInstaller {

    public static function create(): self {
        if ((\defined('JOUP_EMAIL_REDIRECT_PLATFORM') ? \constant('JOUP_EMAIL_REDIRECT_PLATFORM') : 'wp') === 'wp') {
            return new WpSchemaInstaller();
        }

        throw new \RuntimeException('Unsupported JOUP_EMAIL_REDIRECT_PLATFORM for the MailDirector schema.');
    }

    /** Apply the full schema baseline. */
    abstract public function install(): void;

    /**
     * Apply the registered migrations between two versions.
     * Resolve the whole path before applying any changes.
     */
    final public function update(string $currentVersion, string $targetVersion): void {
        $path = [];
        $migrations = $this->migrations();
        $version = $currentVersion;
        while (\version_compare($version, $targetVersion, '<')) {
            $step = $migrations[$version] ?? null;
            if ($step === null || !\version_compare($step['target'], $version, '>')
                    || \version_compare($step['target'], $targetVersion, '>')) {
                throw new \RuntimeException("No MailDirector schema migration path from {$currentVersion} to {$targetVersion}.");
            }
            $path[] = $step['apply'];
            $version = $step['target'];
        }
        if (!\version_compare($version, $targetVersion, '==')) {
            throw new \RuntimeException("Cannot migrate MailDirector schema from {$currentVersion} to {$targetVersion}.");
        }
        foreach ($path as $apply) {
            $apply();
        }
    }

    /**
     * Map each supported source version to its next migration.
     * Each migration must be safe to retry.
     *
     * @return array<string,array{target:string,apply:callable():void}>
     */
    protected function migrations(): array {
        return [];
    }
}
