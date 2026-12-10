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
use JOUP\EmailRedirect\WP\Mail\Activity\WpEmailActivity;
use JOUP\EmailRedirect\Infrastructure\Mail\Redirect\EmailRedirect;
use JOUP\EmailRedirect\Info\Version;
use JOUP\EmailRedirect\Installer\Package\MailDirectorInstaller;
use JOUP\EmailRedirect\Installer\Package\Info\Version as PackageVersion;
use JOUP\EmailRedirect\Ui\Flow\Configuration\EmailRedirectSettingsUI;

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
function redirectMailHog(string $path, string $method = 'GET') {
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
        if (is_array($fn) && $fn[0] instanceof EmailRedirectSettingsUI && $fn[1] === 'registerSettings') {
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
$testFields = [];
$testFieldsOption = 'joup_maildirector_test_fields';
$testFieldsKey = $GLOBALS['wpdb']->get_blog_prefix() . $testFieldsOption;
$captureTestFields = static function ($result, $userId, $key, $values) use ($testFieldsKey, &$testFields) {
    if ($key !== $testFieldsKey) {
        return $result;
    }
    $testFields = $values;
    return true;
};
$readTestFields = static function () use (&$testFields): array {
    return $testFields;
};
$flushActivity = null;
foreach (($wp_filter['shutdown']->callbacks[PHP_INT_MAX] ?? []) as $callback) {
    $function = $callback['function'];
    if (is_array($function) && $function[0] instanceof WpEmailActivity && $function[1] === 'flush') {
        $flushActivity = $function;
        break;
    }
}
checkRedirectIntegration(is_callable($flushActivity), 'Activity persistence is registered for shutdown');
$activityTable = $GLOBALS['wpdb']->prefix . WpEmailActivity::TABLE_SUFFIX;
$schemaOption = 'pre_option_' . Version::SCHEMA_OPTION;
$schemaUpdate = 'pre_update_option_' . Version::SCHEMA_OPTION;
$schemaReady = false;
$legacyActivityId = 0;
$readSchema = static function () use (&$schemaReady): string {
    return $schemaReady ? PackageVersion::getSchemaVersion() : '0';
};
$markSchema = static function ($newValue, $oldValue) use (&$schemaReady) {
    $schemaReady = $newValue === PackageVersion::getSchemaVersion();
    return $oldValue;
};
$useTemporaryActivity = static function (string $query) use ($activityTable): string {
    $create = "CREATE TABLE IF NOT EXISTS `$activityTable`";
    return str_starts_with($query, $create) ? 'CREATE TEMPORARY ' . substr($query, 7) : $query;
};
try {
    add_filter('query', $useTemporaryActivity);
    add_filter($schemaOption, $readSchema);
    add_filter($schemaUpdate, $markSchema, 10, 2);
    register_post_type('joup_mail_activity', ['public' => false]);
    $legacyActivityId = wp_insert_post([
        'post_type' => 'joup_mail_activity', 'post_status' => 'private',
        'post_title' => 'blocked', 'post_content' => $token . ' legacy activity',
    ]);
    (new MailDirectorInstaller())->run();
    $migrated = (new WpEmailActivity())->recent('blocked');
    checkRedirectIntegration($schemaReady && $legacyActivityId > 0
            && $migrated[0]['details'] === $token . ' legacy activity'
            && $migrated[0]['recipients'] === [],
            'The dedicated activity table is initialized and imports older records');
    $GLOBALS['wpdb']->query("DELETE FROM `$activityTable`");
    add_filter('update_user_metadata', $captureTestFields, 10, 4);
    add_filter('get_user_option_' . $testFieldsOption, $readTestFields);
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
            && !str_contains($html, '<form method="post"'), 'Status appears first and opens by default with a read-only summary');

    $_GET['tab'] = 'support';
    ob_start();
    $adapter->handleRender();
    $html = (string) ob_get_clean();
    unset($_GET['tab']);
    checkRedirectIntegration(str_contains($html, 'tab=support" class="nav-tab nav-tab-active"')
            && str_contains($html, get_bloginfo('version')) && str_contains($html, PHP_VERSION)
            && substr_count($html, 'dashicons-yes') === 3 && !str_contains($html, 'is not supported.'),
            'Support shows passing requirements for the actual WordPress server');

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
    if (PHP_VERSION_ID < 80100) {
        $sendTest->setAccessible(true);
    }
    $testInput = ['test_to' => $ordinary, 'test_subject' => $token . ' copies-redirected', 'test_message' => $body];
    $result = $sendTest->invoke($adapter, $testInput);
    $redirectActivityId = $result['activity_id'] ?? '';
    unset($result['activity_id']);
    checkRedirectIntegration(wp_is_uuid($redirectActivityId, 4) && $result === ['status' => 'accepted', 'recipients' => [
        'To: ' . $destination, 'CC: ' . $globalCc, 'BCC: ' . $globalBcc,
    ], 'copied' => true, 'original_to' => $ordinary, 'original_gets_copy' => false],
        'Test Email reports that the original To address was excluded and shows the redirect and both copies');
    update_option($option, $blank, false);
    $testInput['test_subject'] = $token . ' copies-suppressed';
    $blockedResult = $sendTest->invoke($adapter, $testInput);
    $blockedActivityId = $blockedResult['activity_id'] ?? '';
    unset($blockedResult['activity_id']);
    checkRedirectIntegration(wp_is_uuid($blockedActivityId, 4) && $blockedResult === ['status' => 'blocked', 'recipients' => []],
        'Test Email reports suppression before SMTP and shows its activity ID');
    $testInput['test_to'] = 'invalid';
    checkRedirectIntegration($sendTest->invoke($adapter, $testInput) === ['status' => 'invalid', 'recipients' => []],
        'Test Email rejects invalid addresses before sending');
    $_GET['tab'] = 'test-email';
    ob_start();
    $adapter->handleRender();
    $html = (string) ob_get_clean();
    unset($_GET['tab']);
    checkRedirectIntegration($testFields === ['to' => $ordinary, 'subject' => $token . ' copies-suppressed', 'message' => $body]
            && str_contains($html, 'value="' . $ordinary . '"')
            && str_contains($html, 'value="' . $token . ' copies-suppressed"')
            && str_contains($html, '>' . $body . '</textarea>'),
            'Test Email restores the last valid submission after a blocked or invalid attempt');

    do_action('wp_mail_failed', new WP_Error('wp_mail_failed', 'SMTP rejected reporter@example.invalid', [
        'to' => [$ordinary], 'headers' => ['Cc: ' . $globalCc, 'Bcc: ' . $globalBcc],
    ]));
    $activity = new WpEmailActivity();
    checkRedirectIntegration($activity->recent('') === [], 'Send outcomes are collected before any activity write');
    $flushActivity();
    $failures = $activity->recent('failed');
    $accepted = $activity->recent('accepted');
    $blocked = $activity->recent('blocked');
    $expectedRecipients = ['To' => [$destination], 'CC' => [$globalCc], 'BCC' => [$globalBcc]];
    checkRedirectIntegration(count($accepted) === 7 && $accepted[0]['recipients'] === $expectedRecipients
            && count(array_unique(array_column($accepted, 'activity_id'))) === 7
            && $accepted[0]['activity_id'] === $redirectActivityId
            && count($blocked) === 2 && $blocked[0]['recipients']['To'] === [$ordinary]
            && $blocked[0]['activity_id'] === $blockedActivityId
            && count($failures) === 1 && $failures[0]['details'] === 'SMTP rejected [address]'
            && $failures[0]['recipients'] === ['To' => [$ordinary], 'CC' => [$globalCc], 'BCC' => [$globalBcc]],
            'Activity stores and filters outcomes with To, CC, and BCC details');
    $_GET['mail_outcome'] = 'failed';
    ob_start();
    $adapter->handleRender();
    $html = (string) ob_get_clean();
    unset($_GET['mail_outcome']);
    checkRedirectIntegration(str_contains($html, 'Recent Email Activity')
            && str_contains($html, 'value="failed" selected')
            && str_contains($html, 'SMTP rejected [address]')
            && str_contains($html, '<strong>To:</strong> ' . $ordinary)
            && str_contains($html, '<strong>CC:</strong> ' . $globalCc)
            && str_contains($html, '<strong>BCC:</strong> ' . $globalBcc)
            && !str_contains($html, 'Mail was sent but delivery cannot be confirmed.'),
            'Status filters the activity table and displays recipient roles');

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
        checkRedirectIntegration(str_contains($message['Content']['Body'], $body)
                && !in_array('x-joup-email-director-activity-id',
                    array_map('strtolower', array_keys($message['Content']['Headers'])), true),
                'Delivered body is preserved and the internal activity ID stays out of SMTP headers');
    }
    $tracker = new WpEmailActivity();
    $first = $tracker->assignAttemptId(['to' => $ordinary, 'subject' => 'Same subject', 'message' => $body,
        'headers' => ['Cc: ' . $globalCc]]);
    $second = $tracker->assignAttemptId(['to' => $ordinary, 'subject' => 'Same subject', 'message' => $body,
        'headers' => ['Bcc: ' . $globalBcc]]);
    $firstId = WpEmailActivity::attemptId($first);
    $secondId = WpEmailActivity::attemptId($second);
    $tracker->observe(null, $first);
    $tracker->observe(null, $second);
    $tracker->failed(new WP_Error('wp_mail_failed', 'First error', [
        'headers' => ['X-Joup-Email-Director-Activity-ID' => $firstId],
    ]));
    $tracker->failed(new WP_Error('wp_mail_failed', 'Second error', [
        'headers' => ['X-Joup-Email-Director-Activity-ID' => $secondId],
    ]));
    $tracker->flush();
    $failures = $tracker->recent('failed');
    checkRedirectIntegration($firstId !== $secondId && $failures[0]['activity_id'] === $secondId
            && $failures[0]['recipients']['BCC'] === [$globalBcc] && $failures[1]['activity_id'] === $firstId
            && $failures[1]['recipients']['CC'] === [$globalCc],
            'Identical subjects and bodies retain separate activity IDs and recipient details');

    update_option($option, $disabled, false);
    $writes = 0;
    $throwOnWrite = false;
    $erasers = apply_filters('wp_privacy_personal_data_erasers', []);
    $erase = $erasers['joup-maildirector-activity']['callback'];
    do_action('wp_mail_failed', new WP_Error('wp_mail_failed', 'SMTP rejected the message', [
        'to' => [$ordinary, $destination],
        'headers' => ['Cc: ' . strtoupper($ordinary) . ', ' . $globalCc, 'Bcc: ' . $ordinary . ', ' . $globalBcc],
    ]));
    $flushActivity();
    $beforeErasure = $activity->recent('failed')[0];
    $erasure = $erase(strtoupper($ordinary), 1);
    $afterErasure = $activity->recent('failed')[0];
    checkRedirectIntegration($erasure === ['items_removed' => true, 'items_retained' => false, 'messages' => [], 'done' => true]
            && $afterErasure['recipients'] === ['To' => [$destination], 'CC' => [$globalCc], 'BCC' => [$globalBcc]]
            && array_replace($afterErasure, ['recipients' => $beforeErasure['recipients']]) === $beforeErasure
            && $erase($ordinary, 1) === ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true],
            'WordPress privacy erasure removes the address from every recipient role and preserves the mail outcome');

    $failActivityWrite = static function (string $sql) use ($activityTable, &$writes, &$throwOnWrite): string {
        if (str_starts_with($sql, "INSERT INTO `$activityTable`")) {
            ++$writes;
            if ($throwOnWrite) {
                throw new RuntimeException('Simulated activity write exception');
            }
            return 'INSERT INTO `joup_test_activity_nonexistent` (missing) VALUES (1)';
        }
        return $sql;
    };
    add_filter('query', $failActivityWrite);
    try {
        $subject = $token . ' failed-log';
        checkRedirectIntegration(wp_mail($ordinary, $subject, $body) && $writes === 0,
            'Mail sends before the activity database is accessed');
        $flushActivity();
        $delivered = array_filter(redirectTestMessages($token), static fn(array $mail): bool =>
            ($mail['Content']['Headers']['Subject'][0] ?? '') === $subject);
        checkRedirectIntegration($writes === 1 && count($delivered) === 1,
            'A failed activity database write leaves the SMTP send successful');
        $throwOnWrite = true;
        $previousSuppression = $GLOBALS['wpdb']->suppress_errors;
        checkRedirectIntegration(wp_mail($ordinary, $token . ' thrown-log', $body),
            'Mail sends successfully when its activity write will throw');
        $flushActivity();
        checkRedirectIntegration($writes === 2 && $GLOBALS['wpdb']->suppress_errors === $previousSuppression,
            'An activity exception is contained and the database error setting is restored');
    } finally {
        remove_filter('query', $failActivityWrite);
    }
} finally {
    if ($legacyActivityId > 0) {
        wp_delete_post($legacyActivityId, true);
    }
    unregister_post_type('joup_mail_activity');
    remove_filter('query', $useTemporaryActivity);
    remove_filter($schemaOption, $readSchema);
    remove_filter($schemaUpdate, $markSchema);
    $GLOBALS['wpdb']->query("DROP TEMPORARY TABLE IF EXISTS `$activityTable`");
    remove_filter('update_user_metadata', $captureTestFields);
    remove_filter('get_user_option_' . $testFieldsOption, $readTestFields);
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
