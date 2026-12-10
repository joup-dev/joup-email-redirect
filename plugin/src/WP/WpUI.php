<?php

/**
 * Joup Email Redirect
 *
 * Construct the WordPress settings menu.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\WP;

use JOUP\EmailRedirect\UI;

final class WpUI extends UI {

    public const SETTINGS_CAPABILITY = 'manage_options';

    public function createSettingsMenu(string $title, string $slug, callable $render): void {
        $register = static function () use ($title, $slug, $render): void {
            \add_options_page($title, $title, self::SETTINGS_CAPABILITY, $slug, $render);
        };
        if (\did_action('admin_menu') > 0) {
            $register();
        } else {
            \add_action('admin_menu', $register);
        }
    }
}
