<?php

/**
 * Joup Email Redirect
 *
 * Create and initialize the mail redirection adapter selected by the host platform.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Infrastructure\Mail\Redirect;

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\Infrastructure\Mail\Redirect\Adapter\Wp\WpEmailRedirect;

/** Provide mail redirect with a fully initialized platform adapter. */
abstract class EmailRedirect {

    /** Create and register the configured platform mail redirect implementation. */
    public static function create(EmailRedirectSettings $settings): self {
        $adapter = match (\defined('JOUP_EMAIL_REDIRECT_PLATFORM') ? \constant('JOUP_EMAIL_REDIRECT_PLATFORM') : null) {
            'wp' => new WpEmailRedirect($settings),
            default => throw new \RuntimeException('Missing or unsupported JOUP_EMAIL_REDIRECT_PLATFORM for mail redirect.'),
        };
        $adapter->register();
        return $adapter;
    }

    /** Register recipient redirect with the host mail transport. */
    abstract protected function register(): void;
}
