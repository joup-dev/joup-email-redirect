<?php

/**
 * Joup Email Redirect
 *
 * Define the current WordPress Activity table.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\WP\Installer\Package\Schema\CurrentSchema;

final class ActivityTable {

    public static function create(string $table): void {
        global $wpdb;
        $collation = $wpdb->get_charset_collate();
        if ($wpdb->query("CREATE TABLE IF NOT EXISTS `$table` (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            recorded_at datetime NOT NULL,
            outcome varchar(12) NOT NULL,
            details text NOT NULL,
            recipients longtext NULL,
            legacy_post_id bigint unsigned NULL,
            joup_email_director_activity_id char(36) NULL,
            PRIMARY KEY (id),
            KEY outcome_id (outcome, id),
            UNIQUE KEY legacy_post_id (legacy_post_id),
            UNIQUE KEY joup_email_director_activity_id (joup_email_director_activity_id)
        ) $collation") === false) {
            throw new \RuntimeException('Could not create the MailDirector Activity table: ' . $wpdb->last_error);
        }
    }
}
