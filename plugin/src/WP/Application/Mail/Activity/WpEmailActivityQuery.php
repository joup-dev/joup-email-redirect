<?php

/**
 * Joup Email Redirect
 *
 * Read recent mail activity from WordPress storage.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\WP\Application\Mail\Activity;

use JOUP\EmailRedirect\Application\Mail\Activity\EmailActivityQuery;
use JOUP\EmailRedirect\WP\Mail\Activity\WpEmailActivity;

final class WpEmailActivityQuery extends EmailActivityQuery {

    public function recent(string $outcome): array {
        return (new WpEmailActivity())->recent($outcome);
    }
}
