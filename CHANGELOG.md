# Changelog

## 0.1.0

First release.

- Shortcode `[obo_hotel_search]` and block `obo-travel/hotel-search`: a plain GET form that opens the hotel search on the site in a new tab.
- Shortcode `[obo_budget_planner]` and block `obo-travel/budget-planner`: a plain GET form that opens the travel budget planner in a new tab, with a small script that joins the ticked vibes into one field.
- Shortcode `[obo_cheapest_weekends]` and block `obo-travel/cheapest-weekends`: a short list of indicative weekend prices, rendered on your server from one `find_cheapest_weekends` call, cached 12 hours (1 hour after a failure, 12 hours when the destination, weeks or currency is not accepted), with a short pending marker so parallel page views make no second call, and a 5 second timeout.
- No settings, no options, no key, no cookie, no tracking. `uninstall.php` deletes the cached answers.
- A test suite with no dependencies that runs against small WordPress stubs and made-up answers.
