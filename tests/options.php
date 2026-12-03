<?php

/**
 * Joup Email Redirect
 *
 * Verify option persistence behavior and factory-selected test configuration.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

/** Run with: php plugins/joup-email-redirect/tests/options.php */
require dirname(__DIR__) . '/plugin/vendor/autoload.php';

use JOUP\EmailRedirect\Infrastructure\Persistence\Options\Options;
use JOUP\EmailRedirect\Infrastructure\Persistence\Options\Wp\WpOptions;
use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;

/** Supply named WordPress option values while preserving stored nulls. */
function get_option(string $name, mixed $default = false): mixed {
    return array_key_exists($name, $GLOBALS['storedOptions'] ?? []) ? $GLOBALS['storedOptions'][$name] : $default;
}

/** Emulate changed and unchanged option writes. */
function update_option(string $name, mixed $value): bool {
    if (array_key_exists($name, $GLOBALS['storedOptions'] ?? []) && $GLOBALS['storedOptions'][$name] === $value) {
        return false;
    }
    $GLOBALS['storedOptions'][$name] = $value;
    return true;
}

/** Emulate deletion without affecting other options. */
function delete_option(string $name): bool {
    if (!array_key_exists($name, $GLOBALS['storedOptions'] ?? [])) {
        return false;
    }
    unset($GLOBALS['storedOptions'][$name]);
    return true;
}

/** Assert an option persistence behavior. */
function check(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

$options = new WpOptions();
check($options->get('missing', 'fallback') === 'fallback', 'Missing option returns the caller default');
foreach ([false, null, '', 0, []] as $value) {
    $options->set('value', $value);
    check($options->get('value', 'fallback') === $value, 'Stored empty values do not become defaults');
}
check($options->set('first', ['enabled' => true]), 'Options can store structured values');
check(!$options->set('first', ['enabled' => true]), 'An unchanged write reports no change');
$options->set('second', 'keep');
check($options->delete('first') && $options->get('first') === null && $options->get('second') === 'keep', 'Deleting an option preserves unrelated options');
check(!$options->delete('first'), 'Deleting an absent option reports no deletion');

/** Supply test configuration through the factory implementation override. */
class TestOptions extends Options {
    /** @inheritDoc */
    public function get(string $name, mixed $default = null): mixed {
        return $name === EmailRedirectSettings::OPTION ? ['enabled' => true, 'address' => 'test@example.com'] : $default;
    }

    /** @inheritDoc */
    public function set(string $name, mixed $value): bool { return false; }

    /** @inheritDoc */
    public function delete(string $name): bool { return false; }
}
define('JOUP_EMAIL_REDIRECT_OPTIONS_IMPLEMENTATION', TestOptions::class);
$GLOBALS['storedOptions'][EmailRedirectSettings::OPTION] = ['enabled' => false, 'address' => 'wrong@example.com'];
check((new EmailRedirectSettings())->get() === ['enabled' => true, 'address' => 'test@example.com', 'allowed_emails' => [], 'allowed_roles' => []], 'Settings resolve test option persistence through the factory without constructor arguments');
