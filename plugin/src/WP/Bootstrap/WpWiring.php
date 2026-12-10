<?php

/**
 * Joup Email Redirect
 *
 * Register MailDirector with WordPress after the autoloader is available.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\WP\Bootstrap;

use JOUP\EmailRedirect\Bootstrap\Wiring;
use JOUP\EmailRedirect\WP\Mail\Activity\WpEmailActivity;

final class WpWiring extends Wiring {

    protected function registerActivation(string $pluginFile, callable $activate): void {
        \register_activation_hook($pluginFile, $activate);
    }

    protected function registerMailActivity(): void {
        (new WpEmailActivity())->register();
    }

    protected function registerPluginLinks(string $pluginFile): void {
        add_filter('plugin_action_links_' . plugin_basename($pluginFile), static function (array $links): array {
            if (current_user_can('manage_options')) {
                $settingsLink = '<a href="' . esc_url(admin_url('options-general.php?page=joup-email-redirect')) . '">'
                        . esc_html__('Settings', 'joup-email-redirect') . '</a>';
                return ['settings' => $settingsLink] + $links;
            }
            return $links;
        });
    }
}
