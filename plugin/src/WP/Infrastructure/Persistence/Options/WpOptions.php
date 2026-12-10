<?php

/**
 * Joup Email Redirect
 *
 * Read and write persistent plugin options through the WordPress Options API.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\WP\Infrastructure\Persistence\Options;

use JOUP\EmailRedirect\Infrastructure\Persistence\Options\Options;

/** Implement persistent options through the WordPress Options API. */
final class WpOptions extends Options {

    /** @inheritDoc */
    public function get(string $name, $default = null) {
        return \get_option($name, $default);
    }

    /** @inheritDoc */
    public function set(string $name, $value): bool {
        return \update_option($name, $value);
    }

    /** @inheritDoc */
    public function delete(string $name): bool {
        return \delete_option($name);
    }
}
