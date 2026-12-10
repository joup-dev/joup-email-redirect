<?php

/**
 * Joup MailDirector
 *
 * Define the lock for the entire package operation.
 *
 * File: InstallLock.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\EmailRedirect\Installer\Package;

use JOUP\EmailRedirect\WP\Installer\Package\WpInstallLock;

abstract class InstallLock {

    public static function create(): self {
        if ((\defined('JOUP_EMAIL_REDIRECT_PLATFORM') ? \constant('JOUP_EMAIL_REDIRECT_PLATFORM') : 'wp') === 'wp') {
            return new WpInstallLock();
        }

        throw new \RuntimeException('Unsupported JOUP_EMAIL_REDIRECT_PLATFORM for the MailDirector package lock.');
    }

    /** Run package work under the platform lock with fresh version reads. */
    abstract public function run(callable $operation): void;
}
