<?php
// Solana Daily Pulse — example server configuration (no real key).
// Copy this file OUTSIDE the web docroot, rename the copy to
// solana-daily-pulse-config.php, fill in your own CoinGecko key there,
// set its permission to 0600, and delete the example from the docroot.
// Never commit the real config or a real key to a repository.
// api/pulse.php reads this file by default from the docroot's parent
// folder; PULSE_CONFIG_PATH can point elsewhere. Server environment
// variables with the same names below override these values.
// An empty COINGECKO_API_KEY makes the page show sample data.
return [
    'COINGECKO_API_KEY' => '',
    'COINGECKO_API_BASE' => 'https://pro-api.coingecko.com/api/v3',
    'COINGECKO_API_KEY_HEADER' => 'x-cg-pro-api-key',
    // Optional; defaults are outside the docroot when omitted:
    // 'PULSE_CACHE_DIR' => '/path/outside/docroot/solana-daily-pulse-cache',
    // 'PULSE_SNAPSHOT_PATH' => '/path/outside/docroot/solana-daily-pulse-cache/snapshot.json',
];
