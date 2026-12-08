=== Joup MailDirector ===
Contributors: joup
Tags: email, email testing, staging, bcc, email log
Requires at least: 5.9
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 27.1.0
License: MIT
License URI: https://opensource.org/license/mit

Redirect staging email to a test inbox and keep BCC copies. Send test emails and check whether WordPress mail is being sent.

== Description ==

Staging sites shouldn’t email real customers. And when emails go missing on your live site, you need to know if WordPress failed to send them and why. MailDirector handles both, and it works with the mail setup you already have, including WP Mail SMTP.

Try it before you install: click Live Preview to explore the settings in a sandbox site.

= Features =

* **Keep staging mail away from customers.** Send WordPress mail to a test inbox, or block it entirely. Let selected email addresses or roles receive mail as usual. Redirected subjects show who each message was meant for.
* **See where mail is going.** The Status tab shows at a glance whether mail is allowed, redirected, or blocked, and whether copies are on.
* **Find out what happened to a message.** Recent Email Activity on the Status tab records the last 100 results for WordPress mail, including order notices, password resets, and test emails. Filter by Accepted, Failed, or Blocked, and check the To, CC, and BCC addresses.
* **Send a test email.** Send a real message through your current mail setup and see where it was routed. Then use its Activity ID to find it in Recent Email Activity.
* **Keep copies of outgoing mail.** Add site-wide CC or BCC addresses, attachments included. Use BCC for a private archive. If the copy arrives, you know your mail setup delivered it to that inbox. Turn either list off without clearing its addresses.
* **Check your server.** The Support tab compares your WordPress, PHP, and database versions with MailDirector's requirements.

= Use cases =

**Test email on a staging site.** On the MailDirector Redirect tab, enter your test inbox under Redirect To, leave Allowed Emails and Allowed Roles empty, turn on Email Redirection, and save. Then place test orders, request password resets, and sign up test users. MailDirector redirects every message to your test inbox, and the subject shows who would have received it.

**Block all mail from a staging site.** Right after you copy a live site to staging, open the MailDirector Redirect tab. Leave Redirect To, Allowed Emails, and Allowed Roles empty, turn on Email Redirection, and save. MailDirector discards every message.

**Keep a record of live email.** On the MailDirector Copy tab, add an archive inbox. If you want to keep the archive address private, then enter it under Global BCC and check Enable Global BCC. If you want recipients to see the address, such as a shared support inbox, then enter it under Global CC and check Enable Global CC. Save your changes. Either way, you get a copy of every order confirmation, member notice, and password reset, with attachments.

**Diagnose mail problems.** When email seems to stop working, three features help you find the problem quickly:

1. Use Recent Email Activity on the MailDirector Status tab to find the message and check its recipients list and send status. If it was redirected or blocked, then check the MailDirector Redirect tab. If it Failed, then read the error message in Recent Email Activity. It shows what went wrong in WordPress or your mail setup.
2. If it was Accepted, then check your mail provider's delivery logs to see what happened to the original recipient's message. If you send global CC or BCC copies from the MailDirector Copy tab, then also check whether the copy reached that inbox.
3. If the message isn't in Recent Email Activity, then use the MailDirector Test Email tab to send a message to an inbox you control. Find its Activity ID in Recent Email Activity, and check whether it reached that inbox.

**Run a staff pilot.** On the MailDirector Redirect tab, enter a test inbox under Redirect To. Add addresses under Allowed Emails, or check a role such as Editor or Shop Manager under Allowed Roles. Then turn on Email Redirection and save. Those people get mail as usual. Everyone else's mail goes to the test inbox.

= Works with your mail setup =

Your mail setup is WordPress plus the sending method it's configured to use. That can be an SMTP server, a mail provider's API, or the server's default mail function. MailDirector logs the send errors WordPress reports. To investigate delivery after a successful send, check your mail provider's delivery logs. You can also look for a global CC or BCC copy, or send a test email to an inbox you control.

MailDirector changes recipients before your mail plugin or server sends the message. That means it works alongside WP Mail SMTP and other plugins that send through `wp_mail()`. That includes WordPress itself, WooCommerce, and most form and membership plugins. Apps that connect straight to an SMTP server or an email API bypass `wp_mail()`, and MailDirector can't change their mail.

= Important =

Redirection only works while MailDirector is active. If you deactivate it, turn off Email Redirection, or the plugin fails to load, mail goes to the original recipients.

== Installation ==

MailDirector requires MySQL 5.6 or newer or MariaDB 10.6 or newer.

1. Go to Plugins > Add New, search for "Joup MailDirector", then install and activate it. If you have the plugin ZIP, then upload it under Plugins > Add New > Upload Plugin, or copy the joup-email-redirect folder into wp-content/plugins.
2. Open Settings > Joup MailDirector and follow one of the setups below.

= Archive mail on a live site =

1. Leave Email Redirection off.
2. On the MailDirector Copy tab, enter your archive address under Global BCC, check Enable Global BCC, and save.

Recipients get their mail as usual, and the archive gets a copy.

= Test mail on a staging site =

1. On the MailDirector Redirect tab, enter an address under Redirect To. If you want to discard mail instead, then leave Redirect To blank.
2. If some people should get mail as usual, then add their addresses under Allowed Emails or check their roles under Allowed Roles.
3. Turn on Email Redirection and save.

After either setup, check the Status tab to see the active rules. Use the Test Email tab to send a message and check where it was routed. Then find the same Activity ID in Recent Email Activity on the Status tab.

== Frequently Asked Questions ==

= What happens when I turn off Email Redirection? =

Mail goes to its original recipients. If Enable Global CC or Enable Global BCC is checked, those addresses still get their copies.

= What happens when Redirect To is blank? =

With Email Redirection on, only allowed recipients get the message. If none remain, MailDirector discards the message and no global copies go out. `wp_mail()` returns false for a discarded message.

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

It keeps a short diagnostic log, not the messages. Recent Email Activity on the Status tab keeps the last 100 send results, with recipient addresses and any error details. It doesn't store message bodies or attachments. WordPress's Erase Personal Data tool removes a person's email address from Recent Email Activity. To keep copies of messages, add an archive address under Global BCC on the MailDirector Copy tab and check Enable Global BCC.

= What does Accepted mean? =

Accepted means your mail setup reported a successful send. MailDirector cannot confirm delivery to the recipient's inbox.

== Changelog ==

= 27.1.0 =

* Requires WordPress 5.9 or newer so MailDirector can track accepted sends.
* Added the Support tab. Compare the server’s WordPress, PHP, and database versions with MailDirector’s minimum requirements.
* Added support for PHP 7.4.
* Added the Copy tab. Send site-wide CC or BCC copies of outgoing WordPress mail, even with Email Redirection off. Turn each list on or off without clearing its addresses.
* Added the Status tab as the default view. See where mail goes under your current rules and when it will be blocked. Filter Recent Email Activity by Accepted, Failed, or Blocked. Recent Email Activity keeps outcomes, recipients, and error details without saving message bodies or attachments.
* Added support for WordPress's Erase Personal Data tool. It removes the requested email address from Recent Email Activity and keeps the send results and other recipients.
* Added the Test Email tab. Send a test through your current mail setup, see how it was routed, and use its Activity ID to find the matching entry in Recent Email Activity. The form remembers your last valid test.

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
