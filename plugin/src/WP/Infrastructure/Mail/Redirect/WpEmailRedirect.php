<?php

/**
 * Joup Email Redirect
 *
 * Redirect or suppress WordPress mail while preserving allowed recipient addresses and roles.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\WP\Infrastructure\Mail\Redirect;

use JOUP\EmailRedirect\Application\Mail\MailRedirectPolicy;
use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\WP\Mail\Activity\WpEmailActivity;
use JOUP\EmailRedirect\Infrastructure\Mail\Redirect\EmailRedirect;

/** Replace WordPress mail recipients before the configured mail transport sends. */
final class WpEmailRedirect extends EmailRedirect {

    private EmailRedirectSettings $settings;
    private MailRedirectPolicy $policy;

    public function __construct(EmailRedirectSettings $settings) {
        $this->settings = $settings;
        $this->policy = new MailRedirectPolicy($settings, static function (string $address): array {
            $user = \get_user_by('email', $address);
            return $user ? (array) $user->roles : [];
        });
    }

    public function redirect(array $mail): array {
        return $this->policy->redirect($mail);
    }

    /**
     * Stop delivery when redirection has no target and no allowed recipients remain.
     *
     * @param bool|null $result Earlier transport decision, if any.
     * @param array<string,mixed> $mail Recipient-filtered WordPress mail arguments.
     * @return bool|null False for suppressed mail; otherwise preserve the transport decision.
     */
    public function suppress(?bool $result, array $mail): ?bool {
        if ($result !== null) {
            return $result;
        }
        if (!$this->policy->shouldSuppress($mail, $this->settings->get())) {
            return null;
        }
        \do_action(WpEmailActivity::BLOCKED_HOOK, $mail['joup_maildirector_blocked_recipients'] ?? [], WpEmailActivity::attemptId($mail));
        return false;
    }
}
