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
use JOUP\EmailRedirect\Infrastructure\Mail\Activity\Wp\WpEmailActivity;
use JOUP\EmailRedirect\Ui\Flow\Configuration\EmailRedirectConfiguration;
use JOUP\EmailRedirect\Ui\Flow\Configuration\Endpoint\Render\EmailRedirectConfigurationRenderer;

/** Connect the settings page, validation, and saving to WordPress. */
final class WpEmailRedirectSettingsAdapter extends EmailRedirectConfiguration {

    private const GROUP = 'up_email_redirect';

    private const COPIES_GROUP = 'up_email_redirect_global_copies';

    private const TEST_ACTION = 'joup_maildirector_test';

    private const TEST_FIELDS_OPTION = 'joup_maildirector_test_fields';

    private const CAPABILITY = 'manage_options';

    private EmailRedirectSettings $settings;

    /** @param EmailRedirectSettings $settings Saved configuration. */
    public function __construct(EmailRedirectSettings $settings) {
        $this->settings = $settings;
    }

    /** Register WordPress settings and administrator menu hooks. */
    protected function register(): void {
        if (\did_action('admin_menu') > 0) {
            $this->registerAdminPage();
        } else {
            \add_action('admin_menu', [$this, 'registerAdminPage']);
        }
        \add_action('admin_init', [$this, 'registerSettings']);
        \add_action('admin_post_' . self::TEST_ACTION, [$this, 'handleTestEmail']);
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
    public function sanitize($input): array {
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
    public function sanitizeGlobalCopies($input): array {
        try {
            return $this->settings->sanitizeGlobalCopies($input);
        } catch (\InvalidArgumentException $error) {
            \add_settings_error(EmailRedirectSettings::COPIES_OPTION, 'invalid_copies', $error->getMessage());
            return $this->settings->getGlobalCopies();
        }
    }

    /** Submit a test as an administrator and redirect back to a one-time result. */
    public function handleTestEmail(): void {
        if (!\current_user_can(self::CAPABILITY) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            \wp_die('You do not have permission to send a MailDirector test email.', '', ['response' => 403]);
            return;
        }
        \check_admin_referer(self::TEST_ACTION);
        $result = $this->sendTestEmail(\wp_unslash($_POST));
        $token = \wp_generate_uuid4();
        \set_transient($this->testResultKey($token), $result, 300);
        \wp_safe_redirect(\admin_url('options-general.php?page=joup-email-redirect&tab=test-email&test_result=' . $token), 303);
        exit;
    }

    /** @return array{status:string,recipients:list<string>,original_to?:string,original_gets_copy?:bool,activity_id?:string,copied?:bool} The test outcome and recipients after filtering. */
    private function sendTestEmail(array $input): array {
        $to = \is_string($input['test_to'] ?? null) ? \trim($input['test_to']) : '';
        $subject = \is_string($input['test_subject'] ?? null) ? \trim($input['test_subject']) : '';
        $message = \is_string($input['test_message'] ?? null) ? $input['test_message'] : '';
        if (!EmailRedirectSettings::isValidAddress($to) || $subject === '' || \strpbrk($subject, "\r\n") !== false || \trim($message) === '') {
            return ['status' => 'invalid', 'recipients' => []];
        }

        \update_user_option(\get_current_user_id(), self::TEST_FIELDS_OPTION, \wp_slash([
            'to' => $to, 'subject' => $subject, 'message' => $message,
        ]));

        $recipients = [];
        $blocked = false;
        $observed = false;
        $activityId = null;
        $captureId = static function (array $mail) use (&$activityId, $to, $subject, $message): array {
            if ($activityId === null && ($mail['to'] ?? null) === $to
                    && ($mail['subject'] ?? null) === $subject && ($mail['message'] ?? null) === $message) {
                $activityId = WpEmailActivity::attemptId($mail);
            }
            return $mail;
        };
        $observe = static function ($decision, array $mail) use (&$observed, &$recipients, &$blocked, &$activityId) {
            if (!$observed && $activityId !== null && WpEmailActivity::attemptId($mail) === $activityId) {
                $observed = true;
                $blocked = $decision === false;
                $recipients = WpEmailActivity::recipients($mail);
            }
            return $decision;
        };
        \add_filter('wp_mail', $captureId, PHP_INT_MIN);
        \add_filter('pre_wp_mail', $observe, PHP_INT_MAX, 2);
        try {
            $accepted = \wp_mail($to, $subject, $message);
        } catch (\Throwable $error) {
            $accepted = false;
        } finally {
            \remove_filter('wp_mail', $captureId, PHP_INT_MIN);
            \remove_filter('pre_wp_mail', $observe, PHP_INT_MAX);
        }

        $status = $accepted ? 'accepted' : ($blocked ? 'blocked' : 'failed');
        $result = ['status' => $status, 'recipients' => []];
        if ($activityId !== null) {
            $result['activity_id'] = $activityId;
        }
        foreach ($recipients as $role => $addresses) {
            if ($addresses !== []) {
                $result['recipients'][] = $role . ': ' . \implode(', ', $addresses);
            }
        }
        if ($accepted && $observed && $result['recipients'] !== []) {
            $copies = \array_merge($recipients['CC'], $recipients['BCC']);
            if ($copies !== []) {
                $result['copied'] = true;
            }
            $original = \strtolower($to);
            if (!\in_array($original, \array_map('strtolower', $recipients['To']), true)) {
                $result['original_to'] = $to;
                $result['original_gets_copy'] = \in_array($original, \array_map('strtolower', $copies), true);
            }
        }
        return $result;
    }

    private function testResultKey(string $token): string {
        return self::TEST_ACTION . '_' . \get_current_user_id() . '_' . $token;
    }

    private function renderTestTab(EmailRedirectConfigurationRenderer $renderer): string {
        $token = $_GET['test_result'] ?? '';
        $result = [];
        if (\is_string($token) && \wp_is_uuid($token, 4)) {
            $key = $this->testResultKey($token);
            $saved = \get_transient($key);
            if (\is_array($saved)) {
                $result = $saved;
                \delete_transient($key);
            }
        }
        $values = \get_user_option(self::TEST_FIELDS_OPTION);
        return $renderer->renderTestEmail(
            \admin_url('admin-post.php'),
            self::TEST_ACTION,
            \wp_nonce_field(self::TEST_ACTION, '_wpnonce', false, false),
            \wp_specialchars_decode(\get_bloginfo('name'), ENT_QUOTES),
            $result,
            \is_array($values) ? $values : []
        );
    }

    /** Render settings within the standard WordPress admin wrapper. */
    public function handleRender(): void {
        if (!\current_user_can(self::CAPABILITY)) {
            \wp_die('You do not have permission to manage Joup MailDirector.', '', ['response' => 403]);
            return;
        }
        $requestedTab = $_GET['tab'] ?? '';
        $tab = \in_array($requestedTab, ['redirection', 'test-email', 'global-copies', 'support'], true) ? $requestedTab : 'status';
        $renderer = new EmailRedirectConfigurationRenderer();
        if ($tab === 'test-email') {
            $content = $this->renderTestTab($renderer);
        } elseif ($tab === 'support') {
            global $wpdb;
            $content = $renderer->renderSupport(\get_bloginfo('version'), PHP_VERSION, (string) $wpdb->db_server_info());
        } elseif ($tab === 'status') {
            $content = $renderer->renderStatus($this->settings->get(), $this->settings->getGlobalCopies(), \wp_roles()->role_names);
            $filter = $_GET['mail_outcome'] ?? '';
            $filter = \is_string($filter) && isset(WpEmailActivity::OUTCOMES[$filter]) ? $filter : '';
            $content .= $renderer->renderActivity(
                (new WpEmailActivity())->recent($filter),
                WpEmailActivity::OUTCOMES,
                $filter
            );
        } else {
            $copies = $tab === 'global-copies';
            \settings_errors($copies ? EmailRedirectSettings::COPIES_OPTION : EmailRedirectSettings::OPTION);
            \ob_start();
            \settings_fields($copies ? self::COPIES_GROUP : self::GROUP);
            $fields = (string) \ob_get_clean();
            $action = \admin_url('options.php');
            $content = $copies
                    ? $renderer->renderGlobalCopies($this->settings->getGlobalCopies(), $action, $fields)
                    : $renderer->render($this->settings->get(), $action, $fields, \wp_roles()->role_names);
        }
        $content = $renderer->renderTabs($tab) . $content;
        // WordPress recommends .wrap for standard admin page spacing.
        // Renderer escapes dynamic values; settings_fields() supplies trusted form fields.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<div class="wrap">' . $content . '</div>';
    }
}
