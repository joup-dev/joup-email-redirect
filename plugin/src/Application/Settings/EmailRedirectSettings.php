<?php

/**
 * Joup Email Redirect
 *
 * Read and validate email redirection configuration without host-framework functions.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Application\Settings;

use JOUP\EmailRedirect\Infrastructure\Persistence\Options\Options;

/** Read and validate email redirection configuration independently of the host framework. */
final class EmailRedirectSettings {

    public const OPTION = 'UpEmailRedirect_settings';

    public const COPIES_OPTION = 'UpEmailRedirect_global_copies';

    private Options $options;

    /** Resolve option persistence through its platform/test factory. */
    public function __construct() {
        $this->options = Options::create();
    }

    /** @return array{enabled:bool,address:string,allowed_emails:list<string>,allowed_roles:list<string>} Saved configuration. */
    public function get(): array {
        $raw = $this->options->get(self::OPTION, []);
        $raw = \is_array($raw) ? $raw : [];
        return [
            'enabled' => !empty($raw['enabled']),
            'address' => \is_string($raw['address'] ?? null) ? $raw['address'] : '',
            'allowed_emails' => \is_array($raw['allowed_emails'] ?? null) ? \array_values(\array_filter($raw['allowed_emails'], 'is_string')) : [],
            'allowed_roles' => \is_array($raw['allowed_roles'] ?? null) ? \array_values(\array_filter($raw['allowed_roles'], 'is_string')) : [],
        ];
    }

    /**
     * @param mixed $input Submitted settings.
     * @return array{enabled:bool,address:string,allowed_emails:list<string>,allowed_roles:list<string>} Validated configuration.
     * @throws \InvalidArgumentException When submitted configuration is invalid.
     */
    public function sanitize(mixed $input): array {
        if (!\is_array($input)) {
            throw new \InvalidArgumentException('Invalid Joup MailDirector settings.');
        }
        $address = \is_string($input['address'] ?? null) ? \trim($input['address']) : '';
        $enabled = !empty($input['enabled']);
        if ($address !== '' && !self::isValidAddress($address)) {
            throw new \InvalidArgumentException('Enter one valid redirect email address or leave it blank to suppress redirected mail.');
        }
        $allowedEmails = self::sanitizeAddresses($input['allowed_emails'] ?? '', 'Allowed Emails');
        $roles = $input['allowed_roles'] ?? '';
        if (!\is_string($roles) && !\is_array($roles)) {
            throw new \InvalidArgumentException('Select valid roles in Allowed Roles.');
        }
        $roles = \is_array($roles) ? $roles : \preg_split('/[\r\n,;]+/', $roles, -1, PREG_SPLIT_NO_EMPTY);
        $allowedRoles = [];
        foreach ($roles as $role) {
            if (!\is_string($role)) {
                throw new \InvalidArgumentException('Each selection in Allowed Roles must be a valid role.');
            }
            $role = \trim($role);
            if ($role !== '') {
                $allowedRoles[\strtolower($role)] = $role;
            }
        }
        return ['enabled' => $enabled, 'address' => $address, 'allowed_emails' => $allowedEmails,
            'allowed_roles' => \array_values($allowedRoles)];
    }

    /** @return array{cc:list<string>,bcc:list<string>,cc_enabled:bool,bcc_enabled:bool} Saved global copy recipients. */
    public function getGlobalCopies(): array {
        $raw = $this->options->get(self::COPIES_OPTION, []);
        $raw = \is_array($raw) ? $raw : [];
        $copies = [];
        $enabled = [];
        foreach (['cc', 'bcc'] as $role) {
            $addresses = $raw[$role] ?? [];
            $copies[$role] = \is_array($addresses)
                    ? \array_values(\array_filter($addresses, static fn($address) => \is_string($address) && self::isValidAddress($address)))
                    : [];
            $enabled[$role . '_enabled'] = !empty($raw[$role . '_enabled'] ?? $copies[$role]);
        }
        return $copies + $enabled;
    }

    /** @return array{cc:list<string>,bcc:list<string>,cc_enabled:bool,bcc_enabled:bool} Validated global copy recipients. */
    public function sanitizeGlobalCopies(mixed $input): array {
        if (!\is_array($input)) {
            throw new \InvalidArgumentException('Invalid Global Copies settings.');
        }
        $cc = self::sanitizeAddresses($input['cc'] ?? '', 'Global CC');
        $bcc = self::sanitizeAddresses($input['bcc'] ?? '', 'Global BCC');
        return [
            'cc' => $cc,
            'bcc' => $bcc,
            'cc_enabled' => !empty($input['cc_enabled'] ?? $cc),
            'bcc_enabled' => !empty($input['bcc_enabled'] ?? $bcc),
        ];
    }

    /** @return list<string> Validated, case-insensitively unique addresses. */
    private static function sanitizeAddresses(mixed $value, string $label): array {
        if (!\is_string($value) && !\is_array($value)) {
            throw new \InvalidArgumentException("Enter valid email addresses in $label.");
        }
        $addresses = \is_array($value)
                ? $value
                : \preg_split('/[\s,;]+/', \trim($value), -1, PREG_SPLIT_NO_EMPTY);
        $emails = [];
        foreach ($addresses as $recipient) {
            if (!\is_string($recipient) || !self::isValidAddress($recipient)) {
                throw new \InvalidArgumentException("Each address in $label must be a valid email address.");
            }
            $emails[\strtolower($recipient)] = \strtolower($recipient);
        }
        return \array_values($emails);
    }

    /** Return whether a value is one complete email address. */
    public static function isValidAddress(string $address): bool {
        return \filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }
}
