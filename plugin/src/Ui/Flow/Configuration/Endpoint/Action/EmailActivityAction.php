<?php

/**
 * Joup Email Redirect
 *
 * Prepare the recent mail activity shown on the Status tab.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Ui\Flow\Configuration\Endpoint\Action;

use JOUP\EmailRedirect\Application\Mail\Activity\EmailActivityQuery;

final class EmailActivityAction {

    private EmailActivityQuery $query;

    public function __construct(EmailActivityQuery $query) {
        $this->query = $query;
    }

    public function handleActionRequest($input): array {
        $outcomes = EmailActivityQuery::OUTCOMES;
        $filter = \is_string($input) && isset($outcomes[$input]) ? $input : '';

        return ['rows' => $this->query->recent($filter), 'outcomes' => $outcomes, 'filter' => $filter];
    }
}
