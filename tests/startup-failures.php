<?php

/**
 * Joup Email Redirect
 *
 * Verify missing dependencies and unsupported platforms propagate initialization errors.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

require __DIR__ . '/compat.php';

/** Run with: php plugins/joup-email-redirect/tests/startup-failures.php */
if (!isset($argv[1])) {
    foreach (['healthy', 'missing', 'broken', 'unsupported'] as $mode) {
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $mode, $status);
        if ($status !== 0) {
            exit($status);
        }
    }
    exit;
}

$mode = $argv[1];
if ($mode === 'healthy') {
    // Other plugins' generic platform and test overrides must not control this plugin.
    define('UP_PLATFORM', 'another-plugin');
    define('UP_OPTIONS_IMPLEMENTATION', 'AnotherPluginOptions');
    /** Keep bootstrap hook registration observable without loading WordPress. */
    function add_action(string $hook, callable $callback, int $priority = 10): void {}
    /** Accept mail filters without executing a delivery. */
    function add_filter(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): void {}
    /** Register the settings page for a later admin_menu action. */
    function did_action(string $hook): int { return 0; }
    function register_activation_hook(string $file, callable $callback): void {
        $GLOBALS['activation'] = $callback;
    }
    function get_option(string $name, $default = false) {
        if ($name === \JOUP\EmailRedirect\Info\Version::SCHEMA_OPTION) {
            return 2;
        }
        if ($name === \JOUP\EmailRedirect\Info\Version::PLUGIN_OPTION) {
            return \JOUP\EmailRedirect\Installer\Package\Info\Version::getPluginVersion();
        }
        return $default;
    }
    function plugin_basename(string $file): string { return 'joup-email-redirect/' . basename($file); }
}

$root = sys_get_temp_dir() . '/joup-email-redirect-startup-' . bin2hex(random_bytes(6));
mkdir($root, 0700, true);
copy(dirname(__DIR__) . '/plugin/joup-email-redirect.php', $root . '/joup-email-redirect.php');
if ($mode !== 'missing') {
    mkdir($root . '/vendor');
    $source = $mode === 'broken'
            ? '<?php throw $GLOBALS["autoloadFailure"];'
            : '<?php require ' . var_export(dirname(__DIR__) . '/plugin/vendor/autoload.php', true) . ';';
    file_put_contents($root . '/vendor/autoload.php', $source);
}
if ($mode === 'unsupported') {
    define('JOUP_EMAIL_REDIRECT_PLATFORM', 'unsupported');
}
$GLOBALS['autoloadFailure'] = new LogicException('Simulated autoloader failure');
$loaders = spl_autoload_functions();
define('ABSPATH', $root . '/');
try {
    if ($mode === 'healthy') {
        $autoload = 'caller autoload';
        $settings = 'caller settings';
        require $root . '/joup-email-redirect.php';
        if ($autoload !== 'caller autoload' || $settings !== 'caller settings') {
            throw new RuntimeException('Plugin bootstrap overwrote caller/global variables.');
        }
        if (!isset($GLOBALS['activation'])) {
            throw new RuntimeException('Plugin startup did not register the repair callback.');
        }
        echo "PASS: Healthy startup keeps temporary variables local and ignores other plugins' generic constants\n";
        return;
    }
    try {
        require $root . '/joup-email-redirect.php';
        throw new UnexpectedValueException('Startup unexpectedly succeeded.');
    } catch (RuntimeException|LogicException $error) {
        if ($mode === 'missing' && !str_contains($error->getMessage(), 'Composer autoloader')) {
            throw $error;
        }
        if ($mode === 'broken' && $error !== $GLOBALS['autoloadFailure']) {
            throw new RuntimeException('Original autoloader exception was not preserved.');
        }
        if ($mode === 'unsupported' && !str_contains($error->getMessage(), 'JOUP_EMAIL_REDIRECT_PLATFORM')) {
            throw $error;
        }
        echo 'PASS: ' . $mode . " startup failure propagates to the caller\n";
    }
    // No WordPress functions are stubbed: recovery hooks would fail this test.
    if ($mode !== 'unsupported' && spl_autoload_functions() !== $loaders) {
        throw new RuntimeException('Startup installed an unexpected recovery autoloader.');
    }
    echo "PASS: No recovery hooks, retries, or fallback autoloader run\n";
} finally {
    unlink($root . '/joup-email-redirect.php');
    if (is_file($root . '/vendor/autoload.php')) {
        unlink($root . '/vendor/autoload.php');
        rmdir($root . '/vendor');
    }
    rmdir($root);
}
