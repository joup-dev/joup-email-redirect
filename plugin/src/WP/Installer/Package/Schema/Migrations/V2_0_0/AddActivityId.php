<?php

/**
 * Joup Email Redirect
 *
 * Migrate the Activity table to schema 2.0.0.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\WP\Installer\Package\Schema\Migrations\V2_0_0;

final class AddActivityId {

    public static function apply(string $table): void {
        global $wpdb;
        $column = $wpdb->get_var("SHOW COLUMNS FROM `$table` WHERE Field = 'joup_email_director_activity_id'");
        if ($wpdb->last_error !== '') {
            throw new \RuntimeException('Could not inspect the MailDirector Activity schema: ' . $wpdb->last_error);
        }
        if ($column === null && $wpdb->query("ALTER TABLE `$table`
            ADD COLUMN joup_email_director_activity_id char(36) NULL,
            ADD UNIQUE KEY joup_email_director_activity_id (joup_email_director_activity_id)") === false) {
            throw new \RuntimeException('Could not add MailDirector Activity IDs: ' . $wpdb->last_error);
        }
        if ($column !== null) {
            $index = $wpdb->get_var("SHOW INDEX FROM `$table` WHERE Key_name = 'joup_email_director_activity_id'");
            if ($wpdb->last_error !== '' || ($index === null && $wpdb->query("ALTER TABLE `$table`
                ADD UNIQUE KEY joup_email_director_activity_id (joup_email_director_activity_id)") === false)) {
                throw new \RuntimeException('Could not verify the MailDirector Activity ID index: ' . $wpdb->last_error);
            }
        }
    }
}
