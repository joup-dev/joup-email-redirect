<?php

/**
 * Joup MailDirector
 *
 * Read installed versions from settings.
 *
 * File: Version.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\EmailRedirect\Info;

use JOUP\EmailRedirect\Infrastructure\Persistence\Options\Options;

final class Version {

    public const PLUGIN_OPTION = 'joup_maildirector_installed_plugin_version';
    public const SCHEMA_OPTION = 'joup_mail_director_activity_schema';

    public static function getPluginVersion(): ?string {
        return self::read(self::PLUGIN_OPTION);
    }

    public static function getSchemaVersion(): ?string {
        return self::read(self::SCHEMA_OPTION);
    }

    public static function savePluginVersion(string $version): void {
        self::save(self::PLUGIN_OPTION, $version, 'source package');
    }

    public static function saveSchemaVersion(string $version): void {
        self::save(self::SCHEMA_OPTION, $version, 'schema');
    }

    private static function save(string $option, string $version, string $component): void {
        $options = Options::create();
        if (!$options->set($option, $version) && $options->get($option) !== $version) {
            throw new \RuntimeException("Could not save the installed MailDirector {$component} version.");
        }
    }

    private static function read(string $option): ?string {
        $version = Options::create()->get($option);
        if ($version === null) {
            return null;
        }
        if ($option === self::SCHEMA_OPTION && (\is_int($version)
                || (\is_string($version) && \ctype_digit($version)))) {
            // Earlier releases stored the schema version as an integer.
            return (int) $version === 0 ? null : $version . '.0.0';
        }
        if (!\is_string($version) || !\preg_match('/\A[0-9][0-9A-Za-z.+-]*\z/', $version)) {
            throw new \RuntimeException('Invalid installed MailDirector version in ' . $option . '.');
        }
        return $version;
    }
}
