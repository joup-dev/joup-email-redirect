<?php

/**
 * Joup Email Redirect
 *
 * Verify real WordPress settings and WP Mail SMTP delivery using isolated MailHog fixtures.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

/**
 * Run through integration-mailhog.sh against the local Docker environment.
 * Uses one disposable option; does not change saved redirect settings or user roles.
 * Sends only after verifying the transport is MailHog and removes its own messages.
 */
use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\Infrastructure\Mail\Redirect\EmailRedirect;
use JOUP\EmailRedirect\Ui\Flow\Configuration\EmailRedirectConfiguration;

if (!defined('WP_CLI') || !WP_CLI || !function_exists('wp_mail')) {
    throw new RuntimeException('Run this test through the local WordPress CLI runner.');
}

/** Assert integration behavior and report success. */
function checkRedirectIntegration(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

/** Call only the internal MailHog API and reject unsuccessful responses. */
function redirectMailHog(string $path, string $method = 'GET'): mixed {
    $response = wp_remote_request('http://mailhog:8025' . $path, [
        'method' => $method, 'timeout' => 5, 'redirection' => 0,
    ]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) >= 300) {
        throw new RuntimeException('Local MailHog API request failed.');
    }
    return json_decode(wp_remote_retrieve_body($response), true);
}

/** Find test-only messages without touching the remainder of the mailbox. */
function redirectTestMessages(string $token): array {
    $response = redirectMailHog('/api/v2/search?kind=containing&query=' . rawurlencode($token) . '&start=0&limit=50');
    return $response['items'] ?? [];
}

/** Read addresses from the actual SMTP envelope captured by MailHog. */
function redirectEnvelope(array $message): array {
    $addresses = array_map(static fn(array $to): string => strtolower($to['Mailbox'] . '@' . $to['Domain']), $message['To']);
    sort($addresses);
    return $addresses;
}

// Verify both plugins are active and that this is the configured local transport.
$smtp = get_option('wp_mail_smtp', []);
checkRedirectIntegration(($smtp['mail']['mailer'] ?? '') === 'smtp'
        && ($smtp['smtp']['host'] ?? '') === 'mailhog' && (int) ($smtp['smtp']['port'] ?? 0) === 1025,
        'MailHog is the configured SMTP transport');
checkRedirectIntegration(function_exists('wp_mail_smtp'), 'WP Mail SMTP is loaded');
redirectMailHog('/api/v2/messages?start=0&limit=1');

global $wp_filter, $wp_registered_settings;
$adapter = null;
foreach (($wp_filter['admin_init']->callbacks ?? []) as $callbacks) {
    foreach ($callbacks as $callback) {
        $fn = $callback['function'];
        if (is_array($fn) && $fn[0] instanceof EmailRedirectConfiguration && $fn[1] === 'registerSettings') {
            $adapter = $fn[0];
        }
    }
}
checkRedirectIntegration($adapter !== null, 'Active plugin registered its configuration adapter');
$adapter->registerSettings();
$registration = $wp_registered_settings[EmailRedirectSettings::OPTION] ?? [];
checkRedirectIntegration(isset($registration['sanitize_callback']) && is_callable($registration['sanitize_callback']),
        'Production Settings API registration supplies its validation callback');
$filters = 0;
foreach (($wp_filter['wp_mail']->callbacks ?? []) as $callbacks) {
    foreach ($callbacks as $callback) {
        $fn = $callback['function'];
        $filters += (int) (is_array($fn) && $fn[0] instanceof EmailRedirect);
    }
}
checkRedirectIntegration($filters === 1, 'Active plugin registered exactly one redirect filter');

$token = 'up-redirect-test-' . bin2hex(random_bytes(6));
$option = $token . '-settings';
$group = $token . '-group';
$originalUser = get_current_user_id();
$redirectSettings = static fn() => get_option($option, []);
$guard = static function ($mailer): void {
    if ($mailer->Mailer !== 'smtp' || $mailer->Host !== 'mailhog' || (int) $mailer->Port !== 1025) {
        throw new RuntimeException('Refusing to send integration mail outside local MailHog.');
    }
};
$destination = $token . '@example.invalid';
$allowedEmails = 'allowed-' . $token . '@example.invalid';
$globalCc = 'global-cc-' . $token . '@example.invalid';
$globalBcc = 'global-bcc-' . $token . '@example.invalid';
$testCopies = [];
$copySettings = static function () use (&$testCopies): array {
    return $testCopies;
};
$body = 'Integration message body ' . $token;
$settings = new EmailRedirectSettings();
try {
    // Route only this PHP request to a real disposable option; other workers are unaffected.
    add_filter('pre_option_' . EmailRedirectSettings::OPTION, $redirectSettings);
    add_filter('pre_option_' . EmailRedirectSettings::COPIES_OPTION, $copySettings);
    register_setting($group, $option, ['type' => 'array', 'sanitize_callback' => $registration['sanitize_callback']]);
    add_action('phpmailer_init', $guard, PHP_INT_MAX);

    $roles = wp_roles()->role_names;
    $officer = array_keys(array_filter($roles, static fn(string $name): bool => strcasecmp($name, 'Officer') === 0));
    $roleText = "Administrator" . ($officer !== [] ? "\nOfficer" : '');
    update_option($option, ['enabled' => 1, 'address' => $destination,
        'allowed_emails' => strtoupper($allowedEmails) . "\n" . $allowedEmails, 'allowed_roles' => $roleText], false);
    $saved = get_option($option);
    checkRedirectIntegration($saved['allowed_emails'] === [$allowedEmails] && in_array('administrator', $saved['allowed_roles'], true),
            'Real Settings API validation saves and deduplicates allowed recipients');
    if ($officer !== []) {
        checkRedirectIntegration(in_array($officer[0], $saved['allowed_roles'], true),
                'Officer role name resolves to its registered role slug');
    }
    checkRedirectIntegration($settings->get() === $saved, 'Configuration reads the saved option values');
    $beforeInvalid = $saved;
    update_option($option, ['enabled' => 1, 'address' => 'invalid'], false);
    checkRedirectIntegration(get_option($option) === $beforeInvalid && get_settings_errors(EmailRedirectSettings::OPTION) !== [],
            'Invalid settings keep the saved configuration and report an error');

    $admins = get_users(['role' => 'administrator', 'number' => 1]);
    checkRedirectIntegration($admins !== [], 'An existing administrator is available for Allowed Roles testing');
    $adminEmail = strtolower($admins[0]->user_email);
    wp_set_current_user($admins[0]->ID);
    $_GET['tab'] = 'global-copies';
    ob_start();
    $adapter->handleRender();
    $html = (string) ob_get_clean();
    checkRedirectIntegration(str_contains($html, 'tab=global-copies" class="nav-tab nav-tab-active"')
            && str_contains($html, EmailRedirectSettings::COPIES_OPTION . '[bcc]')
            && str_contains($html, 'name="_wpnonce"'), 'Copy renders its settings and security fields');

    $_GET['tab'] = 'redirection';
    ob_start();
    $adapter->handleRender();
    $html = (string) ob_get_clean();
    unset($_GET['tab']);
    checkRedirectIntegration(str_contains($html, 'name="_wpnonce"') && str_contains($html, '[allowed_roles]')
            && str_contains($html, 'Administrator'), 'Configuration form renders saved roles and Settings API security fields');

    unset($_GET['tab']);
    ob_start();
    $adapter->handleRender();
    $html = (string) ob_get_clean();
    unset($_GET['tab']);
    checkRedirectIntegration(str_contains($html, 'tab=status" class="nav-tab nav-tab-active"')
            && str_contains($html, $destination) && str_contains($html, 'Administrator')
            && strpos($html, 'tab=status') < strpos($html, 'tab=global-copies')
            && !str_contains($html, '<form'), 'Status appears first and opens by default with a read-only summary');

    $ordinary = 'ordinary-' . $token . '@example.invalid';
    checkRedirectIntegration(wp_mail($ordinary, $token . ' ordinary', $body,
        ['Cc: cc-' . $token . '@example.invalid', 'Bcc: bcc-' . $token . '@example.invalid']),
        'WP Mail SMTP accepts the ordinary redirection test');
    checkRedirectIntegration(wp_mail([$ordinary, $allowedEmails], $token . ' mixed', $body,
        ['Cc: ' . $adminEmail]), 'WP Mail SMTP accepts recipients in Allowed Emails and Allowed Roles');
    checkRedirectIntegration(wp_mail($allowedEmails, $token . ' allowed', $body),
        'WP Mail SMTP accepts an entirely allowed message');
    $blank = get_option($option);
    $blank['address'] = '';
    update_option($option, $blank, false);
    checkRedirectIntegration(!wp_mail($ordinary, $token . ' suppressed', $body),
        'Blank Redirect email suppresses non-allowed messages before SMTP');
    checkRedirectIntegration(wp_mail([$ordinary, $allowedEmails], $token . ' blank-allowed', $body),
        'Blank Redirect email still delivers to allowed recipients');
    $disabled = get_option($option);
    $disabled['enabled'] = false;
    update_option($option, $disabled, false);
    checkRedirectIntegration(wp_mail($ordinary, $token . ' disabled', $body),
        'WP Mail SMTP accepts a message with redirect disabled');

    $testCopies = ['cc' => [$globalCc], 'bcc' => [$globalBcc]];
    checkRedirectIntegration(wp_mail($ordinary, $token . ' copies-disabled', $body),
        'WP Mail SMTP accepts global copies with redirect disabled');
    update_option($option, $saved, false);
    $sendTest = new ReflectionMethod($adapter, 'sendTestEmail');
    $testInput = ['test_to' => $ordinary, 'test_subject' => $token . ' copies-redirected', 'test_message' => $body];
    $result = $sendTest->invoke($adapter, $testInput);
    checkRedirectIntegration($result === ['status' => 'accepted', 'recipients' => [
        'To: ' . $destination, 'Bcc: ' . $globalBcc, 'Cc: ' . $globalCc,
    ]], 'Test Email reports the redirected To address and both global copies');
    update_option($option, $blank, false);
    $testInput['test_subject'] = $token . ' copies-suppressed';
    checkRedirectIntegration($sendTest->invoke($adapter, $testInput) === ['status' => 'blocked', 'recipients' => []],
        'Test Email reports suppression before SMTP');
    $testInput['test_to'] = 'invalid';
    checkRedirectIntegration($sendTest->invoke($adapter, $testInput) === ['status' => 'invalid', 'recipients' => []],
        'Test Email rejects invalid addresses before sending');

    $messages = [];
    for ($attempt = 0; $attempt < 20; ++$attempt) {
        $messages = redirectTestMessages($token);
        if (count($messages) >= 7) {
            break;
        }
        usleep(100000);
    }
    checkRedirectIntegration(count($messages) === 7, 'MailHog captured all seven delivered messages through actual SMTP');
    $byCase = [];
    foreach ($messages as $message) {
        $subject = $message['Content']['Headers']['Subject'][0] ?? '';
        foreach (['ordinary', 'mixed', 'allowed', 'disabled', 'blank-allowed', 'copies-disabled', 'copies-redirected'] as $case) {
            if (str_ends_with($subject, $token . ' ' . $case)) {
                $byCase[$case] = $message;
            }
        }
    }
    checkRedirectIntegration(count($byCase) === 7, 'Each test message has the expected subject suffix');
    checkRedirectIntegration(redirectEnvelope($byCase['ordinary']) === [$destination],
            'Actual SMTP envelope removes original To, Cc, and Bcc recipients');
    checkRedirectIntegration($byCase['ordinary']['Content']['Headers']['Subject'][0] === '[' . $ordinary . '] ' . $token . ' ordinary',
            'Delivered subject includes the original recipient prefix');
    $mixedExpected = [$destination, $allowedEmails, $adminEmail];
    sort($mixedExpected);
    checkRedirectIntegration(redirectEnvelope($byCase['mixed']) === $mixedExpected,
            'Actual SMTP envelope preserves recipients in Allowed Emails and Allowed Roles alongside the redirect address');
    checkRedirectIntegration(($byCase['mixed']['Content']['Headers']['Cc'][0] ?? '') === $adminEmail,
            'Recipient in Allowed Roles retains its Cc header position');
    checkRedirectIntegration(redirectEnvelope($byCase['allowed']) === [$allowedEmails]
            && $byCase['allowed']['Content']['Headers']['Subject'][0] === $token . ' allowed',
            'Entirely allowed email retains its recipient and subject');
    checkRedirectIntegration(redirectEnvelope($byCase['disabled']) === [$ordinary]
            && $byCase['disabled']['Content']['Headers']['Subject'][0] === $token . ' disabled',
            'Disabled redirect delivers to the original recipient with the unchanged subject');
    checkRedirectIntegration(redirectEnvelope($byCase['blank-allowed']) === [$allowedEmails],
            'Blank Redirect email sends only to allowed recipients and adds no redirect destination');
    foreach (['copies-disabled' => $ordinary, 'copies-redirected' => $destination] as $case => $recipient) {
        $expected = [$recipient, $globalCc, $globalBcc];
        sort($expected);
        $headers = $byCase[$case]['Content']['Headers'];
        checkRedirectIntegration(redirectEnvelope($byCase[$case]) === $expected
                && ($headers['Cc'][0] ?? '') === $globalCc && empty($headers['Bcc']),
                'SMTP delivers both global copies and keeps Bcc out of message headers for ' . $case);
    }
    foreach ($messages as $message) {
        checkRedirectIntegration(str_contains($message['Content']['Body'], $body), 'Delivered body is preserved');
    }
} finally {
    remove_filter('pre_option_' . EmailRedirectSettings::COPIES_OPTION, $copySettings);
    remove_action('phpmailer_init', $guard, PHP_INT_MAX);
    remove_filter('pre_option_' . EmailRedirectSettings::OPTION, $redirectSettings);
    unregister_setting($group, $option);
    delete_option($option);
    wp_set_current_user($originalUser);
    foreach (redirectTestMessages($token) as $message) {
        redirectMailHog('/api/v1/messages/' . rawurlencode($message['ID']), 'DELETE');
    }
}
echo "PASS: Disposable settings and test messages cleaned up\n";
