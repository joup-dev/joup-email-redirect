<?php

/**
 * Joup Email Redirect
 *
 * Register MailDirector UI entry points through the configured host.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect;

use JOUP\EmailRedirect\Events\Events;
use JOUP\EmailRedirect\WP\WpUI;

abstract class UI {

    private Events $events;

    protected function __construct(Events $events) {
        $this->events = $events;
    }

    final public function events(): Events {
        return $this->events;
    }

    public static function create(): self {
        if ((\defined('JOUP_EMAIL_REDIRECT_PLATFORM') ? \constant('JOUP_EMAIL_REDIRECT_PLATFORM') : 'wp') !== 'wp') {
            throw new \RuntimeException('Unsupported JOUP_EMAIL_REDIRECT_PLATFORM for MailDirector UI.');
        }
        return new WpUI(Events::create());
    }

    /** Add a settings page for administrators. */
    abstract public function createSettingsMenu(string $title, string $slug, callable $render): void;
}
