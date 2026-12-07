<?php

/**
 * Plugin Name: Joup MailDirector
 * Description: Redirect WordPress outgoing email to one configured address.
 * Version: 27.1.0
 * Author: Joup
 * Author URI: https://joup.dev/
 * Requires at least: 5.9
 * Plugin Slug: joup-email-redirect
 * Text Domain: joup-email-redirect
 * Requires PHP: 7.4
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\Infrastructure\Mail\Activity\Wp\WpEmailActivity;
use JOUP\EmailRedirect\Infrastructure\Mail\Redirect\EmailRedirect;
use JOUP\EmailRedirect\Ui\Flow\Configuration\EmailRedirectConfiguration;

if (!defined('ABSPATH')) {
    exit;
}
define('JOUP_EMAIL_REDIRECT_PLUGIN_VERSION', '27.1.0');
if (!defined('JOUP_EMAIL_REDIRECT_PLATFORM')) {
    define('JOUP_EMAIL_REDIRECT_PLATFORM', 'wp');
}

/**
 * Initialize adapters in local scope so bootstrap variables do not enter WordPress globals.
 * Dependency failures propagate unchanged; no fallback autoloader or mail policy is installed.
 */
(static function (): void {
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Joup MailDirector could not start because its Composer autoloader is missing. Reinstall the plugin using the complete installation ZIP.');
    }
    require_once $autoload;
    $settings = new EmailRedirectSettings();
    EmailRedirect::create($settings);
    (new WpEmailActivity())->register();
    EmailRedirectConfiguration::create($settings);
    add_filter('plugin_action_links_' . plugin_basename(__FILE__), static function (array $links): array {
        if (current_user_can('manage_options')) {
            $settingsLink = '<a href="' . esc_url(admin_url('options-general.php?page=joup-email-redirect')) . '">'
                    . esc_html__('Settings', 'joup-email-redirect') . '</a>';
            return ['settings' => $settingsLink] + $links;
        }
        return $links;
    });
})();
