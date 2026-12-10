<?php

/**
 * Joup MailDirector
 *
 * Serialize WordPress package installation and refresh installed versions.
 *
 * File: WpInstallLock.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\EmailRedirect\WP\Installer\Package;

use JOUP\EmailRedirect\Info\Version;
use JOUP\EmailRedirect\Installer\Package\InstallLock;

final class WpInstallLock extends InstallLock {

    private const INSTALL_LOCK = 'JOUP_MAILDIRECTOR_INSTALL';

    public function run(callable $operation): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 30)', self::INSTALL_LOCK));
        if ($wpdb->last_error !== '' || (string) $locked !== '1') {
            throw new \RuntimeException('Could not acquire ' . self::INSTALL_LOCK . ': '
                . ($wpdb->last_error ?: 'timed out or unavailable'));
        }
        try {
            \wp_cache_delete(Version::SCHEMA_OPTION, 'options');
            \wp_cache_delete(Version::PLUGIN_OPTION, 'options');
            \wp_cache_delete('notoptions', 'options');
            \wp_cache_delete('alloptions', 'options');
            $operation();
        } finally {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::INSTALL_LOCK));
        }
    }
}
