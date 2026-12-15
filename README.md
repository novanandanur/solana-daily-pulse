# Solana Daily Pulse

The Solana day, in two minutes — read it once, share it in one click.

Solana Daily Pulse presents a Solana market recap from CoinGecko data, served from a short-lived server cache in the current MVP (a daily 07:00 WITA schedule is the target, not yet the current behaviour): the SOL price, the biggest movers in the CoinGecko Solana Ecosystem category, the newest DEX pools, Solana ecosystem aggregates plus global market-category context, and one daily insight. Every number traces back to its data source.

## Demo

Live: https://pulse.onesolusi.com/

## Try it

Open the live demo: https://pulse.onesolusi.com/

This repository holds the MVP source (`index.html`, `app.js`, `styles.css`, `api/pulse.php`, `.htaccess`), the deployment guide (`DEPLOY-CPANEL.md`), the project documentation, demo script, and final screenshots. To run or deploy it, follow `DEPLOY-CPANEL.md`: put the static files and `api/pulse.php` in a PHP web docroot, copy `solana-daily-pulse-config.example.php` outside the docroot as `solana-daily-pulse-config.php`, and fill in your own CoinGecko key there (or set the same names as server environment variables). The PHP proxy holds the key server-side, calls the CoinGecko API, and serves the recap from a short-lived server cache. The frontend never calls CoinGecko directly, and no real API key or real config is committed to this repository — the example files show variable names only, and `.env.example` is not read automatically by `api/pulse.php`.

## Data used

All market data comes from the CoinGecko API (Analyst plan): price and market cap (`/coins/markets`, `/simple/price`), Solana onchain pools and tokens (`/onchain/networks/solana/...`), and market categories (`/coins/categories`).

- **Latest numbers:** SOL price, 24h change, volume, Solana ecosystem market cap. (This is the live page's current heading for Block 1.) Ecosystem market cap is the sum of the `market_cap` of the fetched category rows (top 250 rows max) from `/coins/markets`; the `/global` figure only provides context for SOL's share of the global market.
- **7-day change (canonical definition):** the 7d figure is the official CoinGecko rolling 7-day change (`price_change_percentage_7d_in_currency`) from `/coins/markets`. It is NOT recomputed from the chart endpoints. The chart prioritises the `sparkline_in_7d` series from the same response, so the sparkline endpoints may differ from the displayed 7d figure and from the current SOL price. Where the 7d figure appears today (live, 9 Dec 2026, verified with cache bypass): in Block 1 ("Latest numbers"), in the chart caption next to the 7-day sparkline, and in the copy-ready recap draft. The insight block shows it only when the ATH/trend lens is selected. The chart caption states the endpoint note: the official rolling 7d change is the markets field, not recomputed from chart endpoints, and sparkline endpoints are sampled prices that may differ from the current SOL price because of sample timing.
- **Movers:** top 5 gainers + top 5 losers over 24h from the CoinGecko Solana Ecosystem category. Filters: minimum market cap US$50M, minimum volume US$500K, stablecoins excluded, plus a cross-chain token exclusion list.
- **What's new:** new DEX pools from the last 24 hours (several `new_pools` pages scanned), minimum reserve US$10K, null reserves excluded, with new-pool/spam risk labels. Trending pools are clearly labelled as trending pools, not new pools.
- **Ecosystem aggregates + global market-category context:** Solana ecosystem aggregates from `/coins/markets` category data, plus daily snapshots where available; `/coins/categories` is not used for solana-ecosystem because its data is null.
- **One insight:** one daily paragraph from five rotating lenses (SOL vs the market, position within the range, distance from ATH and trend, volume vs market cap, SOL dominance). No price predictions and no buy or sell calls.

The recap is served from a server cache — the current MVP uses a 5-minute cache. A daily recap at 07:00 WITA with a 24-hour cache is the target schedule; it applies once daily scheduling is installed, not in the current MVP behaviour. Every figure shows its source `last_updated` / `updated_at`. Timestamps on the live page are shown in UTC first, with WITA (UTC+8) as a companion.

## Solana

Solana ecosystem market data and Solana onchain data (DEX pools, tokens, trades) are the core of this product; Block 4 uses Solana ecosystem aggregates + global market-category context. A Solana wallet watchlist (Phantom/Solflare) is additional scope — only once the core is done.

## Team

Built 9–15 December 2026 for the Long Tail hackathon (CoinGecko × Superteam Earn), Analytics, Data & Media track. Product coordinator: Susan (@novananda_nh on X).

Market data by CoinGecko.

