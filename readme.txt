=== Blipsite Events for Planning Center ===
Contributors: blipsite
Tags: church, events, calendar, planning center, church center
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Your Planning Center events as real pages on your own site, where search engines can read them. They update on their own.

== Description ==

Blipsite Events replaces Church Center calendar embeds with real WordPress pages and blocks.

* Connect Planning Center in about two minutes, by signing in. No codes to copy.
* Only events you have published to Church Center are shown. Rehearsals and room bookings never appear.
* Each event gets its own page, with add to calendar links, a Register button and the details search engines look for.
* A Planning Center Events block and a Next Service block, plus shortcodes for page builders.
* A finished look out of the box: plum buttons, gold date badges and a serif for titles, with the type bundled in the plugin.
* A Design screen: keep the built-in look or use your theme's colors, pick a main color, choose the corners, and turn pictures, times and places on or off.
* Pictures are copied into your Media Library, because Planning Center's picture links expire.
* Events update on a schedule, with a Sync now button.
* Read only. The plugin never changes anything in Planning Center.

Everything above is in this plugin and works without anything else. A separate paid Pro add-on from events.blipsite.com adds sign-ups from Registrations, groups from Groups, a Match my site button, a fuller Design screen with a live preview, and a box for your own CSS.

This plugin is an independent product and is not affiliated with or endorsed by Planning Center or WordPress.

== Installation ==

1. Install and activate the plugin.
2. Open Blipsite Events in the WordPress menu and choose Connect to Planning Center.
3. Choose Sync now, then Create my events page.

== Frequently Asked Questions ==

= Which events are shown? =

Only events published to Church Center in Planning Center Calendar. You can narrow that further by tag.

= Does it change anything in Planning Center? =

No. It only reads.

= Will it fit my theme? =

It can. Events start in their own look: plum buttons, gold date badges and serif titles, with your theme's text font. On the Design screen, choose Use my theme's colors and events take the colors and fonts your theme sets. Blipsite Events Pro adds Match my site, which scans your pages and matches your brand. You can also pick your own main color and corner shape.

= Do I need the Pro add-on? =

No. Everything in this plugin works on its own. Pro adds sign-ups and groups.

== Shortcodes ==

[blipsite_events category="3888" layout="cards" count="6" heading="auto" hide_tags="" tags="" show_filters="true" more_link="true" ical="true"]

[blipsite_next_service heading="Join us Sunday" style="card" show_countdown="true" show_address="true"]

== External services ==

This plugin connects to two services.

Planning Center (api.planningcenteronline.com) is where your events come from. The plugin reads your public Calendar events, tags and images from it on a schedule. This is the purpose of the plugin and happens whenever a sync runs. Planning Center's terms: https://www.planningcenter.com/terms and privacy policy: https://www.planningcenter.com/privacy

The connection service (connect.centerpresswp.com, run by the plugin's author) is used only if you choose Connect to Planning Center. Planning Center's sign-in needs a registered application with a secret that cannot be stored inside a plugin, so the sign-in passes through this service. It receives your site's settings screen address when you start the sign-in, the one-time code Planning Center issues, and the connection tokens each time they are renewed (about every two hours while syncing). It passes them on and stores none of them. It never receives your events or any visitor data. If you use a personal access token instead, this service is never contacted. Terms: https://events.blipsite.com/terms and privacy policy: https://events.blipsite.com/privacy

== Privacy ==

The plugin stores its Planning Center connection (sign-in tokens or a personal access token) encrypted in your database and copies public event data and images to your site. It sends no visitor data anywhere.

== Screenshots ==

1. Your events as a list on your own page, in your theme's fonts and colors.
2. Each event can have its own page, with the date, place, directions and a Register button.
3. The Next Service block in its three looks: card, banner and plain.
4. The Settings tab: the usual layout, your main events page, and a page for each event.

== Changelog ==

= 1.0.5 =
* Event titles, buttons and lists keep their own colors and spacing on themes that force a link color or list indent on everything in page content. Pages now match the Design preview.

= 1.0.4 =
* The Pages tab is now called Settings, and every setting on it says in plain words what it does. Nothing saved changes.
* Next Service has three looks: a card, a banner in your main color, or plain text. You can hide the countdown and the address. The Settings tab shows the shortcodes.

= 1.0.3 =
* Removes the Shortcodes tab added in 1.0.2. The shortcodes themselves are unchanged.

= 1.0.2 =
* Added a Shortcodes tab to the settings screen (removed in 1.0.3).

= 1.0.1 =
* Lets an add-on fill in an event's description when Calendar has none.

= 1.0.0 =
* First release.
