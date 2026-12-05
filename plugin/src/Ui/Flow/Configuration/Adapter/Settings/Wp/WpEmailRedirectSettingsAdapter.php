<?php

/**
 * Joup Email Redirect
 *
 * Register the WordPress settings page, validate submissions, and delegate form rendering.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Ui\Flow\Configuration\Adapter\Settings\Wp;

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\Ui\Flow\Configuration\EmailRedirectConfiguration;
use JOUP\EmailRedirect\Ui\Flow\Configuration\Endpoint\Render\EmailRedirectConfigurationRenderer;

/** Connect the settings page, validation, and saving to WordPress. */
final class WpEmailRedirectSettingsAdapter extends EmailRedirectConfiguration {

    private const GROUP = 'up_email_redirect';

    private const COPIES_GROUP = 'up_email_redirect_global_copies';

    private const CAPABILITY = 'manage_options';

    /** @param EmailRedirectSettings $settings Saved configuration. */
    public function __construct(private EmailRedirectSettings $settings) {
    }

    /** Register WordPress settings and administrator menu hooks. */
    protected function register(): void {
        if (\did_action('admin_menu') > 0) {
            $this->registerAdminPage();
        } else {
            \add_action('admin_menu', [$this, 'registerAdminPage']);
        }
        \add_action('admin_init', [$this, 'registerSettings']);
    }

    /** Add the administrator-only page under Settings. */
    public function registerAdminPage(): void {
        \add_options_page('Joup MailDirector', 'Joup MailDirector', self::CAPABILITY, 'joup-email-redirect', [$this, 'handleRender']);
    }

    /** Register the option and validation callback used by options.php. */
    public function registerSettings(): void {
        \register_setting(self::COPIES_GROUP, EmailRedirectSettings::COPIES_OPTION, [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitizeGlobalCopies'],
        ]);
        \register_setting(self::GROUP, EmailRedirectSettings::OPTION, [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitize'],
        ]);
    }

    /** Validate submissions and translate application errors into WordPress notices. */
    public function sanitize(mixed $input): array {
        try {
            $settings = $this->settings->sanitize($input);
            $resolved = [];
            if ($settings['allowed_roles'] !== []) {
                $roles = \wp_roles()->role_names;
                foreach ($settings['allowed_roles'] as $role) {
                    $slug = \strtolower($role);
                    if (!isset($roles[$slug])) {
                        $matches = \array_keys(\array_filter($roles, static fn(string $label): bool => \strcasecmp($label, $role) === 0));
                        if (\count($matches) !== 1) {
                            throw new \InvalidArgumentException('Select an existing role in Allowed Roles.');
                        }
                        $slug = $matches[0];
                    }
                    $resolved[$slug] = $slug;
                }
            }
            $settings['allowed_roles'] = \array_values($resolved);
            return $settings;
        } catch (\InvalidArgumentException $error) {
            \add_settings_error(EmailRedirectSettings::OPTION, 'invalid', $error->getMessage());
            return $this->settings->get();
        }
    }

    /** Keep the previous copy lists if either submitted list is invalid. */
    public function sanitizeGlobalCopies(mixed $input): array {
        try {
            return $this->settings->sanitizeGlobalCopies($input);
        } catch (\InvalidArgumentException $error) {
            \add_settings_error(EmailRedirectSettings::COPIES_OPTION, 'invalid_copies', $error->getMessage());
            return $this->settings->getGlobalCopies();
        }
    }

    /** Render settings within the standard WordPress admin wrapper. */
    public function handleRender(): void {
        if (!\current_user_can(self::CAPABILITY)) {
            \wp_die('You do not have permission to manage Joup MailDirector.', '', ['response' => 403]);
            return;
        }
        $copies = ($_GET['tab'] ?? '') === 'global-copies';
        \settings_errors($copies ? EmailRedirectSettings::COPIES_OPTION : EmailRedirectSettings::OPTION);
        \ob_start();
        \settings_fields($copies ? self::COPIES_GROUP : self::GROUP);
        $fields = (string) \ob_get_clean();
        $renderer = new EmailRedirectConfigurationRenderer();
        $action = \admin_url('options.php');
        $content = $copies
                ? $renderer->renderGlobalCopies($this->settings->getGlobalCopies(), $action, $fields)
                : $renderer->render($this->settings->get(), $action, $fields, \wp_roles()->role_names);
        $content = $renderer->renderTabs($copies) . $content;
        // WordPress recommends .wrap for standard admin page spacing.
        // Renderer escapes dynamic values; settings_fields() supplies trusted form fields.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<div class="wrap">' . $content . '</div>';
    }
}
