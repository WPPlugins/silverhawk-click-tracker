=== SilverHawk Click Tracker ===
Contributors: silverhawkdigital
Tags: click tracking, click to call, call button, phone clicks, analytics
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which phone, email and button clicks your website gets. No cookies, no IP addresses, and the data stays on your own server.

== Description ==

Find out which buttons, pages and visit sources lead people to call or email you, without Google Analytics or an outside account.

SilverHawk Click Tracker counts clicks on every phone, email and text link on your site as soon as you turn it on. You can also track any other button or link you choose, then see the results in easy-to-understand reports inside WordPress.

= What it counts =

* Every phone (`tel:`), email (`mailto:`) and text (`sms:`) link, automatically
* Links to other websites (optional)
* Any button, link or element you choose
* Page views (optional), so you can see phone taps per 100 views

= Three ways to track a button =

1. **Elementor:** select the button, open Advanced > SilverHawk Click Tracker and turn on "Track clicks".
2. **CSS class:** add `silverhawk-track`, or `silverhawk-track--hero-call` to name it "Hero Call" in your reports. Works in any theme or page builder.
3. **Rules:** enter a label and a CSS selector in the settings. Handy for things you can't edit, like a theme header.

= Reports =

* Phone taps, total clicks, and email and text taps
* Clicks per day
* Clicks by button, page, visit source and device
* Your latest 50 clicks
* CSV download

= Optional tap-to-call bar =

Add a call bar to the bottom of the screen on phones. Change the text, colors, size and spacing, and see a live preview as you type. It is off until you turn it on.

= Privacy =

Saved for each click: date and time, page, button label, link type and destination, device type (mobile, tablet or desktop), and where the visit came from, including the referring website's domain.

Never saved: cookies, IP addresses, browser details, names, or anything that identifies a visitor.

To block fake clicks, the plugin limits how many clicks one connection can send per minute. It uses a scrambled, one-way code made from the IP address, which is only used for two minutes and is cleared automatically, usually within a day. The IP address itself is never stored, and the code is never saved with a click.

Nothing is sent to SilverHawk Digital or anyone else. The data stays in your own WordPress database, and old records are deleted automatically after 365 days unless you change that.

To credit clicks on later pages to the right source, the plugin remembers where the visit started in the browser's sessionStorage. If a page closes before a click is sent, that click waits there until the next page. This holds no ID and is erased when the tab closes. Some privacy laws treat sessionStorage like a cookie, so you can turn it off in the settings.

== Installation ==

1. In WordPress, go to Plugins > Add New, search for "SilverHawk Click Tracker", then install and activate it.
2. Phone, email and text links are now being counted. Go to Click Tracker > Settings to track more buttons.
3. For the call bar, open the Call Bar tab, add your phone number, and turn it on.
4. If you use a caching plugin, clear its cache after you save.

== Frequently Asked Questions ==

= Why don't my own clicks show up? =

People who are logged in to WordPress aren't counted, so your testing doesn't affect the numbers. Test in a private browser window, or change this under Settings > What to Track.

= Does it count completed phone calls? =

No. It counts taps on your phone links. It can't tell whether the call was answered. Calls made straight from your Google listing aren't included either.

= Do I need Google Analytics? =

No. Everything is counted and stored on your own site.

= Do I need Elementor? =

No. It works with any theme or page builder. If you use Elementor, you also get a tracking switch on each widget.

= Will it slow down my site? =

It loads one small script. Page view counting is off by default because it adds a database row for every view.

= Nothing is being recorded. What should I check? =

Log out or use a private window, clear your cache, and try again. If a security plugin blocks the WordPress REST API, go to Settings > What to Track and change the connection method to admin-ajax.

= Can developers add their own events? =

Yes. Call `window.shctrTrack( 'Label' )` to record a click. The `shctr_show_callbar` filter shows or hides the call bar, and `shctr_max_per_minute` changes how many events are recorded per minute from one connection.

= My site is behind a proxy. Will clicks be limited by mistake? =

Most sites need no changes. If your server sees the same IP address for every visitor, they share one limit (60 clicks and 120 page views per minute). A developer can use the `shctr_client_ip` filter to return the visitor's real address from the header your proxy sets.

= Where can I get help? =

Use the plugin's support forum on WordPress.org, or visit the [SilverHawk Click Tracker page](https://silverhawkdigital.com/plugins/click-tracker/).

= What happens to my data if I delete the plugin? =

The click data and settings are removed. To keep them, turn that option off under Settings > Privacy & Data first.

== Screenshots ==

1. Reports: phone taps, clicks per day, and clicks by button, page, source and device.
2. Choose what to track.
3. Set up the call bar with a live phone preview.
4. The call bar on a phone.

== Changelog ==

= 1.0.1 =
* Clicks and page views now need a short-lived signed token from your site.
* The per-minute limit now applies to each connection instead of the whole site.
* Fixed: tracking options that were turned off could still run in the browser.

= 1.0.0 =
* First release.
