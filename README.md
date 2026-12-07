# Joup MailDirector

**Test WordPress email safely, and keep a copy of everything your site sends.**

Staging sites shouldn't email real customers, and live sites should be able to show what they sent. MailDirector handles both, using the mail setup you already have, including WP Mail SMTP.

- **Redirect** WordPress mail to a test inbox. Each redirected subject shows who the message was meant for. For example, `[customer@example.com] Order confirmed`.
- **Let selected people through** by email address or WordPress role, so staff can pilot a change while everyone else's mail goes to the test inbox.
- **Block all outgoing WordPress mail** on a staging copy of your site.
- **Archive** outgoing messages, attachments included, by copying them to an inbox you control.

<!-- Screenshot: Settings → Joup MailDirector → Redirect tab -->

### Why not a mail-logging plugin?

A mail log can help you look up messages in WordPress. MailDirector sends full copies to an inbox you can search with your regular email app. You can open the attachments and keep the copies under your mailbox's retention rules. MailDirector also lets you control who receives messages during a test.

## Install

**Requires WordPress 5.9+, PHP 7.4+, and MySQL 5.6+ or MariaDB 10.6+.**

1. In WordPress, go to **Plugins → Add New → Upload Plugin**, upload the plugin ZIP, and activate it.
2. Open **Settings → Joup MailDirector**.
3. Follow one of the recipes below.

## Recipes

### Test mail on a staging site

1. On the **Redirect** tab, enter an inbox you control under **Redirect To**.
2. Leave **Allowed Emails** and **Allowed Roles** empty.
3. Turn on redirection and save.
4. Place a test order or request a password reset, then check the test inbox.

The subject starts with the original To addresses, so you can see who would have received the message.

> **Important:** Redirection applies while MailDirector is active and loaded. If it is deactivated or fails to load, WordPress can send mail to the original recipients. Check that MailDirector is active before running tests on a copy of a live site.

### Block all outgoing WordPress mail

1. On the **Redirect** tab, turn on redirection.
2. Leave **Redirect To**, **Allowed Emails**, and **Allowed Roles** empty, and save.

MailDirector discards messages in this setup. This is useful right after you copy a live site to staging, before you've set up a test inbox.

### Keep an archive of live mail

1. Open the **Copy** tab.
2. Enter your archive address under **Global BCC**, check **Enable Global BCC**, and save.

Your archive gets a copy of each outgoing WordPress message and its attachments, even when redirection is off. Use **Global BCC** to keep the archive address hidden. Use **Global CC** when recipients should see the address and be able to reply to it, such as a shared support inbox.

### Check a report of missing mail

When a customer says an order email never arrived, search your archive for their address or order number. The copy shows when the site sent the message, what it said, and who it was addressed to.

Check your mail provider's delivery logs to see whether the customer's mail server accepted their copy.

### Run a pilot with selected staff

1. On the **Redirect** tab, enter a test address under **Redirect To** for everyone else's mail.
2. Add staff addresses under **Allowed Emails**, or select a role such as Editor under **Allowed Roles**.
3. Turn on redirection and save.

Allowed recipients get their mail as usual, in their original To, CC, or BCC fields. MailDirector replaces the other recipients with the redirect address.

## How the rules combine

- Redirection runs first, and global copies are added afterward.
- If redirection discards a message, no copies are sent either.
- An address already on the message keeps its recipient field. If an address appears in both global lists and is absent from the message, it gets one BCC copy.
- Disabling redirection restores normal delivery. Any global copies you've set still apply.

## Limitations

MailDirector handles mail sent through WordPress's `wp_mail()` function. Apps that send straight through SMTP or an email API skip these rules.

## For developers

See the [development guide](docs/development.md) for architecture, settings storage, and tests.

## License

Copyright John Upchurch. Licensed under the [MIT License](plugin/LICENSE). Keep the copyright and license notices when you reuse the code.
