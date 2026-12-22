# Facebook page posts

Daily image posts (in Hindi) for the RentMyGhar Facebook page (page id 1597531973434169),
shown only to people in Lakhimpur Kheri district towns.

1. Write a batch file (see `batch-2026-12.json`): one entry per day with
   `date`, `kind` (rows | steps | big | greet), `theme` (teal | cream | amber),
   `tag`, `title` (may use `<em>` and `<br>`), `sub` or `items`, and `caption`.
   Write posts in Hindi (Devanagari); only the brand name and website stay in English.
   Captions must stay truthful: no invented listings, prices or numbers.
2. Render images: `python3 render.py batch.json OUTDIR` (needs Playwright).
3. Schedule: `python3 schedule.py batch.json OUTDIR` (`--dry-run` first).
   Posts go out at 6:30 PM IST. Facebook accepts at most ~29 days ahead;
   dates already scheduled are skipped.

The Facebook token is not in this repo. It is saved as a network secret on the
cloud environment and added by the proxy to requests to graph.facebook.com.
