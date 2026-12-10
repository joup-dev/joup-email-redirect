<?php

/**
 * Joup Email Redirect
 *
 * Read recent mail activity through the host platform.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Application\Mail\Activity;

use JOUP\EmailRedirect\WP\Application\Mail\Activity\WpEmailActivityQuery;

abstract class EmailActivityQuery {

    public const OUTCOMES = ['accepted' => 'Accepted', 'failed' => 'Failed', 'blocked' => 'Blocked'];

    public static function create(): self {
        if ((\defined('JOUP_EMAIL_REDIRECT_PLATFORM') ? \constant('JOUP_EMAIL_REDIRECT_PLATFORM') : 'wp') !== 'wp') {
            throw new \RuntimeException('Unsupported JOUP_EMAIL_REDIRECT_PLATFORM for MailDirector Activity.');
        }
        return new WpEmailActivityQuery();
    }

    /** @return list<array{time:string,outcome:string,details:string,activity_id:?string,recipients:array<string,list<string>>}> */
    abstract public function recent(string $outcome): array;
}
