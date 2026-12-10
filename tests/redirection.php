<?php

/**
 * Joup Email Redirect
 *
 * Verify recipient redirection, suppression, allow lists, subject prefixes, and settings validation.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

/** Run with: php plugins/joup-email-redirect/tests/redirection.php */
require __DIR__ . '/compat.php';
require dirname(__DIR__) . '/plugin/vendor/autoload.php';

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\Events\Events;
use JOUP\EmailRedirect\UI;
use JOUP\EmailRedirect\Infrastructure\Mail\Redirect\EmailRedirect;
use JOUP\EmailRedirect\Ui\Flow\Configuration\Endpoint\Render\EmailRedirectConfigurationRenderer;
use JOUP\EmailRedirect\WP\Ui\Flow\Configuration\WpEmailRedirectSettingsUI;
use JOUP\EmailRedirect\Ui\Flow\Configuration\EmailRedirectSettingsUIController;

/** Return controlled WordPress option data. */
function get_option(string $name, $default = false) {
    if ($name === EmailRedirectSettings::OPTION) {
        return $GLOBALS['savedSettings'] ?? $default;
    }
    if ($name === EmailRedirectSettings::COPIES_OPTION) {
        return $GLOBALS['savedCopies'] ?? $default;
    }
    return $default;
}

/** Validate addresses without loading WordPress. */
function is_email(string $address) {
    return filter_var($address, FILTER_VALIDATE_EMAIL);
}

/** Record settings validation errors. */
function add_settings_error(string $option, string $code, string $message): void {
    $GLOBALS['errors'][] = $message;
}

/** Capture the WordPress filter registration for verification. */
function add_filter(string $hook, callable $callback, int $priority = 10): void {
    $GLOBALS['filters'][$hook] = [$hook, $callback, $priority];
}

function do_action(string $hook): void {}

/** Assert a behavior and report it. */
function check(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

define('JOUP_EMAIL_REDIRECT_PLATFORM', 'wp');
$settings = new EmailRedirectSettings();
$settingsAdapter = new WpEmailRedirectSettingsUI($settings, new EmailRedirectSettingsUIController($settings), UI::create());
$adapter = EmailRedirect::create($settings);
Events::create()->filter(Events::OUTGOING_MAIL, [$adapter, 'redirect']);
check($GLOBALS['filters']['wp_mail'][0] === 'wp_mail' && $GLOBALS['filters']['wp_mail'][2] === PHP_INT_MAX, 'Redirection runs late in the WordPress mail filter');
$mail = [
    'to' => ['member@example.com', 'family@example.com'],
    'subject' => 'Application reminder', 'message' => '<p>Please submit.</p>',
    'headers' => "From: Site <site@example.com>\r\nCc: cc@example.com\r\n\tsecond@example.com\r\nbCc: hidden@example.com\r\nReply-To: officer@example.com\r\nContent-Type: text/html; charset=UTF-8",
    'attachments' => ['/tmp/application.pdf'],
];
check($adapter->redirect($mail) === $mail, 'Fresh installation leaves outgoing email unchanged');
$GLOBALS['savedSettings'] = ['enabled' => true, 'address' => 'test@example.com'];
$result = ($GLOBALS['filters']['wp_mail'][1])($mail);
check($result['to'] === 'test@example.com', 'All original To recipients are replaced by one destination');
check($result['headers'] === ['From: Site <site@example.com>', 'Reply-To: officer@example.com', 'Content-Type: text/html; charset=UTF-8'], 'Cc, Bcc, and folded recipient lines are removed while other headers survive');
check($result['message'] === $mail['message'] && $result['attachments'] === $mail['attachments'], 'Message and attachments are preserved');
$mail['headers'] = [' Cc: cc@example.com', "Bcc: hidden@example.com\n another@example.com", 'To: original@example.com', 'X-Custom: retained'];
check($adapter->redirect($mail)['headers'] === ['X-Custom: retained'], 'Array headers and leading-whitespace recipient headers cannot leak original recipients');
unset($mail['headers']);
check($adapter->redirect($mail)['headers'] === [], 'Messages without headers are supported');
$GLOBALS['savedSettings']['enabled'] = false;
check($adapter->redirect($mail) === $mail, 'Disabling redirection restores normal delivery');
$old = $settings->get();
foreach ([['enabled' => 1, 'address' => 'a@example.com,b@example.com'], ['enabled' => 1, 'address' => "test@example.com\r\nBcc: other@example.com"]] as $invalid) {
    check($settingsAdapter->sanitize($invalid) === $old, 'Invalid destination settings retain the previous configuration');
}
check($settingsAdapter->sanitize(['enabled' => 1, 'address' => ' test@example.com ']) === ['enabled' => true, 'address' => 'test@example.com', 'allowed_emails' => [], 'allowed_roles' => []], 'One valid trimmed destination can enable redirection');
$GLOBALS['savedSettings'] = ['enabled' => true, 'address' => 'invalid'];
try {
    $adapter->redirect($mail);
    throw new LogicException('Invalid enabled configuration sent to original recipients.');
} catch (RuntimeException $expected) {
    check(true, 'Corrupt enabled configuration cannot deliver to original recipients');
}
$html = (new EmailRedirectConfigurationRenderer())->render(['enabled' => true, 'address' => 'test@example.com'], '/options.php', '<input name="nonce">');
check(str_contains($html, 'name="UpEmailRedirect_settings[address]"') && str_contains($html, 'value="test@example.com"') && str_contains($html, '<input name="nonce">'), 'Settings form includes saved destination and adapter-provided security fields');

$GLOBALS['savedSettings'] = ['enabled' => true, 'address' => 'test@example.com', 'allowed_emails' => ['officer@example.com', 'contact@example.com', 'private@example.com']];
$mixed = [
    'to' => ['Officer <OFFICER@example.com>', 'ordinary@example.com'],
    'subject' => 'Mixed recipients', 'message' => 'Unchanged',
    'headers' => "Cc: contact@example.com, other@example.com\r\nBcc: private@example.com, hidden@example.com\r\nReply-To: reply@example.com",
];
$result = $adapter->redirect($mixed);
check($result['to'] === ['officer@example.com', 'test@example.com'], 'Mixed recipients preserve the allowed To address and redirect all ordinary addresses once');
check($result['headers'] === ['Cc: contact@example.com', 'Bcc: private@example.com', 'Reply-To: reply@example.com'], 'Allowed Cc and Bcc recipients retain their original privacy positions');
$mixed['to'] = 'officer@example.com';
$mixed['headers'] = ['Cc: contact@example.com', 'Bcc: private@example.com'];
$result = $adapter->redirect($mixed);
check($result['to'] === 'officer@example.com' && !str_contains(json_encode($result), 'test@example.com'), 'An entirely allowed message does not add the redirect address');
$mixed['to'] = [];
$mixed['headers'] = ["Bcc: private@example.com,\r\n contact@example.com, ordinary@example.com"];
$result = $adapter->redirect($mixed);
check($result['to'] === 'test@example.com' && $result['headers'] === ['Bcc: private@example.com, contact@example.com'], 'Folded Bcc headers preserve only allowed addresses');
$mixed['to'] = '"Other, Name" <officer@example.com>';
$mixed['headers'] = [];
check($adapter->redirect($mixed)['to'] === 'officer@example.com', 'Display-name punctuation cannot introduce unintended recipient addresses');
$valid = $settingsAdapter->sanitize(['enabled' => 1, 'address' => 'test@example.com', 'allowed_emails' => "OFFICER@example.com\nofficer@example.com,contact@example.com"]);
check($valid['allowed_emails'] === ['officer@example.com', 'contact@example.com'], 'Allowed Emails are validated and deduplicated without case sensitivity');
check($settingsAdapter->sanitize(['enabled' => 1, 'address' => 'test@example.com', 'allowed_emails' => 'invalid']) === $settings->get(), 'An invalid Allowed Emails entry retains previously saved settings');
$html = (new EmailRedirectConfigurationRenderer())->render($valid, '/options.php', '');
check(str_contains($html, '[allowed_emails]') && str_contains($html, "officer@example.com\ncontact@example.com"), 'Settings display Allowed Emails one address per line');

$GLOBALS['savedSettings'] = ['enabled' => true, 'address' => 'test@example.com', 'allowed_emails' => [], 'allowed_roles' => []];
$subjectMail = ['to' => 'Jane Doe <jane@example.com>', 'subject' => 'Please submit', 'message' => 'Body'];
check($adapter->redirect($subjectMail)['subject'] === '[jane@example.com] Please submit', 'Redirected subject identifies the original To address without its display name');
$subjectMail['to'] = ['first@example.com', 'second@example.com'];
check($adapter->redirect($subjectMail)['subject'] === '[first@example.com, second@example.com] Please submit', 'Multiple original To addresses appear in the subject prefix');
$GLOBALS['savedSettings']['allowed_emails'] = ['first@example.com', 'second@example.com'];
check($adapter->redirect($subjectMail)['subject'] === 'Please submit', 'Entirely allowed recipients leave the subject unchanged');
$GLOBALS['savedSettings']['enabled'] = false;
check($adapter->redirect($subjectMail)['subject'] === 'Please submit', 'Disabled redirection leaves the subject unchanged');

/** Look up controlled recipient roles without changing global user context. */
function get_user_by(string $field, string $address) {
    return $GLOBALS['recipientUsers'][strtolower($address)] ?? false;
}

/** Supply registered WordPress and Ultimate Member roles for settings validation. */
function wp_roles(): object {
    return (object) ['role_names' => ['administrator' => 'Administrator', 'um_officer' => 'Officer', 'um_devotee' => 'Devotee']];
}

$GLOBALS['recipientUsers'] = [
    'admin@example.com' => (object) ['roles' => ['administrator'], 'admin' => true],
    'officer@example.com' => (object) ['roles' => ['subscriber', 'um_officer']],
    'member@example.com' => (object) ['roles' => ['um_devotee']],
];
$GLOBALS['savedSettings'] = ['enabled' => true, 'address' => 'test@example.com', 'allowed_roles' => ['administrator', 'um_officer']];
$roleMail = ['to' => ['admin@example.com', 'member@example.com'], 'subject' => 'Role test', 'message' => 'Body', 'headers' => ['Cc: officer@example.com', 'Bcc: outside@example.com']];
$result = $adapter->redirect($roleMail);
check($result['to'] === ['admin@example.com', 'test@example.com'] && $result['headers'] === ['Cc: officer@example.com'], 'Administrators and selected UM roles bypass redirect while ordinary recipients are redirected');
$roleMail['to'] = 'officer@example.com';
$roleMail['headers'] = ['Bcc: admin@example.com'];
$result = $adapter->redirect($roleMail);
check($result['subject'] === 'Role test' && $result['to'] === 'officer@example.com' && $result['headers'] === ['Bcc: admin@example.com'], 'Messages addressed only to recipients in Allowed Roles keep their subject and recipient positions');
$GLOBALS['savedSettings']['allowed_roles'] = [];
check($adapter->redirect($roleMail)['to'] === 'test@example.com', 'Clearing Allowed Roles restores redirection for those accounts');
$validRoles = $settingsAdapter->sanitize(['enabled' => 1, 'address' => 'test@example.com', 'allowed_roles' => "Administrator\nOFFICER\num_officer"]);
check($validRoles['allowed_roles'] === ['administrator', 'um_officer'], 'Multiple role names and slugs resolve to deduplicated Allowed Roles');
check($settingsAdapter->sanitize($validRoles) === $validRoles, 'Allowed Roles supports repeated Settings API validation');
check($settingsAdapter->sanitize(['enabled' => 1, 'address' => 'test@example.com', 'allowed_roles' => 'missing_role']) === $settings->get(), 'An unknown role cannot silently enter Allowed Roles');
$html = (new EmailRedirectConfigurationRenderer())->render($validRoles, '/options.php', '', wp_roles()->role_names);
check(str_contains($html, '[allowed_roles][]') && str_contains($html, 'value="administrator" checked')
    && str_contains($html, 'value="um_officer" checked') && str_contains($html, '>Officer</label>')
    && !str_contains($html, '[allow_admins]') && !str_contains($html, 'name="UpEmailRedirect_settings[allowed_roles]"'),
    'Configuration lists roles by name with selected checkboxes and submits their slugs');
$cleared = $settingsAdapter->sanitize(['enabled' => 1, 'address' => 'test@example.com']);
check($cleared['allowed_roles'] === [], 'Unchecking every role clears Allowed Roles');
$postedRoles = $settingsAdapter->sanitize(['enabled' => 1, 'address' => 'test@example.com', 'allowed_roles' => ['administrator', 'um_officer']]);
check($postedRoles['allowed_roles'] === ['administrator', 'um_officer'], 'Checkbox array submission saves multiple selected roles');

$GLOBALS['savedSettings'] = ['enabled' => true, 'address' => '', 'allowed_emails' => ['allowed@example.com'], 'allowed_roles' => []];
$blocked = $adapter->redirect(['to' => 'ordinary@example.com', 'subject' => 'Suppressed', 'message' => 'Body']);
check($blocked['to'] === [] && $adapter->suppress(null, $blocked) === false, 'Blank redirect email suppresses non-allowed messages before transport');
$mixedBlank = $adapter->redirect(['to' => ['ordinary@example.com', 'allowed@example.com'], 'subject' => 'Mixed', 'message' => 'Body']);
check($mixedBlank['to'] === 'allowed@example.com' && $adapter->suppress(null, $mixedBlank) === null, 'Blank redirect email preserves allowed recipients and suppresses the rest');
$bccBlank = $adapter->redirect(['to' => 'ordinary@example.com', 'subject' => 'Bcc', 'message' => 'Body', 'headers' => ['Bcc: allowed@example.com']]);
check($bccBlank['to'] === [] && $bccBlank['headers'] === ['Bcc: allowed@example.com'] && $adapter->suppress(null, $bccBlank) === null, 'Allowed Bcc-only delivery remains possible with a blank redirect email');
check($adapter->suppress(true, $blocked) === true, 'Suppression preserves an earlier mail transport decision');
check($settingsAdapter->sanitize(['enabled' => 1, 'address' => ''])['address'] === '', 'Enabled redirection accepts a blank redirect email');
$GLOBALS['savedSettings']['enabled'] = false;
check($adapter->suppress(null, $blocked) === null, 'Disabled redirection does not suppress mail');

$copies = $settingsAdapter->sanitizeGlobalCopies([
    'cc' => "Copy@example.com; READER@example.com, archive@example.com",
    'bcc' => "archive@example.com\nHidden@example.com\nHIDDEN@example.com",
]);
check($copies['bcc'] === ['archive@example.com', 'hidden@example.com'], 'Global copies validate and deduplicate addresses');
check($copies['cc_enabled'] && $copies['bcc_enabled'], 'Legacy copy lists retain their enabled behavior');
$GLOBALS['savedCopies'] = ['cc' => $copies['cc'], 'bcc' => $copies['bcc']];
check($settingsAdapter->sanitizeGlobalCopies(['cc' => 'invalid']) === $copies, 'An invalid global list preserves both saved lists');
$renderer = new EmailRedirectConfigurationRenderer();
$html = $renderer->renderTabs('global-copies') . $renderer->renderGlobalCopies($copies, '/options.php', '<input name="nonce">');
check(str_contains($html, 'tab=global-copies" class="nav-tab nav-tab-active" aria-current="page">Copy</a>')
        && str_contains($html, EmailRedirectSettings::COPIES_OPTION . '[cc]')
        && str_contains($html, EmailRedirectSettings::COPIES_OPTION . '[bcc]')
        && str_contains($html, '<input name="nonce">'), 'Global Copies has a separate tab and settings form');

$GLOBALS['savedSettings'] = ['enabled' => false];
$mail = ['to' => 'reader@example.com', 'headers' => "Bcc: Hidden <hidden@example.com>\r\nX-Custom: retained"];
$result = $adapter->redirect($mail);
check($result['to'] === $mail['to'] && $result['headers'] === $mail['headers'] . "\r\nBcc: archive@example.com\r\nCc: copy@example.com",
        'Copies work independently, preserving existing roles and preferring Bcc for overlap');
$GLOBALS['savedSettings'] = ['enabled' => true, 'address' => 'test@example.com'];
$result = $adapter->redirect($mail);
check($result['to'] === 'test@example.com' && $result['headers'] === [
    'X-Custom: retained', 'Bcc: archive@example.com, hidden@example.com', 'Cc: copy@example.com, reader@example.com',
], 'Copies are applied to the final recipients after redirection');
$GLOBALS['savedSettings'] = ['enabled' => true, 'address' => ''];
$result = $adapter->redirect($mail);
check($result['headers'] === ['X-Custom: retained'] && $adapter->suppress(null, $result) === false,
        'Global copies do not revive suppressed mail');

$GLOBALS['savedSettings'] = ['enabled' => false];
foreach (['cc' => 'Bcc', 'bcc' => 'Cc'] as $disabledRole => $remainingHeader) {
    $GLOBALS['savedCopies'] = $settingsAdapter->sanitizeGlobalCopies([
        'cc' => 'cc@example.com', 'bcc' => 'bcc@example.com', $disabledRole . '_enabled' => '0',
    ]);
    check($settings->getGlobalCopies()[$disabledRole] === [$disabledRole . '@example.com']
            && !$settings->getGlobalCopies()[$disabledRole . '_enabled'],
            'Disabling Global ' . strtoupper($disabledRole) . ' preserves its addresses');
    $result = $adapter->redirect(['to' => 'reader@example.com']);
    check($result['headers'] === [$remainingHeader . ': ' . strtolower($remainingHeader) . '@example.com'],
            'Only the enabled global copy list is added to mail');
    $html = $renderer->renderGlobalCopies($settings->getGlobalCopies(), '/options.php', '');
    $name = EmailRedirectSettings::COPIES_OPTION . '[' . $disabledRole . '_enabled]';
    check(str_contains($html, 'type="hidden" name="' . $name . '" value="0"')
            && str_contains($html, 'type="checkbox" name="' . $name . '" value="1">'),
            'A disabled copy list renders an unchecked checkbox with an explicit off value');
}

$html = $renderer->renderTabs('test-email') . $renderer->renderTestEmail('/admin-post.php', 'test_action', '<input name="nonce">', 'Example & Co.', [
    'status' => 'accepted', 'recipients' => ['To: <tester@example.com>', 'Bcc: archive@example.com'], 'copied' => true,
], []);
check(str_contains($html, 'tab=test-email" class="nav-tab nav-tab-active"')
        && str_contains($html, 'name="test_to"') && str_contains($html, 'name="test_subject"')
        && str_contains($html, 'value="Test email from Example &amp; Co."')
        && str_contains($html, 'name="test_message"') && str_contains($html, '<input name="nonce">')
        && str_contains($html, 'To: &lt;tester@example.com&gt;')
        && str_contains($html, 'Bcc: archive@example.com') && str_contains($html, '<strong>Copied</strong>')
        && str_contains($html, 'Mail was sent but delivery cannot be confirmed.'), 'Test Email shows its form and escaped routing results');

$redirect = ['enabled' => true, 'address' => '', 'allowed_emails' => [], 'allowed_roles' => ['administrator']];
$copies = ['cc' => ['team@example.com'], 'bcc' => ['archive@example.com'], 'cc_enabled' => false, 'bcc_enabled' => true];
$html = $renderer->renderTabs('status') . $renderer->renderStatus($redirect, $copies, ['administrator' => 'Administrator']);
check(str_contains($html, 'tab=status" class="nav-tab nav-tab-active"')
        && str_contains($html, 'class="notice notice-error inline"')
        && str_contains($html, 'Mail is blocked except for allowed recipients.')
        && str_contains($html, 'Mail is allowed for recipients in <strong>Allowed Roles</strong>: Administrator.')
        && str_contains($html, 'Allowed mail is also copied to the <strong>Global BCC</strong> list.')
        && str_contains($html, '<details><summary>View addresses</summary>')
        && str_contains($html, '<strong>Global CC (off)</strong></dt><dd>team@example.com</dd>')
        && str_contains($html, '<strong>Global BCC</strong></dt><dd>archive@example.com</dd>')
        && !str_contains($html, '<table'), 'Status shows allowed roles and keeps saved copy addresses collapsed');
$redirect['allowed_roles'] = [];
$html = $renderer->renderStatus($redirect, $copies, []);
check(str_contains($html, 'class="notice notice-error inline"')
        && str_contains($html, '<strong>Mail is blocked.</strong>')
        && str_contains($html, 'Blocking also stops copies to the enabled <strong>Global BCC</strong> list.'),
        'Status identifies when all mail is blocked');
$redirect['address'] = 'test@example.com';
$copies['cc_enabled'] = true;
$redirect['allowed_emails'] = ['member@example.com'];
$redirect['allowed_roles'] = ['administrator', 'editor'];
$html = $renderer->renderStatus($redirect, $copies, ['administrator' => 'Administrator', 'editor' => 'Editor']);
check(str_contains($html, 'class="notice notice-warning inline"')
        && str_contains($html, '<strong>Mail is redirected to test@example.com.</strong></p>'
            . '<p>Mail is allowed for recipients in <strong>Allowed Emails</strong>.</p>'
            . '<p>Mail is allowed for recipients in <strong>Allowed Roles</strong>: Administrator, Editor.</p>')
        && str_contains($html, 'Allowed mail is also copied to the <strong>Global CC</strong> and <strong>Global BCC</strong> lists.')
        && str_contains($html, '<strong>Allowed Emails</strong></dt><dd>member@example.com</dd>'),
        'Status highlights redirection in yellow and summarizes both active copy lists');
$redirect['enabled'] = false;
$html = $renderer->renderStatus($redirect, $copies, []);
check(str_contains($html, 'class="notice notice-success inline"')
        && str_contains($html, '<strong>Mail is allowed.</strong>')
        && !str_contains($html, 'Mail is allowed for recipients in <strong>Allowed Emails</strong>.'),
        'Status identifies normal delivery when redirection is off');

$redirect['enabled'] = true;
$redirect['address'] = 'not-an-address';
$html = $renderer->renderStatus($redirect, $copies, []);
check(str_contains($html, 'class="notice notice-error inline"')
        && str_contains($html, 'Redirect To contains an invalid address.')
        && !str_contains($html, 'Mail is allowed for recipients in <strong>Allowed Emails</strong>.')
        && str_contains($html, 'Blocking also stops copies to the enabled <strong>Global CC</strong> and <strong>Global BCC</strong> lists.'),
        'Status shows that an invalid enabled redirect stops mail and copies even with allowed recipients');

$redirect['enabled'] = false;
$copies['cc_enabled'] = false;
$copies['bcc'] = [];
$html = $renderer->renderStatus($redirect, $copies, []);
check(str_contains($html, 'Allowed mail is not copied.')
        && !str_contains($html, 'Allowed mail is also copied'),
        'Status shows when neither copy list has active addresses');

$html = $renderer->renderTestEmail('/admin-post.php', 'test_action', '', 'Example', [], [
    'to' => 'tester@example.com', 'subject' => 'Hello "team"', 'message' => "First line\n</textarea>",
]);
check(str_contains($html, 'value="tester@example.com"')
        && str_contains($html, 'value="Hello &quot;team&quot;"')
        && str_contains($html, "First line\n&lt;/textarea&gt;</textarea>"),
        'Test Email repopulates saved values and escapes the subject and message');

$html = $renderer->renderTestEmail('/admin-post.php', 'test_action', '', 'Example', ['status' => 'blocked'], []);
check(str_contains($html, '<div class="notice notice-info"><p>The test email was blocked before sending.</p>'),
        'Test Email reports blocked delivery as an informational result');

$html = $renderer->renderTestEmail('/admin-post.php', 'test_action', '', 'Example', [
    'status' => 'accepted', 'recipients' => ['To: redirect@example.com'],
    'original_to' => 'tester@example.com', 'original_gets_copy' => false,
], []);
check(str_contains($html, 'Mail to the original To address (tester@example.com) was blocked.'),
        'Test Email explains when a redirect excludes the original recipient');

$html = $renderer->renderActivity([[
    'time' => '2026-12-06 12:00:00', 'outcome' => 'Accepted', 'details' => 'The mailer completed the send.',
    'activity_id' => null, 'recipients' => [],
]], ['accepted' => 'Accepted'], '');
check(str_contains($html, '<td>Mail was sent.</td>')
        && str_contains($html, '<th scope="col">Result<sup>*</sup></th>')
        && str_contains($html, '</table><p class="description" style="margin-top:16px;">* Accepted means the configured sending mail server accepted the mail from WordPress. MailDirector cannot confirm delivery to the recipient’s inbox.</p>')
        && !str_contains($html, 'Mail was sent but delivery cannot be confirmed.')
        && !str_contains($html, 'The mailer completed the send.'),
        'Activity keeps accepted entries brief and explains delivery once below the table');

$html = $renderer->renderTabs('support') . $renderer->renderSupport('5.9', '7.4.28', '5.6.0');
check(strpos($html, 'tab=test-email') < strpos($html, 'tab=support')
        && substr_count($html, 'dashicons-yes') === 3 && !str_contains($html, 'notice-error')
        && str_contains($html, 'Before requesting support, verify that your system meets all minimum requirements.'),
        'Support is the last tab and marks the minimum MySQL stack as supported');
$html = $renderer->renderSupport('7.2', '8.3', '5.5.5-10.6.24-MariaDB');
check(str_contains($html, '<th scope="row">MariaDB</th><td>10.6</td><td>10.6.24</td>')
        && substr_count($html, 'dashicons-yes') === 3,
        'Support uses the actual MariaDB version when the client prepends 5.5.5');
$html = $renderer->renderSupport('5.8', '7.3.33', '10.5.29-MariaDB');
check(substr_count($html, 'dashicons-no') === 3 && str_contains($html, 'is not supported.'),
        'Support marks every version below the minimum and shows the unsupported warning');

$html = $renderer->renderSupport('5.9', '7.4.28', '5.5.62');
check(str_contains($html, '<th scope="row">MySQL</th><td>5.6</td><td>5.5.62</td>')
        && substr_count($html, 'dashicons-no') === 1 && str_contains($html, 'is not supported.'),
        'Support marks MySQL 5.5 as below the database minimum');

$activityQuery = new class extends \JOUP\EmailRedirect\Application\Mail\Activity\EmailActivityQuery {
    public array $filters = [];

    public function recent(string $outcome): array {
        $this->filters[] = $outcome;
        return [];
    }
};
$activityAction = new \JOUP\EmailRedirect\Ui\Flow\Configuration\Endpoint\Action\EmailActivityAction($activityQuery);
$activityController = new EmailRedirectSettingsUIController($settings, $activityAction);
$activityController->render('support', ['wordpressVersion' => '6.2', 'databaseServer' => '8.0.0']);
check($activityQuery->filters === [], 'Rendering a different tab leaves Activity storage untouched');
$activityController->render('status', ['roles' => [], 'filter' => 'failed']);
$activityController->render('status', ['roles' => [], 'filter' => ['failed']]);
check($activityQuery->filters === ['failed', ''], 'The Status tab uses the shared Activity action and validates its outcome filter');
