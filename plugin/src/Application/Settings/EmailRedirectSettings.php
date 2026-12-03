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
        $allowedEmails = $input['allowed_emails'] ?? '';
        if (!\is_string($allowedEmails) && !\is_array($allowedEmails)) {
            throw new \InvalidArgumentException('Enter valid email addresses in Allowed Emails.');
        }
        $addresses = \is_array($allowedEmails)
                ? $allowedEmails
                : \preg_split('/[\s,;]+/', \trim($allowedEmails), -1, PREG_SPLIT_NO_EMPTY);
        $allowedEmails = [];
        foreach ($addresses as $recipient) {
            if (!\is_string($recipient) || !self::isValidAddress($recipient)) {
                throw new \InvalidArgumentException('Each address in Allowed Emails must be a valid email address.');
            }
            $allowedEmails[\strtolower($recipient)] = \strtolower($recipient);
        }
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
        return ['enabled' => $enabled, 'address' => $address, 'allowed_emails' => \array_values($allowedEmails),
            'allowed_roles' => \array_values($allowedRoles)];
    }

    /** Return whether a value is one complete email address. */
    public static function isValidAddress(string $address): bool {
        return \filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }
}
