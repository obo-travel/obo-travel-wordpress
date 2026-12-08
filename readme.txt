=== OBO Travel hotel search ===
Tags: hotel, search, travel, hotels, shortcode
Requires at least: 6.3
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: 0.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

A hotel search box, a trip budget box and a short list of weekend prices from One Booking Online, as shortcodes and blocks.

== Description ==

Three shortcodes and three matching blocks:

* `[obo_hotel_search destination="" currency=""]` (block "OBO Travel hotel search"): a plain form with destination, check-in, check-out, adults per room and rooms. The button opens the hotel search on onebookingonline.com in a new tab.
* `[obo_budget_planner budget="" nights="" stars=""]` (block "OBO Travel budget planner"): a plain form with a total budget, nights, stars and vibes. The button opens the travel budget planner on onebookingonline.com in a new tab.
* `[obo_cheapest_weekends destination="Lisbon" weeks="8" currency="EUR"]` (block "OBO Travel weekend prices"): a short list of weekend prices for one destination, rendered on your server and cached for 12 hours. The prices are indicative, from tracked prices; the live price shows on the site. Each weekend links to its search page.

There is no settings page, no option stored, no key, no cookie and no tracking. The stylesheet and the small planner script load only on pages that show a box. Booking and payment happen only on the website.

This plugin is not in the WordPress plugin directory. Install it only from https://github.com/obo-travel/obo-travel-wordpress; a plugin of this name anywhere else is not ours.

== Installation ==

1. Download the repository zip from https://github.com/obo-travel/obo-travel-wordpress, or clone the repository into wp-content/plugins.
2. Activate "OBO Travel hotel search" on the Plugins screen.
3. Add a shortcode or one of the three blocks to a post or page.

== Privacy ==

* The two forms send nothing until the visitor presses the button. Then the browser opens a page on onebookingonline.com with the values the visitor entered and the fields utm_source=github, utm_medium=wordpress and utm_campaign=obo-travel-wordpress. The forms ask the browser to send no referrer.
* The weekend prices block sends the destination, weeks and currency from your server to onebookingonline.com, at most twice a day per destination, weeks and currency while answers come back, and at most once an hour after a failure (once in 12 hours when the destination, weeks or currency is not accepted). No visitor data is sent.
* The plugin sets no cookie and stores no visitor data. Its only stored data are the cached weekend answers (transients), which uninstalling deletes.

== Changelog ==

= 0.1.0 =
* First release.
