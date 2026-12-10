<?php

/**
 * Joup Email Redirect
 *
 * Apply the configured mail redirect, blocking, and copy rules.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Application\Mail;

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;

final class MailRedirectPolicy {

    private EmailRedirectSettings $settings;
    private \Closure $recipientRoles;

    /** @param callable(string):array $recipientRoles Look up roles for a recipient email address. */
    public function __construct(EmailRedirectSettings $settings, callable $recipientRoles) {
        $this->settings = $settings;
        $this->recipientRoles = \Closure::fromCallable($recipientRoles);
    }

    /** @param array<string,mixed> $mail Mail arguments. @return array<string,mixed> Redirected message. */
    public function redirect(array $mail): array {
        $settings = $this->settings->get();
        if (!$settings['enabled']) {
            return $this->addGlobalCopies($mail);
        }
        // Invalid enabled configuration must never fall back to original recipients.
        if ($settings['address'] !== '' && !EmailRedirectSettings::isValidAddress($settings['address'])) {
            throw new \RuntimeException('Email redirection is enabled without a valid destination address.');
        }
        $allowedEmails = \array_fill_keys(\array_map('strtolower', $settings['allowed_emails']), true);
        $redirect = false;
        $originalMail = $mail;
        $originalTo = $this->recipientAddresses($mail['to'] ?? []);
        $to = $this->allowedRecipients($mail['to'] ?? [], $allowedEmails, $redirect, $settings);
        $clean = [];
        foreach ($this->headerLines($mail['headers'] ?? []) as $line) {
            if (!\preg_match('/^[ \t]*(to|cc|bcc)\s*:(.*)$/i', $line, $match)) {
                $clean[] = $line;
                continue;
            }
            $kept = $this->allowedRecipients($match[2], $allowedEmails, $redirect, $settings);
            if (\strtolower($match[1]) === 'to') {
                $to = \array_merge($to, $kept);
                $originalTo = \array_merge($originalTo, $this->recipientAddresses($match[2]));
            } elseif ($kept !== []) {
                $clean[] = \ucfirst(\strtolower($match[1])) . ': ' . \implode(', ', $kept);
            }
        }
        if ($redirect) {
            if ($settings['address'] !== '') {
                $to[] = $settings['address'];
            }
            if ($originalTo !== []) {
                $mail['subject'] = '[' . \implode(', ', \array_unique($originalTo)) . '] ' . ($mail['subject'] ?? '');
            }
        }
        $to = \array_values(\array_unique($to));
        $mail['to'] = \count($to) === 1 ? $to[0] : $to;
        $mail['headers'] = $clean;
        if ($this->shouldSuppress($mail, $settings)) {
            $mail['joup_maildirector_blocked_recipients'] = MailRecipients::byRole($originalMail);
            return $mail;
        }
        return $this->addGlobalCopies($mail);
    }

    public function shouldSuppress(array $mail, array $settings): bool {
        if (!$settings['enabled'] || $settings['address'] !== '' || !empty($mail['to'])) {
            return false;
        }
        foreach ((array) ($mail['headers'] ?? []) as $header) {
            if (\preg_match('/^(?:to|cc|bcc)\s*:\s*\S/i', (string) $header)) {
                return false;
            }
        }
        return true;
    }

    /** Append copies after redirection while preserving existing recipient roles. */
    private function addGlobalCopies(array $mail): array {
        $copies = $this->settings->getGlobalCopies();
        foreach (['cc', 'bcc'] as $role) {
            if (!$copies[$role . '_enabled']) {
                $copies[$role] = [];
            }
        }
        if ($copies['cc'] === [] && $copies['bcc'] === []) {
            return $mail;
        }
        $headers = $mail['headers'] ?? [];
        $recipients = $this->recipientAddresses($mail['to'] ?? []);
        foreach ($this->headerLines($headers) as $line) {
            if (\preg_match('/^[ \t]*(?:to|cc|bcc)\s*:(.*)$/i', $line, $match)) {
                $recipients = \array_merge($recipients, $this->recipientAddresses($match[1]));
            }
        }
        if ($recipients === []) {
            return $mail;
        }
        $seen = \array_fill_keys(\array_map('strtolower', $recipients), true);
        $additional = [];
        // Prefer Bcc when an address appears in both global lists.
        foreach (['bcc' => 'Bcc', 'cc' => 'Cc'] as $role => $header) {
            $addresses = [];
            foreach ($copies[$role] as $address) {
                $key = \strtolower($address);
                if (!isset($seen[$key])) {
                    $addresses[] = $address;
                    $seen[$key] = true;
                }
            }
            if ($addresses !== []) {
                $additional[] = $header . ': ' . \implode(', ', $addresses);
            }
        }
        if ($additional !== []) {
            $mail['headers'] = \is_array($headers)
                    ? \array_merge($headers, $additional)
                    : \rtrim($headers, "\r\n") . "\r\n" . \implode("\r\n", $additional);
        }
        return $mail;
    }

    /** @return list<string> Unfolded headers for recipient processing. */
    private function headerLines($headers): array {
        $headers = \is_array($headers) ? $headers : [$headers];
        $lines = [];
        foreach ($headers as $header) {
            foreach (\preg_split('/\r\n|\r|\n/', (string) $header) as $line) {
                // Fold continuation lines into the preceding logical header.
                if (\preg_match('/^[ \t]/', $line)
                        && !\preg_match('/^[ \t]*(?:to|cc|bcc)\s*:/i', $line)
                        && $lines !== []) {
                    $lines[\array_key_last($lines)] .= ' ' . \trim($line);
                } else {
                    $lines[] = $line;
                }
            }
        }
        return $lines;
    }

    /**
     * Keep only explicitly allowed addresses, without forwarding untrusted mailbox text.
     *
     * @param string|array $recipients Original recipient list.
     * @param array<string,bool> $allowedEmails Case-insensitive address lookup.
     * @param bool $redirect Set when any original recipient needs redirection.
     * @param array $settings Allowed recipient role slugs.
     * @return list<string> Allowed recipients that should receive the message normally.
     */
    private function allowedRecipients($recipients, array $allowedEmails, bool &$redirect, array $settings): array {
        $kept = [];
        foreach ($this->recipientAddresses($recipients) as $address) {
            if (isset($allowedEmails[\strtolower($address)]) || $this->isAllowedUser($address, $settings)) {
                $kept[] = \strtolower($address);
            } else {
                $redirect = true;
            }
        }
        return $kept;
    }

    /**
     * Match allowed recipient roles without changing the current logged-in user.
     *
     * @param string $address Recipient email address.
     * @param array{allowed_roles:list<string>} $settings Allowed role slugs.
     * @return bool Whether the recipient belongs to an allowed role.
     */
    private function isAllowedUser(string $address, array $settings): bool {
        if ($settings['allowed_roles'] === []) {
            return false;
        }
        return \array_intersect($settings['allowed_roles'], ($this->recipientRoles)($address)) !== [];
    }

    /**
     * Extract addresses from scalar or array recipient lists for matching and display.
     *
     * @param string|array $recipients Original recipient list, optionally with display names.
     * @return list<string> Addresses with header line breaks removed.
     */
    private function recipientAddresses($recipients): array {
        $addresses = [];
        foreach ((array) $recipients as $list) {
            foreach (\str_getcsv((string) $list, ',', '"', '') as $recipient) {
                $recipient = \trim((string) $recipient);
                if ($recipient === '') {
                    continue;
                }
                $address = \preg_match('/<([^<>]+)>$/', $recipient, $match)
                        ? \trim($match[1]) : $recipient;
                $addresses[] = \str_replace(["\r", "\n"], '', $address);
            }
        }
        return $addresses;
    }
}
