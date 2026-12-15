# cPanel deployment — Solana Daily Pulse

The ZIP contains the contents for a separate onesolusi.com subdomain docroot:
`index.html`, `app.js`, `styles.css`, `api/pulse.php`, `.htaccess`, the
configuration example, this document, and the README.

## Installation steps

1. Create a separate subdomain in cPanel and note its docroot
   (for example, `~/pulse.onesolusi.com`).
2. Upload the ZIP to that docroot and extract it there. Confirm that
   `api/pulse.php` exists and that paths use forward slashes.
3. Copy `solana-daily-pulse-config.example.php` **outside the docroot**
   (into the docroot's parent folder) and rename it to
   `solana-daily-pulse-config.php`.
4. Enter `COINGECKO_API_KEY` directly in cPanel File Manager — never through
   chat, a channel, or a repository. Set the file permission to **0600**, then
   delete the example file from the docroot.
5. Verify the Analyst key root and header once against the live service
   (Demo: `api.coingecko.com` + `x-cg-demo-api-key`;
   Pro/Analyst: `pro-api.coingecko.com` + `x-cg-pro-api-key`).
   Adjust those two configuration values if the server rejects the defaults.
6. Open the subdomain: without a key it must show
   **SAMPLE DATA — not market data**; with a key installed it must show live
   data in all five blocks plus the “Data by CoinGecko API” attribution.
   Also check that `api/pulse` (rewrite) or `api/pulse.php` returns JSON and
   that the key does not appear in the browser or Network panel.
7. Run the live verification checklist (five blocks, Block 2 filters,
   Block 3 reserve/risk labels, Block 4 aggregate/fallback, Block 5 insight,
   share card/attribution, failure and rate-limit states).

## Cache and snapshot behavior

- Server pulse cache: **5 minutes** (file outside the docroot when writable,
  otherwise the server temp folder); pool cache: 60 seconds. There is no
  24-hour cache.
- When the API fails, the last cache is shown with its timestamp.
- The Block 4 daily snapshot is stored as a JSON file in the cache folder
  (or at `PULSE_SNAPSHOT_PATH`). Limitation: the snapshot depends on
  persistent writable hosting storage; on the first day there is no comparison
  snapshot, so weekly share change is honestly shown as not yet computable.
  Block 4 market cap and 24h volume are a computed sum across up to the
  first 250 rows tagged `solana-ecosystem` by CoinGecko (`per_page=250`),
  not a pure ecosystem total or every category token. CoinGecko tagging may
  include cross-chain, wrapped, or stablecoin rows; overlaps/double
  counting are not removed.

## Troubleshooting

- HTTP 500 after extraction: remove the `Rewrite*` lines from `.htaccess`;
  the frontend automatically falls back to `api/pulse.php`.
- Still in sample mode: the key is empty, the configuration file is not
  outside the docroot, or the file is not named
  `solana-daily-pulse-config.php`.
- Live data fails: check the key root/header (step 5) before concluding that
  an endpoint is broken.
