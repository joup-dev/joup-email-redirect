<?php

/**
 * Joup MailDirector
 *
 * Declare the versions shipped with this package.
 *
 * File: Version.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\EmailRedirect\Installer\Package\Info;

final class Version {

    public const PLUGIN_VERSION = '27.1.0';
    public const SCHEMA_VERSION = '2.0.0';

    public static function getPluginVersion(): string {
        return self::PLUGIN_VERSION;
    }

    public static function getSchemaVersion(): string {
        return self::SCHEMA_VERSION;
    }
}
