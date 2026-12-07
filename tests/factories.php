<?php

/**
 * Joup Email Redirect
 *
 * Verify platform factories and automatic adapter registration without loading WordPress.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

require __DIR__ . '/compat.php';

/** Run with: php plugins/joup-email-redirect/tests/factories.php */
if (!isset($argv[1])) {
    foreach (['wp', 'missing', 'unsupported'] as $mode) {
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $mode, $status);
        if ($status !== 0) {
            exit($status);
        }
    }
    exit;
}
require dirname(__DIR__) . '/plugin/vendor/autoload.php';

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\Infrastructure\Persistence\Options\Options;
use JOUP\EmailRedirect\Infrastructure\Mail\Redirect\EmailRedirect;
use JOUP\EmailRedirect\Ui\Flow\Configuration\EmailRedirectConfiguration;

/** Capture registration performed internally by the public factories. */
function add_filter(string $hook, callable $callback, int $priority, int $accepted = 1): void {
    $GLOBALS['registeredFilters'][$hook][] = $callback;
}

/** Capture host page and settings initialization hooks. */
function add_action(string $hook, callable $callback): void {
    $GLOBALS['registeredActions'][$hook][] = $callback;
}

/** Simulate initialization before the administrator menu event. */
function did_action(string $hook): int {
    return 0;
}

/** Capture the settings registration reached through the factory-installed hook. */
function register_setting(string $group, string $option, array $arguments): void {
    $GLOBALS['registeredSetting'] = [$group, $option, $arguments];
}

/** Capture the menu page reached through the factory-installed hook. */
function add_options_page(...$arguments): void {
    $GLOBALS['registeredPage'] = $arguments;
}

/** Supply alternative option persistence without WordPress. */
class FactoryTestOptions extends Options {
    /** @inheritDoc */
    public function get(string $name, $default = null) { return $default; }
    /** @inheritDoc */
    public function set(string $name, $value): bool { return false; }
    /** @inheritDoc */
    public function delete(string $name): bool { return false; }
}
define('JOUP_EMAIL_REDIRECT_OPTIONS_IMPLEMENTATION', FactoryTestOptions::class);
$settings = new EmailRedirectSettings();
$valid = $settings->sanitize(['enabled' => 1, 'address' => 'test@example.com', 'allowed_emails' => 'Officer@example.com']);
if ($settings->sanitize($valid) !== $valid) {
    throw new RuntimeException('Configuration must support repeated Settings API validation.');
}
echo "PASS: Configuration validation works without WordPress and supports already-normalized settings\n";
if ($argv[1] !== 'missing') {
    define('JOUP_EMAIL_REDIRECT_PLATFORM', $argv[1]);
}
$factories = [
    Options::class => static fn() => Options::create(),
    EmailRedirect::class => static fn() => EmailRedirect::create($settings),
    EmailRedirectConfiguration::class => static fn() => EmailRedirectConfiguration::create($settings),
];
foreach ($factories as $contract => $create) {
    if ($argv[1] === 'wp') {
        if (!$create() instanceof $contract) {
            throw new RuntimeException('Factory did not return its contract: ' . $contract);
        }
        echo 'PASS: WordPress factory returns ' . $contract . PHP_EOL;
    } elseif ($contract === Options::class) {
        if (!$create() instanceof FactoryTestOptions) {
            throw new RuntimeException('Options factory did not honor its test override.');
        }
        echo "PASS: Options factory honors test selection independently of the host platform\n";
    } else {
        try {
            $create();
            throw new LogicException('Factory accepted an unconfigured platform.');
        } catch (RuntimeException $error) {
            if (!str_contains($error->getMessage(), 'JOUP_EMAIL_REDIRECT_PLATFORM')) {
                throw $error;
            }
            echo 'PASS: ' . $contract . ' rejects ' . $argv[1] . ' platform' . PHP_EOL;
        }
    }
}

if ($argv[1] === 'wp') {
    if (count($GLOBALS['registeredFilters']['wp_mail'] ?? []) !== 1
            || count($GLOBALS['registeredFilters']['pre_wp_mail'] ?? []) !== 1
            || count($GLOBALS['registeredActions']['admin_menu'] ?? []) !== 1
            || count($GLOBALS['registeredActions']['admin_init'] ?? []) !== 1) {
        throw new RuntimeException('create() did not perform exactly one complete registration.');
    }
    ($GLOBALS['registeredActions']['admin_menu'][0])();
    ($GLOBALS['registeredActions']['admin_init'][0])();
    if ($GLOBALS['registeredSetting'][1] !== EmailRedirectSettings::OPTION
            || !is_callable($GLOBALS['registeredSetting'][2]['sanitize_callback'])
            || $GLOBALS['registeredPage'][2] !== 'manage_options') {
        throw new RuntimeException('Factory-created configuration did not register valid settings and permissions.');
    }
    echo "PASS: create() initializes mail redirect and configuration without a caller registration step\n";
}
