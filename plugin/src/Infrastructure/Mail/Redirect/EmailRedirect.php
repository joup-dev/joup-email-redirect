<?php

/**
 * Joup Email Redirect
 *
 * Select the mail redirection adapter for the host platform.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Infrastructure\Mail\Redirect;

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\WP\Infrastructure\Mail\Redirect\WpEmailRedirect;

/** Handle MailDirector mail filters. */
abstract class EmailRedirect {

    /** Create the configured platform mail redirect implementation. */
    public static function create(EmailRedirectSettings $settings): self {
        if ((\defined('JOUP_EMAIL_REDIRECT_PLATFORM') ? \constant('JOUP_EMAIL_REDIRECT_PLATFORM') : 'wp') !== 'wp') {
            throw new \RuntimeException('Unsupported JOUP_EMAIL_REDIRECT_PLATFORM for mail redirect.');
        }
        return new WpEmailRedirect($settings);
    }

    abstract public function redirect(array $mail): array;

    abstract public function suppress(?bool $result, array $mail): ?bool;
}
