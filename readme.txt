=== UserPrefs Accessibility Widget ===
Contributors: wandzilakwebdesign
Tags: accessibility, accessibility widget, a11y, text size, contrast
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adds the hosted UserPrefs widget, which gives visitors control over text size, contrast, motion and spacing.

== Description ==

UserPrefs is an accessibility preferences widget. It adds a small button to your pages; a visitor who opens it can change how your site looks to them: larger text, more contrast, more spacing, less motion, and reading aids. Their choices are saved in their own browser and apply on every page they visit.

UserPrefs is a hosted service. The widget's JavaScript is served by Wandzilak Web Design from `https://userprefs.wandzilakwebdesign.com`. This plugin connects your site to that service when you ask it to, adds one script tag to your pages, and gives you a settings page; the widget itself runs from the service. See "External services" below for exactly what that involves.

= Turn on the widget =

When first activated, the plugin loads nothing on your public pages until you agree to the Terms and the Privacy Policy. In Settings → UserPrefs, tick "I agree to the Terms and the Privacy Policy" and click Save. The plugin records your agreement and its date in your own WordPress database; saving sends nothing to the service. The widget then appears on your pages. To turn it off again, untick the box and click Save.

= Connect this site (optional) =

Connecting adds load numbers: the settings page then shows how many widget requests the service counted for your site in the last 7 and 30 days. Settings → UserPrefs explains what connecting sends and does, and asks you to agree to the Terms and the Privacy Policy first. Connecting also turns the widget on. It needs the site's public https address, because the service checks a one-time code there, so a local or private site (such as localhost, a .local or .test name, or an IP address) cannot connect; it does not need to. You can disconnect at any time from the same page.

Sites that used UserPrefs before version 1.8.0, and sites with a verified paid license, keep the widget without either step. Connecting adds the site's own load numbers to the settings page.

= What visitors can adjust =

* Text size, line height and letter spacing, and a more readable font
* Dark, light and high contrast; high and low saturation; monochrome
* Text, title and background colors from a fixed palette
* Highlighting for links, titles, hover and keyboard focus
* Stop animations, mute sounds, hide images, and a simplified read mode
* A reading guide bar and a reading mask
* Large black or white cursors
* A text magnifier that follows the pointer
* An English dictionary for unfamiliar words
* "Jump to" links for the header, main content, footer and navigation
* Seven preset profiles, such as Reduced-Motion, Low-Vision and Keyboard-Only
* The panel itself in 27 languages, including Hebrew and Arabic (right to left)

= What it does and does not do =

UserPrefs gives visitors control over text size, contrast, motion and spacing. Those adjustments support specific presentation-level WCAG criteria, such as 1.4.4 (Resize Text) and 1.4.12 (Text Spacing).

It does not make a site WCAG or ADA compliant. Structural issues, such as missing alt text, heading order, form labels, keyboard traps and color choices in your design, need code remediation in the site itself. A widget alone does not prevent lawsuits. If accessibility law matters to your business, talk to a lawyer and have the site audited.

= Free and paid plans =

The free plan includes every control above, on any site, with no key and no sign-up. On the free plan the panel's footer reads "Accessibility by Wandzilak Web Design".

Paid plans (Single, Agency and Unlimited) show your own branding in the panel instead: your title, footer text and link, accessibility statement link and about link. Agency and Unlimited cover more sites. Prices are on the [product page](https://wandzilakwebdesign.com/apps/userprefs/#pricing).

The plugin is the same on every plan. It saves and sends all of your settings whatever your plan; the hosted service decides whether the panel shows your branding.

= Size =

Measured on 2026-11-11: the first file a page loads (`loader.js`) is 3.7 KB, or 1.5 KB compressed. It then loads `widget.js`, which is 136 KB, or about 40 KB compressed. The icons are drawn inside that file, so no icon font is downloaded. A language file loads only when a visitor picks a panel language other than English, and the magnifier's extra file loads only when a visitor turns the magnifier on.

== External services ==

This plugin is an interface to the hosted UserPrefs service, operated by Wandzilak Web Design at `https://userprefs.wandzilakwebdesign.com`. Without the service the widget does not appear. Below is every request involved, what it sends and when.

**1. Connecting the site (optional; only when an administrator clicks "Connect this site")**

Settings → UserPrefs shows what connecting does and asks you to agree to the Terms and the Privacy Policy. Nothing is sent before you tick that box and click the button. Then:

* Your WordPress server sends your site's address (the Site Address from Settings → General), the plugin version and one SHA-256 hash of a random one-time code to `https://userprefs.wandzilakwebdesign.com/api/sites/connect`.
* While that request is open, the service fetches the one-time code from your own site, at `/?rest_route=/userprefs/v1/connect-proof`. This proves the request came from the site at that address. The plugin answers that address only while a connection is waiting (at most 10 minutes) and deletes the code as soon as the connect request ends.
* The service replies with a site token, which the plugin stores in your database and never shows. The service keeps only a hash of the token, your site's hostname, the plugin version, the date of connection and when the load numbers were last fetched. No email address is collected.

**2. Load numbers (while connected, when Settings → UserPrefs is opened)**

When an administrator opens Settings → UserPrefs on a connected site, your WordPress server sends the site token to `https://userprefs.wandzilakwebdesign.com/api/sites/stats` and receives this site's daily count of widget requests for the last 30 days and the plan the service reports for the site. The answer is kept for 10 minutes, so this request is made at most once every 10 minutes.

**3. Disconnecting (on the administrator's click, and when the plugin is deleted)**

"Disconnect this site" in Settings → UserPrefs sends the site token to `https://userprefs.wandzilakwebdesign.com/api/sites/disconnect`, and the service deletes the site's connection. When you delete the plugin, it sends the same request once (with a 3 second limit) if the site is connected, and then removes its data whatever the answer.

**4. Visitors' browsers load the widget**

On every front-end page where the plugin places its script tag (once an administrator has ticked "I agree to the Terms and the Privacy Policy" and clicked Save in Settings → UserPrefs, which is recorded only in your WordPress database and sends nothing; or on a connected site, a site that used the plugin before 1.8.0, or a site with a paid license; automatic placement can be switched off in Settings → UserPrefs), each visitor's browser requests `loader.js` and `widget.js` from the service. When a visitor picks a panel language other than English, their browser also loads that language's file (for example `lang/de.json`) from the same service. When a visitor turns the magnifier on, their browser also loads one more file (html2canvas) from the same service. Your WordPress server makes none of these requests. The widget loads nothing from any other company's servers: no fonts, no analytics and no advertising.

* What the service receives: an ordinary web request, as with any hosted script: the visitor's IP address, their browser's user agent, and the Referer (the address of the page they are on).
* What the service stores: a daily count of widget requests per website (the website's hostname, the file name and the date). It sets no cookies, stores no visitor identifiers and builds no profiles.
* Visitors' preferences are stored only in their own browser (`localStorage`). They are not sent to the service.

**5. Your WordPress server checks a license key (only if you enter one)**

When you enter a license key and verify it in Settings → UserPrefs, and then once a day (WP-Cron) while a key is saved, your WordPress server sends the key, your site's domain and the product name (`userprefs`) to `https://userprefs.wandzilakwebdesign.com/api/validate`. The service replies with the plan the key carries for your site. The first check ties a paid license to your domain. The service logs these requests, including your server's IP address, to prevent abuse. If you never enter a key, the plugin never makes this request.

To prevent abuse, the service limits how many connect, load-number and disconnect requests it accepts per minute from each IP address; for that it keeps your server's IP address for about two minutes.

* Terms of service: https://wandzilakwebdesign.com/terms/
* Privacy policy: https://wandzilakwebdesign.com/privacy-policy/

== Installation ==

1. In your WordPress admin, go to Plugins → Add New, search for "UserPrefs", then click Install and Activate. Or upload the zip under Plugins → Add New → Upload Plugin.
2. Open Settings → UserPrefs. Under "Turn on the widget", tick "I agree to the Terms and the Privacy Policy" and click Save. The widget's button then appears on your front-end pages.
3. Optional: connect the site to see its load numbers. Read what connecting sends, tick the box and click "Connect this site". Connecting works only from the live site at its public https address.
4. Optional: on the same page, change the icon color and position, enter your branding, or verify a paid license key.

If the site used UserPrefs before version 1.8.0, the widget keeps working after the update; connecting is optional and adds the site's load numbers to the settings page.

== Frequently Asked Questions ==

= Does this make my site compliant? =

No. No widget can. UserPrefs gives visitors control over how your pages look to them, and those adjustments support specific presentation-level WCAG criteria, such as 1.4.4 and 1.4.12. Conformance depends on how the site itself is built: headings, alt text, labels, keyboard access, focus order, color contrast in the design and more. Those need code remediation. A widget alone does not prevent lawsuits.

= Is every feature in the free plan? =

Yes. Every visitor control is on the free plan. The difference on paid plans is whose name the panel shows, and how many sites the license covers.

= Why doesn't my branding show? =

On the free plan the hosted service shows "Accessibility by Wandzilak Web Design" in the panel and ignores the title, footer, statement and about fields. The plugin still saves and sends them, so they appear as soon as the site is on a paid plan. Icon color and position work on every plan.

= Is the widget self-hosted? =

No. The widget's code is served by Wandzilak Web Design's hosted service. The plugin adds the script tag that loads it. It works like other hosted scripts, such as a map or chat embed: the service sends the widget's code to visitors' browsers. The plugin installs nothing on your server and does not update itself or anything else.

= What does the service learn about my visitors? =

What any hosted script sees: the IP address, browser user agent and page address of each request. It keeps only a daily count of loads per website. It sets no cookies and keeps no visitor identifiers or profiles. Visitors' preferences stay in their own browser. Details are in the "External services" section and the [privacy policy](https://wandzilakwebdesign.com/privacy-policy/). Whether you need to mention the service in your own privacy policy depends on your situation; your privacy advisor can tell you.

= Can I place the tag myself? =

Yes. In Settings → UserPrefs, turn off automatic placement and copy the script tag from the preview into your theme. The tag works on non-WordPress sites too.

= Does it work on a local or private site? =

Yes. Tick "I agree to the Terms and the Privacy Policy" in Settings → UserPrefs and click Save; the widget appears on your pages. Only connecting, which adds load numbers, needs the site's public https address.

= Why does connecting fail? =

The widget does not need connecting; connecting only adds load numbers. The service checks a one-time code at your site's own public address, so connecting works only from the live site. It fails for a site that is offline, behind a login or a maintenance page, on an http:// (not https://) address, or on a local address such as localhost or a .local or .test name. A security plugin or firewall that blocks `/?rest_route=/userprefs/v1/connect-proof` also stops it. The settings page says which of these happened, and on a local or private site it says that connecting needs the site's public https address.

= What do the load numbers count? =

Widget requests per day for your site, as the service counted them. Browsers cache the widget, so repeat loads by the same visitor are often not counted. They are not page views or visitors.

= Can I use it on a staging site? =

Yes. Agree to the Terms and the Privacy Policy in Settings → UserPrefs and click Save, and the widget works there. A staging site can also connect if it has its own public https address. Paid licenses are tied to their domain; development hosts such as localhost do not use up a domain slot.

= How do I remove it? =

To stop the widget, deactivate the plugin, or turn off automatic placement in Settings → UserPrefs. Deleting the plugin from the Plugins screen disconnects the site from the service (if it is connected) and removes its settings, its recorded agreement, its site token and its scheduled license check. A visitor can return to the default view with the widget's Reset Settings button.

== Screenshots ==

1. The panel open on a WordPress site, showing the preset profiles. This site is on the free plan, so the footer reads "Accessibility by Wandzilak Web Design".
2. Dark Contrast turned on, with the color adjustments open.
3. The text magnifier enlarging a post title.
4. The language picker for the panel's own text.
5. Settings → UserPrefs: the License section, with a Single license verified.
6. Settings → UserPrefs: icon color and position, and the branding fields.
7. The script tag preview, with the Copy button and the automatic placement button.

== Changelog ==

= 1.8.2 =
* Changed: the code that adds the script tag is named for what it does, automatic placement, in the plugin's files, settings page and Site Health panel. Each site keeps its automatic placement setting: the stored value is unchanged.
* Changed: the settings form reads each field with the sanitizer for its type (text, color, position or web address).
* Changed: the "Press ⌘C / Ctrl+C" hint on the Copy button can be translated.
* Changed: the plugin header and the readme spell the license the same way, "GPLv2 or later".

= 1.8.1 =
* New: "Turn on the widget" in Settings → UserPrefs. Ticking "I agree to the Terms and the Privacy Policy" and clicking Save turns the widget on. The agreement and its date are stored only in the site's own database; nothing is sent to the service. Unticking the box and saving turns the widget off again.
* Changed: connecting is optional and adds the site's load numbers. The Connect card says that connecting needs the site's public https address, and a failed connect from a local or private site says so plainly.
* Changed: deleting the plugin also removes the recorded agreement.
* Unchanged: sites that used a version before 1.8.0, and sites with a verified paid license, keep the widget exactly as before.

= 1.8.0 =
* New: "Connect this site" in Settings → UserPrefs. The page says what connecting sends and does, and asks the administrator to agree to the Terms and the Privacy Policy before anything is sent. The service then checks a one-time code at the site's own address, so only the site itself can connect.
* New: a connected site's settings page shows the plan the service reports and its widget requests for the last 7 and 30 days, with a 30-day bar row. The numbers are fetched at most once every 10 minutes.
* New: "Disconnect this site". Deleting the plugin also disconnects the site.
* Changed: a new install loads nothing on the public site until it is connected. Sites that used an earlier version, and sites with a verified paid license, keep the widget without connecting.
* Changed: the External services section lists every request, what it sends and when.

= 1.7.0 =
* Changed: the plugin now sends every saved setting, including the branding fields, on every plan. The hosted service decides whether the panel shows your branding (paid plans) or "Accessibility by Wandzilak Web Design" (free plan). Nothing in the plugin is locked by plan.
* Changed: the branding fields start empty, so the plugin adds no credit line of its own. Empty fields use the widget's own wording.
* Changed: the settings page explains branding by plan in one note with one pricing link; the free-plan "upgrade" banner is gone.
* Changed: the loader is now added with `wp_enqueue_script()` (deferred) instead of printed directly into the page head.
* Changed: the welcome notice shows only on the Plugins screen and Dashboard, no longer carries a pricing button, and its Dismiss link now works (it previously tried to redirect after the page had started).
* Changed: product and pricing links now go to wandzilakwebdesign.com/apps/userprefs/.
* Changed: readme and settings copy rewritten to describe the hosted service accurately, with a full External services section.
* New: the service address can be set with the `USERPREFS_SERVICE_URL` constant in `wp-config.php`, for testing.
* Fixed: reactivating the plugin now restores the daily license check.
* Removed: the `load_plugin_textdomain()` call and the Domain Path header; WordPress loads translations for plugins in the directory.

= 1.6.0.1 =
* First packaged release: settings page, license check, automatic placement on activation, Site Health panel.

== Upgrade Notice ==

= 1.8.2 =
Tidier code and stricter input handling. Your settings, including automatic placement, carry over unchanged.

= 1.8.1 =
The widget can now be turned on by agreeing to the Terms and the Privacy Policy, without connecting. Sites already showing the widget are unchanged.

= 1.8.0 =
Adds "Connect this site" and this site's load numbers. Sites already using the widget keep it without connecting.

= 1.7.0 =
Your branding settings are now always sent; the hosted service shows them on paid plans. Copy and links updated.
