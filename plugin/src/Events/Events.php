<?php

/**
 * Joup Email Redirect
 *
 * Bind MailDirector filters through the configured host.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Events;

use JOUP\EmailRedirect\WP\Events\WpEvents;

abstract class Events {

    public const OUTGOING_MAIL = 'outgoing_mail';
    public const MAIL_DELIVERY_DECISION = 'mail_delivery_decision';

    public static function create(): self {
        if ((\defined('JOUP_EMAIL_REDIRECT_PLATFORM') ? \constant('JOUP_EMAIL_REDIRECT_PLATFORM') : 'wp') !== 'wp') {
            throw new \RuntimeException('Unsupported JOUP_EMAIL_REDIRECT_PLATFORM for MailDirector events.');
        }
        return new WpEvents();
    }

    /**
     * OUTGOING_MAIL passes the mail array and returns the filtered mail array.
     * MAIL_DELIVERY_DECISION passes the nullable delivery decision and filtered mail.
     * It returns null to defer to transport or a boolean to short-circuit it.
     */
    abstract public function filter(string $event, callable $callback): void;

    /** Register an administrator form handler. The handler authorizes the submission. */
    abstract public function bindAdminForm(string $action, callable $submit): void;
}
