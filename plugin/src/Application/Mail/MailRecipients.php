<?php

/**
 * Joup Email Redirect
 *
 * Read recipient addresses by role for routing and activity.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Application\Mail;

final class MailRecipients {

    /** @return array{To:list<string>,CC:list<string>,BCC:list<string>} */
    public static function byRole(array $mail): array {
        $roles = ['To' => (array) ($mail['to'] ?? []), 'CC' => [], 'BCC' => []];
        foreach ((array) ($mail['headers'] ?? []) as $header) {
            $header = \preg_replace('/(?:\r\n|\r|\n)[ \t]+(?![ \t]*(?:to|cc|bcc)\s*:)/i', ' ', (string) $header);
            foreach (\preg_split('/\r\n|\r|\n/', $header) as $line) {
                if (\preg_match('/^[ \t]*(to|cc|bcc)\s*:\s*(.+)$/i', $line, $match)) {
                    $role = \strtolower($match[1]) === 'to' ? 'To' : \strtoupper($match[1]);
                    $roles[$role][] = $match[2];
                }
            }
        }
        foreach ($roles as $role => $lists) {
            $roles[$role] = [];
            foreach ($lists as $list) {
                foreach (\str_getcsv((string) $list, ',', '"', '') as $recipient) {
                    $recipient = \trim((string) $recipient);
                    if (\preg_match('/<([^<>]+)>$/', $recipient, $match)) {
                        $recipient = \trim($match[1]);
                    }
                    if ($recipient !== '') {
                        $roles[$role][] = $recipient;
                    }
                }
            }
        }
        return $roles;
    }
}
