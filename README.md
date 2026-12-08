# obo-travel-wordpress

A WordPress plugin with three shortcodes and three matching blocks: a hotel search box, a trip budget box, and a short list of weekend prices for one destination from the OBO Travel public MCP server run by One Booking Online. The two boxes are plain GET forms that open the site in a new tab; the weekend list is rendered on your server from one cached, read only call.

## Install

Download the repository zip from GitHub and upload it under Plugins, Add New, Upload Plugin, or clone it into `wp-content/plugins`:

```bash
cd wp-content/plugins
git clone https://github.com/obo-travel/obo-travel-wordpress obo-travel
```

> **Warning:** this plugin is not in the WordPress plugin directory or on any other registry. Install it only from the GitHub address shown above; a plugin of this name in the WordPress plugin directory or anywhere else is not ours.

Then activate "OBO Travel hotel search". There is no settings page and nothing to configure. WordPress 6.3 or newer, PHP 8.1 or newer.

## A short example

```text
[obo_cheapest_weekends destination="Lisbon" weeks="8" currency="USD"]
```

With the made-up answer in `tests/fixtures/find_cheapest_weekends.json` this renders (real answers differ):

```text
Weekend prices in Lisbon
  Fri 14 May to Sun 16 May   2027-05-14 to 2027-05-16   180 USD
  Fri 21 May to Sun 23 May   2027-05-21 to 2027-05-23   200 USD
Indicative, from tracked prices; the live price shows on the site.
```

`find_cheapest_weekends` is a catalogue tool: it answers from prices the site already tracks and runs no live price search. The totals are indicative; the visitor sees the live price after following the link. Each label links to the `search_url` of that weekend exactly as received.

## The shortcodes and blocks

Every block has the same attributes as its shortcode, set in the block sidebar. The editor preview is rendered by the same PHP code.

### `[obo_hotel_search destination="" currency=""]`, block `obo-travel/hotel-search`

A form with destination (2 to 80 characters), check-in and check-out (native date fields), adults per room (1 to 8) and rooms (1 to 4). It sends `GET /search` on the site in a new tab with `destination`, `check_in`, `check_out`, `adults`, `rooms`, `cur` only when `currency` is a valid three letter code, and `utm_source=github&utm_medium=wordpress&utm_campaign=obo-travel-wordpress`. Nothing else.

### `[obo_budget_planner budget="" nights="" stars=""]`, block `obo-travel/budget-planner`

A form for the [travel budget planner](https://onebookingonline.com/travel-budget-planner): total budget (100 to 100000), nights (2, 3, 4, 5 or 7, default 3), stars (Any, 3 and up, 4 and up, or 5) and vibe checkboxes (beach, ski, party, spa, adults only). It sends `budget`, `n`, `stars`, `vibes` and the same three utm fields. The checkboxes have no `name`: `assets/budget-planner.js` (under 1 KB, loaded in the footer only on pages with this box) joins the ticked ones into a single `vibes=beach,spa` field on submit. Without JavaScript the form still works, without vibes. The planner page reads the budget in the visitor's own currency, and its lowest budget is about 100 US dollars converted; a short hint under the field says so.

### `[obo_cheapest_weekends destination="" weeks="8" currency=""]`, block `obo-travel/cheapest-weekends`

Rendered on the server. On a cache miss it sends one JSON-RPC `tools/call` of `find_cheapest_weekends` with `destination`, `weeks` (1 to 26) and `currency` when given, through `wp_remote_post` with a 5 second timeout, no redirects (a 3xx counts as an error) and an 8 MB response cap. See [the tool reference](https://onebookingonline.com/mcp) for the server and its limits.

- A good answer is kept in a transient for 12 hours per destination, weeks and currency.
- Any failure (transport error, 3xx, 429, 503, a tool error, malformed JSON) is kept for 1 hour as "no data". The tool errors `DESTINATION_NOT_FOUND`, `DESTINATION_AMBIGUOUS`, `INVALID_INPUT` and `UNSUPPORTED_CURRENCY` cannot heal by waiting and are kept for 12 hours. There is no retry and no second call before that.
- Before the call a short "pending" marker (60 seconds) is stored under the same key, so page views that arrive while the call is open show no data and do not call too. A failure never replaces a good answer that another page view stored in the meantime.
- Classic admin screens never fetch (a cached answer is still shown). The block preview in the editor is rendered through the REST block renderer, which is not an admin request: on a cache miss it fetches once per new destination, weeks or currency (text fields apply on leaving the field or pressing Enter). Nothing at all is rendered in a feed.
- On no data visitors get an HTML comment and nothing visible; logged in users who can edit posts get a one line note with the reason.
- A link is shown only when it is https on the site's own host; any other link is dropped and the row shows without it.

Invalid attributes fall back to the defaults: an empty destination, weeks 8, no currency, budget empty, nights 3, stars Any.

## Privacy

- No settings, no options stored, no key, no cookie, no tracking, no admin screen.
- The CSS (`assets/obo-travel.css`) and the planner script load only on pages that show a box.
- The forms send nothing until the visitor presses the button, and then only the fields listed above, as the address of the page that opens. The forms and the weekend links carry `noopener noreferrer`, which asks the browser to send no referrer.
- The weekends box sends the destination, weeks and currency from your server, at most twice a day per destination, weeks and currency while answers come back, and at most once an hour after a failure (once in 12 hours when the destination, weeks or currency is not accepted). No visitor data is sent. The request carries the User-Agent `obo-travel-wordpress/0.1.0 (+https://github.com/obo-travel/obo-travel-wordpress)`.
- Uninstalling the plugin deletes its transients. It finds them in the options table only: with a persistent object cache they are not there and expire on their own within 12 hours.

## What this does not do

- No booking, no payment, no account data. Booking happens on [One Booking Online](https://onebookingonline.com) itself: this plugin has no booking, payment or account function.
- No live price search. The forms only open the site, and the weekend list comes from a catalogue tool.
- No personal key. The weekend call goes out from your server's address and shares its limits.

## Translating

All visible strings use the text domain `obo-travel`. The template is `languages/obo-travel.pot`; put `obo-travel-<locale>.mo` files in `languages/`. The block editor strings are in the same template.

## Styling

`assets/obo-travel.css` is small and inherits the theme's fonts and colours. The boxes use the classes `obo-travel`, `obo-travel--search`, `obo-travel--planner`, `obo-travel--weekends`, `obo-travel__form`, `obo-travel__button`, `obo-travel__weekends` and `obo-travel__price`, and fit down to 280 px wide.

## Development

```bash
php tests/run.php
```

No Composer, no PHPUnit and no WordPress download: `tests/wp-stubs.php` defines only the WordPress functions the plugin calls, and `wp_remote_post` answers from a queue of made-up answers. The tests cover the exact form actions and fields, escaping of hostile attributes and server answers, the exact JSON-RPC body and transport options, the cache times, the pending marker and the rule that a failure never replaces a good answer, every failure path, feeds, the admin area, uninstall, and a file hygiene check. The workflow lints every PHP file and runs the tests in the official PHP 8.1 to 8.4 images.

## Licence

MIT. See `LICENSE`.
