<?php

/**
 * Joup Email Redirect
 *
 * Create the configuration UI for the configured host platform.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Ui\Flow\Configuration;

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\UI;
use JOUP\EmailRedirect\WP\Ui\Flow\Configuration\WpEmailRedirectSettingsUI;

/** Select the settings UI adapter for the configured host platform. */
abstract class EmailRedirectSettingsUI {

    protected const TEST_ACTION = 'joup_maildirector_test';


    /**
     * Create the complete configuration UI for the host platform.
     *
     * @param EmailRedirectSettings $settings Saved configuration.
     * @return self Platform-specific settings adapter.
     * @throws \RuntimeException When JOUP_EMAIL_REDIRECT_PLATFORM is unsupported.
     */
    public static function create(EmailRedirectSettings $settings, EmailRedirectSettingsUIController $controller, UI $ui): self {
        if ((\defined('JOUP_EMAIL_REDIRECT_PLATFORM') ? \constant('JOUP_EMAIL_REDIRECT_PLATFORM') : 'wp') !== 'wp') {
            throw new \RuntimeException('Unsupported JOUP_EMAIL_REDIRECT_PLATFORM for Joup MailDirector settings.');
        }
        return new WpEmailRedirectSettingsUI($settings, $controller, $ui);
    }

    /** Add the configured settings page and connect its controller to the host. */
    final public function addSettingsPage(): void {
        $this->registerSettingsPage();
        $this->bindAdminForm(self::TEST_ACTION, [$this, 'sendTestEmail']);
    }

    abstract protected function registerSettingsPage(): void;

    /** @param callable(array<string,mixed>):array<string,mixed> $callback */
    abstract protected function bindAdminForm(string $action, callable $callback): void;

    /** @return array<string,mixed> Test outcome and recipients after routing. */
    final protected function sendTestEmail(array $input): array {
        $to = \is_string($input['test_to'] ?? null) ? \trim($input['test_to']) : '';
        $subject = \is_string($input['test_subject'] ?? null) ? \trim($input['test_subject']) : '';
        $message = \is_string($input['test_message'] ?? null) ? $input['test_message'] : '';
        if (!EmailRedirectSettings::isValidAddress($to) || $subject === '' || \strpbrk($subject, "\r\n") !== false || \trim($message) === '') {
            return ['status' => 'invalid', 'recipients' => []];
        }

        return $this->deliverTestEmail($to, $subject, $message);
    }

    /** @return array<string,mixed> Test outcome and recipients after routing. */
    abstract protected function deliverTestEmail(string $to, string $subject, string $message): array;
}
