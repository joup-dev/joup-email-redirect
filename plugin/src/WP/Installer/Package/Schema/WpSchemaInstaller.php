<?php

/**
 * Joup Email Redirect
 *
 * Install or migrate WordPress Activity storage.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\WP\Installer\Package\Schema;

use JOUP\EmailRedirect\Info\Version;
use JOUP\EmailRedirect\Installer\Package\Schema\SchemaInstaller;
use JOUP\EmailRedirect\WP\Installer\Package\Schema\CurrentSchema\ActivityTable;
use JOUP\EmailRedirect\WP\Installer\Package\Schema\Migrations\V2_0_0\AddActivityId;
use JOUP\EmailRedirect\WP\Mail\Activity\WpEmailActivity;

final class WpSchemaInstaller extends SchemaInstaller {

    public function install(): void {
        global $wpdb;
        $table = $this->table();
        ActivityTable::create($table);
        AddActivityId::apply($table);

        if (Version::getSchemaVersion() === null && $wpdb->query("INSERT IGNORE INTO `$table` (recorded_at, outcome, details, legacy_post_id)
            SELECT post_date_gmt, post_title, post_content, ID
            FROM (
                SELECT ID, post_date_gmt, post_title, post_content FROM `{$wpdb->posts}`
                WHERE post_type = 'joup_mail_activity' AND post_status = 'private'
                  AND post_title IN ('accepted', 'failed', 'blocked')
                ORDER BY ID DESC LIMIT " . WpEmailActivity::LIMIT . "
            ) AS legacy ORDER BY ID ASC") === false) {
            throw new \RuntimeException('Could not import legacy MailDirector Activity: ' . $wpdb->last_error);
        }
    }

    protected function migrations(): array {
        return [
            '1.0.0' => ['target' => '2.0.0', 'apply' => function (): void {
                AddActivityId::apply($this->table());
            }],
        ];
    }

    private function table(): string {
        global $wpdb;
        return $wpdb->prefix . WpEmailActivity::TABLE_SUFFIX;
    }
}
