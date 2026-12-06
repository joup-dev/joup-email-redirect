=== Joup MailDirector ===
Contributors: joup
Tags: email, email testing, staging, bcc, wp_mail
Requires at least: 5.7
Requires PHP: 8.1
Tested up to: 7.2
Stable tag: 27.0.3
License: MIT
License URI: https://opensource.org/license/mit

Send staging email to a test inbox, let selected staff through, and keep BCC copies of outgoing WordPress mail.

== Description ==

Staging sites shouldn't email real customers. Live sites should be able to show what they sent. MailDirector does both, and it works with the mail setup you already have, including WP Mail SMTP.

* **Redirect** all WordPress email to one test inbox. Each subject shows who the message was meant for: `[customer@example.com] Order confirmed`
* **Let selected people through** by email address or WordPress role. Everyone else's mail goes to the test inbox.
* **Block all outgoing mail** from a staging copy of your site.
* **Archive** your site's outgoing WordPress mail, attachments included, by copying it to an inbox you control.

= Use cases =

**Test email on a staging site.** Place test orders, request password resets, and sign up test users. Every message lands in your test inbox, and the subject shows who would have received it.

**Block all mail from a staging site.** Right after you copy a live site to staging, turn on redirection and leave Redirect To, Allowed Emails, and Allowed Roles empty. MailDirector discards every message.

**Keep a record of live email.** Add an archive inbox under Global BCC. You get a copy of every order confirmation, member notice, and password reset, with attachments. Recipients can't see the archive address. Use Global CC instead when you want recipients to see an address, such as a shared support inbox.

**Check a report of missing mail.** When a customer says an email never arrived, search your archive for their address or order number. The copy shows what your site sent and who it was addressed to. It can't show whether the customer received it; your mail service's delivery logs show what happened after the message left your site.

**Run a staff pilot.** Allow selected email addresses, or a role such as Editor or Shop Manager. Those people get mail as usual. Everyone else's mail goes to the test inbox.

= Works with your mail setup =

MailDirector changes recipients before your mail plugin or server sends the message, so it works alongside WP Mail SMTP and other plugins that send through `wp_mail()`. That includes WordPress itself, WooCommerce, and most form and membership plugins. Apps that connect straight to an SMTP server or an email API bypass `wp_mail()`, and MailDirector can't change their mail.

= Important =

Redirection only works while MailDirector is active. If you deactivate it, turn redirection off, or the plugin fails to load, mail goes to the original recipients.

== Installation ==

1. Go to Plugins > Add New, search for "Joup MailDirector", then install and activate it. Or upload the plugin ZIP under Plugins > Add New > Upload Plugin, or copy the joup-email-redirect folder into wp-content/plugins.
2. Open Settings > Joup MailDirector and follow one of the setups below.

= Archive mail on a live site =

1. Leave redirection off.
2. On the Copy tab, enter your archive address under Global BCC, check Enable Global BCC, and save.

Recipients get their mail as usual, and the archive gets a copy.

= Test mail on a staging site =

1. On the Redirect tab, enter an address under Redirect To, or leave it blank to discard mail.
2. Optional: add Allowed Emails or check Allowed Roles for people who should get mail as usual.
3. Turn on Email Redirection and save.

After either setup, send one test email and confirm it arrived where you expected.

== Frequently Asked Questions ==

= What happens when I turn redirection off? =

Mail goes to its original recipients. Global CC and BCC addresses still get their copies.

= What happens when Redirect To is blank? =

With redirection on, only allowed recipients get the message. If none remain, MailDirector discards the message and no global copies go out. `wp_mail()` returns false for a discarded message.

= Can one message go to both allowed and redirected recipients? =

Yes. Allowed recipients stay in their original To, CC, or BCC field. Other recipients are replaced by the address under Redirect To, or removed if the field is blank.

= Does the subject change? =

Only when recipients are redirected. The original To addresses are added to the front of the subject, for example: `[original@example.com] Original subject`. A message that goes only to allowed recipients keeps its original subject.

= How do I choose allowed roles? =

Check the Allow box beside each role. You don't need to type role names or identifiers.

= Does it work with Ultimate Member and other custom roles? =

Yes. Any role registered with WordPress appears in the Allowed Roles list, including Ultimate Member roles. MailDirector checks the role on the recipient's WordPress account.

= Does it work with WP Mail SMTP? =

Yes. MailDirector changes the recipients first, and WP Mail SMTP then sends the message as usual.

= Does MailDirector store email in my database? =

No. It doesn't keep a log. To keep a record, add an archive address under Global BCC, and the copies go to that inbox.

== Changelog ==

= 27.0.3 =

* New: Copy tab. Send a copy of every message to site-wide CC or BCC addresses, for example an archive inbox. Copies work whether redirection is on or off.

= 27.0.2 =

* Improved plugin listing: rewritten description, use cases, and FAQ, plus new plugin icon and banner.

= 27.0.1 =

* Slug and text domain changes requested by the WordPress.org plugin review team. No change to how redirection works.

= 27.0.0 =

Initial version, submitted for WordPress.org review.

* Redirect all WordPress email to one test address, with the original recipients shown in the subject.
* Let selected people get mail as usual, by email address or WordPress role (including Ultimate Member roles).
* Block all outgoing mail by leaving the redirect address blank.

== Copyright ==

Copyright John Upchurch. Licensed under the MIT License; see the bundled LICENSE file. Third-party files keep their own copyright notices and license terms.