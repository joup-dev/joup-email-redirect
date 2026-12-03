<?php

/**
 * Joup Email Redirect
 *
 * Create and initialize the configuration UI for the configured host platform.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Ui\Flow\Configuration;

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\Ui\Flow\Configuration\Adapter\Settings\Wp\WpEmailRedirectSettingsAdapter;

/** Select and register the settings UI adapter for the configured host platform. */
abstract class EmailRedirectConfiguration {

    /**
     * Create and register the complete configuration UI for the host platform.
     *
     * @param EmailRedirectSettings $settings Saved configuration.
     * @return self Platform-specific settings adapter.
     * @throws \RuntimeException When JOUP_EMAIL_REDIRECT_PLATFORM is missing or unsupported.
     */
    public static function create(EmailRedirectSettings $settings): self {
        if (!\defined('JOUP_EMAIL_REDIRECT_PLATFORM')) {
            throw new \RuntimeException('JOUP_EMAIL_REDIRECT_PLATFORM must be defined before creating the settings adapter.');
        }
        $adapter = match (\constant('JOUP_EMAIL_REDIRECT_PLATFORM')) {
            'wp' => new WpEmailRedirectSettingsAdapter($settings),
            default => throw new \RuntimeException('Unsupported JOUP_EMAIL_REDIRECT_PLATFORM for Joup MailDirector settings.'),
        };
        $adapter->register();
        return $adapter;
    }

    /** Register settings transport and page entry points with the host framework. */
    abstract protected function register(): void;
}
