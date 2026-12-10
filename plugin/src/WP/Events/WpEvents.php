<?php

/**
 * Joup Email Redirect
 *
 * Map MailDirector filters to WordPress hooks.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\WP\Events;

use JOUP\EmailRedirect\Events\Events;

final class WpEvents extends Events {

    public function filter(string $event, callable $callback): void {
        switch ($event) {
            case self::OUTGOING_MAIL:
                \add_filter('wp_mail', $callback, PHP_INT_MAX);
                return;
            case self::MAIL_DELIVERY_DECISION:
                \add_filter('pre_wp_mail', $callback, PHP_INT_MAX, 2);
                return;
        }

        throw new \InvalidArgumentException('Unknown MailDirector filter: ' . $event);
    }

    public function bindAdminForm(string $action, callable $submit): void {
        \add_action('admin_post_' . $action, $submit);
    }
}
