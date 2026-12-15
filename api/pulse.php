<?php
// Solana Daily Pulse — cPanel/PHP proxy, equivalent to lib/pulse.mjs (Brief v4).
// The API key is read only from the server environment or a config file
// OUTSIDE the docroot; it is never sent to the browser. Every CoinGecko
// path below is fixed server-side (allowlist by construction, no open proxy).
// Aggregate note: Block 4 is a computed sum across up to 250 rows tagged
// solana-ecosystem by CoinGecko; tagging may include cross-chain, wrapped,
// or stablecoin rows, and overlaps/double counting are not removed.

declare(strict_types=1);

const PULSE_MOVER_LABEL = 'CoinGecko Solana Ecosystem category';
const PULSE_MOVER_MIN_MARKET_CAP_USD = 50000000;
const PULSE_MOVER_MIN_VOLUME_USD = 500000;
const PULSE_POOL_MIN_RESERVE_USD = 10000;
const PULSE_POOL_MAX_PAGES = 5;
const PULSE_POOL_WINDOW_MS = 86400000;
const PULSE_CACHE_TTL_SECONDS = 300; // assembled pulse cache: 5 minutes
const PULSE_POOL_CACHE_TTL_SECONDS = 60;
const PULSE_CROSS_CHAIN_EXCLUSIONS = ['chainlink', 'aave', 'ethena', 'starknet', 'injective-protocol'];
const PULSE_CROSS_CHAIN_EXCLUSION_NOTE = 'five named cross-chain exclusions applied (chainlink, aave, ethena, starknet, injective-protocol); '
    . 'this is not an exhaustive cross-chain filter, so other cross-chain tokens may remain if CoinGecko includes them in the category';
const PULSE_POOL_SOURCE_LABEL = 'CoinGecko onchain (Solana network)';
const PULSE_TIME_DISPLAY_DEFINITION = 'Timestamps are shown in UTC first, with WITA (UTC+8) as a companion time, for example Dec 9, 2026, 03:19 UTC (11:19 WITA, UTC+8).';
const PULSE_WINDOW_DEFINITION = 'Change windows (1h, 24h, rolling 7d, 30d) are trailing windows ending when the data was fetched, not calendar days in any timezone.';
const PULSE_INSIGHT_LABEL = 'Interpretation — descriptive only; no cause is claimed.';
const PULSE_CHANGE_7D_DEFINITION = 'Canonical 7d change: CoinGecko\'s official rolling 7-day price_change_percentage_7d_in_currency from /coins/markets. It appears in Block 1, the chart caption, and the copy-ready recap, and in Block 5 only when the ATH-distance/trend lens is selected. It is not recomputed from chart endpoints. Sparkline endpoints are sampled prices and may differ from the current SOL price because of sample timing; a first-to-last sparkline calculation may therefore differ from CoinGecko\'s official rolling 7d change. '
    . 'The chart prefers sparkline_in_7d from that same /coins/markets response. Only if the sparkline is unavailable does it fall back to daily points from /coins/solana/market_chart?days=7&interval=daily, whose first-to-last endpoint change uses a different daily-sample window and is labelled separately, not as the rolling 7d change.';
const PULSE_STABLECOIN_IDS = ['tether', 'usd-coin', 'dai', 'usds', 'pyusd', 'first-digital-usd', 'true-usd', 'ethena-usde', 'usdd', 'frax', 'paypal-usd', 'bridged-usdc', 'wrapped-usdc'];
const PULSE_STABLECOIN_SYMBOLS = ['USDT', 'USDC', 'DAI', 'USDS', 'PYUSD', 'FDUSD', 'TUSD', 'USDE', 'USDD', 'FRAX', 'BUSD', 'USDP'];

function pulse_num($v): ?float
{
    if ($v === null || $v === '' || is_bool($v) || !is_numeric($v)) return null;
    $n = (float) $v;
    return is_finite($n) ? $n : null;
}

function pulse_iso($v): ?string
{
    if (!$v || !is_string($v)) return null;
    $t = strtotime($v);
    return $t === false ? null : gmdate('Y-m-d\TH:i:s.000\Z', $t);
}

function pulse_short_address(?string $a): ?string
{
    if (!$a) return null;
    return strlen($a) > 12 ? substr($a, 0, 6) . '…' . substr($a, -4) : $a;
}

// ---------- Block 1: Latest numbers ----------
function pulse_normalize_sol(?array $row): ?array
{
    if (!$row) return null;
    $pct = static function (string $k) use ($row): ?float {
        return pulse_num($row["price_change_percentage_{$k}_in_currency"] ?? $row["price_change_percentage_{$k}"] ?? null);
    };
    $spark = [];
    foreach (($row['sparkline_in_7d']['price'] ?? []) as $v) {
        $n = pulse_num($v);
        if ($n !== null) $spark[] = $n;
    }
    return [
        'id' => $row['id'] ?? 'solana',
        'symbol' => strtoupper((string) ($row['symbol'] ?? 'SOL')),
        'name' => $row['name'] ?? 'Solana',
        'priceUsd' => pulse_num($row['current_price'] ?? null),
        'change1hPercent' => $pct('1h'),
        'change24hPercent' => $pct('24h'),
        'change7dPercent' => $pct('7d'),
        'change30dPercent' => $pct('30d'),
        'high24hUsd' => pulse_num($row['high_24h'] ?? null),
        'low24hUsd' => pulse_num($row['low_24h'] ?? null),
        'marketCapUsd' => pulse_num($row['market_cap'] ?? null),
        'marketCapRank' => pulse_num($row['market_cap_rank'] ?? null),
        'volume24hUsd' => pulse_num($row['total_volume'] ?? null),
        'circulatingSupply' => pulse_num($row['circulating_supply'] ?? null),
        'totalSupply' => pulse_num($row['total_supply'] ?? null),
        'athUsd' => pulse_num($row['ath'] ?? null),
        'athChangePercent' => pulse_num($row['ath_change_percentage'] ?? null),
        'sparkline7d' => $spark,
        'lastUpdated' => pulse_iso($row['last_updated'] ?? null),
    ];
}

function pulse_build_chart_7d(?array $sol, ?array $chartPayload = null): array
{
    $sparkline = is_array($sol['sparkline7d'] ?? null) ? $sol['sparkline7d'] : [];
    if (count($sparkline) >= 2) {
        $points = [];
        foreach ($sparkline as $i => $v) $points[] = ['t' => $i, 'priceUsd' => $v];
        return [
            'points' => $points,
            'source' => 'sparkline_in_7d',
            'sourceLabel' => 'CoinGecko 7-day sparkline',
            // Same rolling field as Block 1; never recomputed from chart ends.
            'changePercent' => $sol['change7dPercent'] ?? null,
            'changeSource' => 'price_change_percentage_7d_in_currency',
        ];
    }
    $points = [];
    foreach (($chartPayload['prices'] ?? []) as $pair) {
        if (!is_array($pair) || count($pair) < 2) continue;
        $price = pulse_num($pair[1]);
        if (is_numeric($pair[0]) && $price !== null) $points[] = ['t' => (float) $pair[0], 'priceUsd' => $price];
    }
    $endpointChange = count($points) >= 2 && $points[0]['priceUsd']
        ? (($points[count($points) - 1]['priceUsd'] / $points[0]['priceUsd']) - 1) * 100
        : null;
    return [
        'points' => $points,
        'source' => count($points) >= 2 ? 'market_chart_daily' : 'unavailable',
        'sourceLabel' => count($points) >= 2 ? 'CoinGecko daily market chart (fallback)' : '7-day chart unavailable',
        'changePercent' => $endpointChange,
        'changeSource' => count($points) >= 2 ? 'daily chart endpoints' : null,
    ];
}

function pulse_normalize_global(?array $payload): ?array
{
    if (!$payload) return null;
    $d = $payload['data'] ?? $payload;
    $updated = $d['updated_at'] ?? null;
    return [
        'totalMarketCapUsd' => pulse_num($d['total_market_cap']['usd'] ?? null),
        'totalVolumeUsd' => pulse_num($d['total_volume']['usd'] ?? null),
        'solDominancePercent' => pulse_num($d['market_cap_percentage']['sol'] ?? null),
        'btcDominancePercent' => pulse_num($d['market_cap_percentage']['btc'] ?? null),
        'ethDominancePercent' => pulse_num($d['market_cap_percentage']['eth'] ?? null),
        'marketCapChange24hPercent' => pulse_num($d['market_cap_change_percentage_24h_usd'] ?? null),
        'updatedAt' => is_numeric($updated) ? gmdate('Y-m-d\TH:i:s.000\Z', (int) $updated) : pulse_iso(is_string($updated) ? $updated : null),
    ];
}

// ---------- Block 2: What's moving (Brief v4 filters) ----------
function pulse_is_eligible_mover(array $coin): bool
{
    if (empty($coin['id']) || empty($coin['symbol'])) return false;
    if (in_array($coin['id'], PULSE_CROSS_CHAIN_EXCLUSIONS, true)) return false;
    if (in_array($coin['id'], PULSE_STABLECOIN_IDS, true) || in_array($coin['symbol'], PULSE_STABLECOIN_SYMBOLS, true)) return false;
    if ($coin['marketCapUsd'] === null || $coin['marketCapUsd'] < PULSE_MOVER_MIN_MARKET_CAP_USD) return false;
    if ($coin['volume24hUsd'] === null || $coin['volume24hUsd'] < PULSE_MOVER_MIN_VOLUME_USD) return false;
    return true;
}

function pulse_normalize_markets($rows): array
{
    $coins = [];
    foreach (is_array($rows) ? $rows : [] as $r) {
        if (!is_array($r) || empty($r['id']) || empty($r['symbol'])) continue;
        $coins[] = [
            'id' => $r['id'],
            'symbol' => strtoupper((string) $r['symbol']),
            'name' => $r['name'] ?? $r['id'],
            'priceUsd' => pulse_num($r['current_price'] ?? null),
            'change24hPercent' => pulse_num($r['price_change_percentage_24h_in_currency'] ?? $r['price_change_percentage_24h'] ?? null),
            'volume24hUsd' => pulse_num($r['total_volume'] ?? null),
            'marketCapUsd' => pulse_num($r['market_cap'] ?? null),
            'lastUpdated' => pulse_iso($r['last_updated'] ?? null),
        ];
    }
    $eligible = array_values(array_filter($coins, 'pulse_is_eligible_mover'));
    $byChange = array_values(array_filter($eligible, static fn($c) => $c['change24hPercent'] !== null));
    usort($byChange, static fn($a, $b) => $b['change24hPercent'] <=> $a['change24hPercent']);
    $rest = array_slice($byChange, 5);
    return [
        'label' => PULSE_MOVER_LABEL,
        'filters' => [
            'minMarketCapUsd' => PULSE_MOVER_MIN_MARKET_CAP_USD,
            'minVolumeUsd' => PULSE_MOVER_MIN_VOLUME_USD,
            'stablecoinsExcluded' => true,
            'crossChainExclusions' => PULSE_CROSS_CHAIN_EXCLUSIONS,
        ],
        'scannedCount' => count($coins),
        'eligibleCount' => count($eligible),
        'gainers' => array_slice($byChange, 0, 5),
        // Losers must not repeat gainers when few rows pass the filter.
        'losers' => array_reverse(array_slice($rest, -5)),
    ];
}

// ---------- Block 3: What's new (minimum reserve + risk label) ----------
function pulse_pool_risk_label(array $pool, int $nowMs): string
{
    $ageMs = $pool['createdAt'] ? $nowMs - strtotime($pool['createdAt']) * 1000 : null;
    if (($ageMs !== null && $ageMs < 3600000) || ($pool['reserveUsd'] !== null && $pool['reserveUsd'] < 50000)) {
        return 'High risk — very new pool/thin reserve, unverified; watch for spam';
    }
    return 'New-pool risk — unverified; watch for spam';
}

function pulse_normalize_pools(?array $payload, int $nowMs, string $kind = 'new'): array
{
    $included = [];
    foreach (($payload['included'] ?? []) as $x) {
        if (isset($x['type'], $x['id'])) $included[$x['type'] . ':' . $x['id']] = $x;
    }
    $out = [];
    foreach (($payload['data'] ?? []) as $pool) {
        $a = $pool['attributes'] ?? [];
        $dexId = $pool['relationships']['dex']['data']['id'] ?? null;
        $createdAt = pulse_iso($a['pool_created_at'] ?? null);
        $item = [
            'id' => $pool['id'] ?? null,
            'name' => $a['name'] ?? 'Unnamed pool',
            'dex' => $included['dex:' . $dexId]['attributes']['name'] ?? $dexId ?? 'DEX',
            'createdAt' => $createdAt,
            'ageHours' => $createdAt ? max(0.0, ($nowMs - strtotime($createdAt) * 1000) / 3600000) : null,
            'reserveUsd' => pulse_num($a['reserve_in_usd'] ?? null),
            'volume24hUsd' => pulse_num($a['volume_usd']['h24'] ?? null),
            'priceChange24hPercent' => pulse_num($a['price_change_percentage']['h24'] ?? null),
            'address' => $a['address'] ?? null,
            'addressShort' => pulse_short_address($a['address'] ?? null),
            'kind' => $kind,
        ];
        $item['riskLabel'] = pulse_pool_risk_label($item, $nowMs);
        $out[] = $item;
    }
    return $out;
}

function pulse_filter_pools(array $pools, int $nowMs, string $kind = 'new'): array
{
    return array_values(array_filter($pools, static function ($p) use ($nowMs, $kind) {
        if ($p['reserveUsd'] === null || $p['reserveUsd'] < PULSE_POOL_MIN_RESERVE_USD) return false;
        if ($kind === 'new') {
            if (!$p['createdAt']) return false;
            $age = $nowMs - strtotime($p['createdAt']) * 1000;
            if ($age < -300000 || $age > PULSE_POOL_WINDOW_MS) return false;
        }
        return true;
    }));
}

// ---------- Block 4: Solana ecosystem aggregate + global category context ----------
// Never use /coins/categories for solana-ecosystem: its fields are null
// (live check Dec 9, 2026). Market cap/volume are a computed sum across up
// to 250 tagged rows (per_page=250, page 1, market_cap_desc), not a pure
// ecosystem total; tagging/overlap caveats are stated in the method label.
function pulse_ecosystem_aggregate($rows, ?float $globalTotalMarketCapUsd): array
{
    $coins = [];
    foreach (is_array($rows) ? $rows : [] as $r) {
        $mc = pulse_num($r['market_cap'] ?? null);
        if ($mc === null) continue;
        $coins[] = [
            'marketCapUsd' => $mc,
            'change24hPercent' => pulse_num($r['price_change_percentage_24h_in_currency'] ?? $r['price_change_percentage_24h'] ?? null),
            'volume24hUsd' => pulse_num($r['total_volume'] ?? null),
        ];
    }
    $marketCap = array_sum(array_column($coins, 'marketCapUsd'));
    $volume = 0.0;
    foreach ($coins as $c) $volume += $c['volume24hUsd'] ?? 0;
    $weightedBase = 0.0;
    $weightedSum = 0.0;
    foreach ($coins as $c) {
        if ($c['change24hPercent'] === null) continue;
        $weightedBase += $c['marketCapUsd'];
        $weightedSum += $c['marketCapUsd'] * $c['change24hPercent'];
    }
    return [
        'coinCount' => count($coins),
        'marketCapUsd' => $coins ? $marketCap : null,
        'volume24hUsd' => $coins ? $volume : null,
        'shareOfGlobalPercent' => ($coins && $globalTotalMarketCapUsd) ? ($marketCap / $globalTotalMarketCapUsd) * 100 : null,
        'weightedChange24hPercent' => $weightedBase ? $weightedSum / $weightedBase : null,
        'method' => 'Computed sum by this app of market cap and 24h volume across up to the first 250 /coins/markets rows tagged solana-ecosystem by CoinGecko (per_page=250, ordered by market cap) — not a pure Solana-ecosystem total and not a CoinGecko category total. CoinGecko tagging may include cross-chain, wrapped, or stablecoin rows; overlaps/double counting are not removed. If the category exceeds 250, not every category token is included; 24h change is market-cap weighted.',
    ];
}

function pulse_normalize_global_categories($rows, int $limit = 5): array
{
    $cats = array_values(array_filter(is_array($rows) ? $rows : [], static fn($r) =>
        is_array($r) && ($r['id'] ?? null) !== 'solana-ecosystem' && pulse_num($r['market_cap'] ?? null) !== null));
    usort($cats, static fn($a, $b) => pulse_num($b['market_cap']) <=> pulse_num($a['market_cap']));
    return array_map(static fn($r) => [
        'id' => $r['id'],
        'name' => $r['name'] ?? $r['id'],
        'marketCapUsd' => pulse_num($r['market_cap'] ?? null),
        'marketCapChange24hPercent' => pulse_num($r['market_cap_change_24h'] ?? null),
        'volume24hUsd' => pulse_num($r['volume_24h'] ?? null),
        'updatedAt' => pulse_iso($r['updated_at'] ?? null),
    ], array_slice($cats, 0, $limit));
}

// ---------- Block 5: One insight (five rotating lenses) ----------
function pulse_fmt_pct(?float $v): string
{
    return $v === null ? '—' : ($v >= 0 ? '+' : '') . number_format($v, 2, '.', ',') . '%';
}

function pulse_fmt_usd(?float $v): string
{
    return $v === null ? '—' : '$' . number_format($v, $v < 1 ? 6 : 2, '.', ',');
}

function pulse_insight_metrics(?array $sol, ?array $global): array
{
    if (!$sol) return [];
    $range = ($sol['high24hUsd'] !== null && $sol['low24hUsd'] !== null && $sol['high24hUsd'] > $sol['low24hUsd'] && $sol['priceUsd'] !== null)
        ? (($sol['priceUsd'] - $sol['low24hUsd']) / ($sol['high24hUsd'] - $sol['low24hUsd'])) * 100 : null;
    return [
        'solChange24hPercent' => $sol['change24hPercent'],
        'globalChange24hPercent' => $global['marketCapChange24hPercent'] ?? null,
        'solVsGlobalPp' => ($sol['change24hPercent'] !== null && ($global['marketCapChange24hPercent'] ?? null) !== null)
            ? $sol['change24hPercent'] - $global['marketCapChange24hPercent'] : null,
        'rangePositionPercent' => $range,
        'athChangePercent' => $sol['athChangePercent'],
        'change7dPercent' => $sol['change7dPercent'],
        'change30dPercent' => $sol['change30dPercent'],
        'volumeToMarketCapPercent' => ($sol['volume24hUsd'] !== null && $sol['marketCapUsd'])
            ? ($sol['volume24hUsd'] / $sol['marketCapUsd']) * 100 : null,
        'solDominancePercent' => $global['solDominancePercent'] ?? null,
        'btcDominancePercent' => $global['btcDominancePercent'] ?? null,
        'ethDominancePercent' => $global['ethDominancePercent'] ?? null,
    ];
}

function pulse_range_position_label(float $percent): string
{
    if ($percent <= 10) return 'near the bottom';
    if ($percent <= 25) return 'in the lower quarter';
    if ($percent < 40) return 'below the midpoint';
    if ($percent <= 60) return 'around the midpoint';
    if ($percent < 75) return 'above the midpoint';
    if ($percent < 90) return 'in the upper quarter';
    return 'near the top';
}

function pulse_build_insight(?array $sol, ?array $global, int $nowMs, ?float $previousDominancePercent = null): array
{
    $m = pulse_insight_metrics($sol, $global);
    $asOf = $sol['lastUpdated'] ?? $global['updatedAt'] ?? null;
    if (!$sol || $sol['priceUsd'] === null) {
        return ['lens' => null, 'label' => PULSE_INSIGHT_LABEL, 'metrics' => $m, 'asOf' => $asOf, 'text' => 'Insight unavailable: SOL data is not available yet. No numbers are invented.'];
    }
    $lenses = ['sol-vs-market', 'range-position', 'ath-distance', 'volume-to-market-cap', 'sol-dominance'];
    $dayKey = (new DateTimeImmutable('@' . intdiv($nowMs, 1000)))
        ->setTimezone(new DateTimeZone('Asia/Makassar'))->format('Y-m-d');
    $dayNum = intdiv(strtotime($dayKey . 'T00:00:00Z'), 86400);
    $lens = $lenses[(($dayNum % 5) + 5) % 5];
    if ($lens === 'sol-dominance' && $previousDominancePercent === null) $lens = 'sol-vs-market';

    if ($lens === 'sol-vs-market' && $m['solVsGlobalPp'] !== null) {
        $rel = $m['solVsGlobalPp'] > 0.1 ? 'relatively stronger than the global market'
            : ($m['solVsGlobalPp'] < -0.1 ? 'relatively weaker than the global market' : 'in line with the global market');
        $text = 'SOL moved ' . pulse_fmt_pct($m['solChange24hPercent']) . ' in 24h while global market cap moved '
            . pulse_fmt_pct($m['globalChange24hPercent']) . ' — SOL was ' . $rel . ' over the trailing 24h (a gap of '
            . pulse_fmt_pct($m['solVsGlobalPp']) . ' percentage points). Next check: whether this gap persists or closes.';
    } elseif ($lens === 'range-position' && $m['rangePositionPercent'] !== null) {
        $where = pulse_range_position_label($m['rangePositionPercent']);
        $text = 'SOL at ' . pulse_fmt_usd($sol['priceUsd']) . ' sits ' . $where . ' of its 24h range ('
            . pulse_fmt_usd($sol['low24hUsd']) . '–' . pulse_fmt_usd($sol['high24hUsd']) . '), at '
            . number_format($m['rangePositionPercent'], 0) . '% of the range. Next check: whether price holds this position or shifts toward the other end.';
    } elseif ($lens === 'ath-distance' && $m['athChangePercent'] !== null) {
        $text = 'SOL is ' . pulse_fmt_pct($m['athChangePercent']) . ' from its ATH of ' . pulse_fmt_usd($sol['athUsd'])
            . ', with rolling 7-day and 30-day changes of ' . pulse_fmt_pct($m['change7dPercent']) . ' and '
            . pulse_fmt_pct($m['change30dPercent']) . ' — shown next to the broader trend, with no cause claimed. Next check: whether the 7/30-day trend turns too or the trailing-24h move reverses.';
    } elseif ($lens === 'volume-to-market-cap' && $m['volumeToMarketCapPercent'] !== null) {
        $text = 'SOL 24h volume equals ' . number_format($m['volumeToMarketCapPercent'], 2) . '% of its market cap — read alongside the '
            . pulse_fmt_pct($m['solChange24hPercent']) . ' price change. Next check: whether this volume ratio rises or falls.';
    } elseif ($lens === 'sol-dominance' && $m['solDominancePercent'] !== null && $previousDominancePercent !== null) {
        $delta = $m['solDominancePercent'] - $previousDominancePercent;
        $text = 'SOL dominance is ' . number_format($m['solDominancePercent'], 2) . '% of global market cap ('
            . pulse_fmt_pct($delta) . ' percentage points from the previous snapshot), versus BTC at '
            . ($m['btcDominancePercent'] === null ? '—' : number_format($m['btcDominancePercent'], 2)) . '% and ETH at '
            . ($m['ethDominancePercent'] === null ? '—' : number_format($m['ethDominancePercent'], 2))
            . '%. Next check: whether SOL share expands or contracts again.';
    } else {
        $lens = 'sol-vs-market';
        $text = 'SOL is at ' . pulse_fmt_usd($sol['priceUsd']) . ' (' . pulse_fmt_pct($sol['change24hPercent'])
            . ' in 24h). Some comparison figures are not available from the API yet, so the insight is limited to this fact. Next check: whether the comparison data is complete.';
    }
    return ['lens' => $lens, 'label' => PULSE_INSIGHT_LABEL, 'metrics' => $m, 'asOf' => $asOf, 'text' => $text];
}

// ---------- Sample fallback (no key): same shape, no invented numbers ----------
function pulse_sample(int $nowMs): array
{
    $movers = pulse_normalize_markets([]);
    return [
        'mode' => 'sample',
        'isSample' => true,
        'isStale' => false,
        'staleAsOf' => null,
        'generatedAt' => gmdate('Y-m-d\TH:i:s.000\Z', intdiv($nowMs, 1000)),
        'timezoneLabel' => 'UTC (WITA, UTC+8)',
        'notice' => 'SAMPLE DATA — not market data. Add the CoinGecko key to the server configuration for live data.',
        'today' => ['sol' => null, 'global' => null],
        'movers' => $movers,
        'gainers' => $movers['gainers'],
        'losers' => $movers['losers'],
        'pools' => [
            'kind' => 'sample',
            'label' => 'New pools (sample)',
            'minReserveUsd' => PULSE_POOL_MIN_RESERVE_USD,
            'scannedPages' => 0,
            'items' => [[
                'id' => 'sample-pool', 'name' => 'EXAMPLE / SOL', 'dex' => 'Example DEX',
                'createdAt' => null, 'ageHours' => null, 'reserveUsd' => null,
                'volume24hUsd' => null, 'priceChange24hPercent' => null,
                'address' => null, 'addressShort' => null, 'kind' => 'sample',
                'riskLabel' => 'Sample — not a real pool',
            ]],
        ],
        'newPools' => [],
        'category' => [
            'ecosystem' => null,
            'globalCategories' => [],
            'snapshot' => ['available' => false, 'note' => 'Daily snapshot is not available in sample mode.'],
        ],
        'insight' => ['lens' => null, 'label' => PULSE_INSIGHT_LABEL, 'metrics' => new stdClass(), 'asOf' => null,
            'text' => 'Sample insight is not shown as market data. Set the server key for an insight from live data.'],
        'chart7d' => ['points' => [], 'source' => null, 'sourceLabel' => '7-day chart unavailable', 'changePercent' => null, 'changeSource' => null],
        'methodology' => 'Five Brief v4 blocks. Sample mode contains no market figures. ' . PULSE_TIME_DISPLAY_DEFINITION . ' ' . PULSE_WINDOW_DEFINITION . ' ' . PULSE_CHANGE_7D_DEFINITION,
        'attribution' => 'Data by CoinGecko API',
    ];
}

// ---------- Config: environment first, then config file outside docroot ----------
function pulse_default_config_path(): string
{
    // api/pulse.php lives in <docroot>/api/, so dirname(__DIR__, 2) is the
    // parent of the docroot — outside the web root on cPanel subdomains.
    return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'solana-daily-pulse-config.php';
}

function pulse_resolve_config(): array
{
    $config = [];
    $path = getenv('PULSE_CONFIG_PATH') ?: ($_SERVER['PULSE_CONFIG_PATH'] ?? '') ?: pulse_default_config_path();
    if (is_string($path) && $path !== '' && is_file($path)) {
        $loaded = require $path;
        if (is_array($loaded)) $config = $loaded;
    }
    foreach (['COINGECKO_API_KEY', 'COINGECKO_API_BASE', 'COINGECKO_API_KEY_HEADER', 'PULSE_CACHE_DIR', 'PULSE_SNAPSHOT_PATH'] as $name) {
        $env = getenv($name);
        if ($env === false || $env === '') $env = $_SERVER[$name] ?? '';
        if (is_string($env) && $env !== '') $config[$name] = $env;
    }
    if (empty($config['PULSE_CACHE_DIR'])) {
        $config['PULSE_CACHE_DIR'] = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'solana-daily-pulse-cache';
    }
    return $config;
}

function pulse_api_base(array $config): string
{
    $base = rtrim((string) ($config['COINGECKO_API_BASE'] ?? 'https://pro-api.coingecko.com/api/v3'), '/');
    $host = parse_url($base, PHP_URL_HOST);
    // Root/header for the Analyst key must be verified live once installed
    // privately: Demo = api.coingecko.com + x-cg-demo-api-key,
    // Pro/Analyst = pro-api.coingecko.com + x-cg-pro-api-key (defaults).
    if (!is_string($host) || !preg_match('/(^|\.)coingecko\.com$/', $host) || parse_url($base, PHP_URL_SCHEME) !== 'https') {
        return 'https://pro-api.coingecko.com/api/v3';
    }
    return $base;
}

function pulse_api_header(array $config): string
{
    $header = (string) ($config['COINGECKO_API_KEY_HEADER'] ?? 'x-cg-pro-api-key');
    return preg_match('/^[A-Za-z0-9-]+$/', $header) ? $header : 'x-cg-pro-api-key';
}

// ---------- File cache (outside docroot when possible, temp fallback) ----------
function pulse_cache_dir(array $config): ?string
{
    $dir = $config['PULSE_CACHE_DIR'] ?? null;
    if (!$dir) return null;
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (is_dir($dir) && is_writable($dir)) return $dir;
    $fallback = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'solana-daily-pulse-cache';
    if (!is_dir($fallback)) @mkdir($fallback, 0700, true);
    return (is_dir($fallback) && is_writable($fallback)) ? $fallback : null;
}

function pulse_cache_read(?string $dir, string $name): ?array
{
    if (!$dir) return null;
    $file = $dir . DIRECTORY_SEPARATOR . $name;
    if (!is_file($file)) return null;
    $raw = @file_get_contents($file);
    $data = $raw === false ? null : json_decode($raw, true);
    return is_array($data) && isset($data['at'], $data['value']) ? $data : null;
}

function pulse_cache_write(?string $dir, string $name, array $value, int $nowMs): void
{
    if (!$dir) return;
    $file = $dir . DIRECTORY_SEPARATOR . $name;
    $tmp = $file . '.' . getmypid() . '.tmp';
    $json = json_encode(['at' => $nowMs, 'value' => $value], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return;
    if (@file_put_contents($tmp, $json, LOCK_EX) !== false) {
        @chmod($tmp, 0600);
        @rename($tmp, $file);
    }
}

// ---------- Fetch layer: fixed allowlist paths, 429 backoff ----------
function pulse_http_fetch(string $url, array $headers): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $lines = [];
        foreach ($headers as $k => $v) $lines[] = $k . ': ' . $v;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_HTTPHEADER => $lines,
        ]);
        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('CoinGecko request failed: ' . $err);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $respHeaders = [];
        foreach (preg_split('/\r\n/', substr($raw, 0, $headerSize)) ?: [] as $line) {
            if (strpos($line, ':') !== false) {
                [$k, $v] = explode(':', $line, 2);
                $respHeaders[strtolower(trim($k))] = trim($v);
            }
        }
        return ['status' => $status, 'headers' => $respHeaders, 'body' => substr($raw, $headerSize)];
    }
    $lines = [];
    foreach ($headers as $k => $v) $lines[] = $k . ': ' . $v;
    $ctx = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => implode("\r\n", $lines),
        'timeout' => 12,
        'ignore_errors' => true,
        'follow_location' => 0,
    ]]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) throw new RuntimeException('CoinGecko request failed');
    $status = 0;
    $respHeaders = [];
    foreach (($http_response_header ?? []) as $line) {
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $mm)) $status = (int) $mm[1];
        elseif (strpos($line, ':') !== false) {
            [$k, $v] = explode(':', $line, 2);
            $respHeaders[strtolower(trim($k))] = trim($v);
        }
    }
    return ['status' => $status, 'headers' => $respHeaders, 'body' => $body];
}

function pulse_cg(string $path, string $key, array $config, callable $fetcher): array
{
    $url = pulse_api_base($config) . $path;
    $headers = ['accept' => 'application/json', pulse_api_header($config) => $key];
    $retryBaseMs = isset($config['PULSE_RETRY_BASE_MS']) ? (int) $config['PULSE_RETRY_BASE_MS'] : 1000;
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $res = $fetcher($url, $headers);
        $status = (int) ($res['status'] ?? 0);
        if ($status === 429 && $attempt < 2) {
            $retryAfter = pulse_num($res['headers']['retry-after'] ?? null);
            $waitMs = min($retryAfter !== null && $retryAfter > 0 ? (int) ($retryAfter * 1000) : $retryBaseMs * (2 ** $attempt), 5000);
            if ($waitMs > 0) usleep($waitMs * 1000);
            continue;
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('CoinGecko ' . $status . ' for ' . strtok($path, '?'));
        }
        $decoded = json_decode((string) ($res['body'] ?? ''), true);
        if (!is_array($decoded)) throw new RuntimeException('CoinGecko invalid JSON for ' . strtok($path, '?'));
        return $decoded;
    }
    throw new RuntimeException('CoinGecko 429 for ' . strtok($path, '?'));
}

function pulse_cg_or_null(string $path, string $key, array $config, callable $fetcher): ?array
{
    try {
        return pulse_cg($path, $key, $config, $fetcher);
    } catch (Throwable $e) {
        return null;
    }
}

// ---------- Snapshots (Block 4 share comparison) ----------
function pulse_snapshot_path(array $config, ?string $cacheDir): ?string
{
    if (!empty($config['PULSE_SNAPSHOT_PATH'])) return (string) $config['PULSE_SNAPSHOT_PATH'];
    return $cacheDir ? $cacheDir . DIRECTORY_SEPARATOR . 'snapshots.json' : null;
}

function pulse_load_snapshots(?string $path): array
{
    if (!$path || !is_file($path)) return [];
    $data = json_decode((string) @file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

function pulse_save_snapshots(?string $path, array $snapshots): void
{
    if (!$path) return;
    $dir = dirname($path);
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $tmp = $path . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, json_encode($snapshots, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false) {
        @chmod($tmp, 0600);
        @rename($tmp, $path);
    }
}

// ---------- Pools with 60-second cache + trending fallback ----------
function pulse_fetch_pools(string $key, array $config, callable $fetcher, int $nowMs, ?string $cacheDir): array
{
    $cached = pulse_cache_read($cacheDir, 'pools.json');
    if ($cached && $nowMs - (int) $cached['at'] < PULSE_POOL_CACHE_TTL_SECONDS * 1000) return $cached['value'];
    $seen = [];
    $collected = [];
    $scannedPages = 0;
    for ($page = 1; $page <= PULSE_POOL_MAX_PAGES; $page++) {
        $payload = pulse_cg("/onchain/networks/solana/new_pools?page={$page}&include=base_token,quote_token,dex", $key, $config, $fetcher);
        $scannedPages = $page;
        $rows = pulse_normalize_pools($payload, $nowMs, 'new');
        foreach (pulse_filter_pools($rows, $nowMs, 'new') as $p) {
            $dedupe = $p['address'] ?: $p['id'];
            if (!isset($seen[$dedupe])) {
                $seen[$dedupe] = true;
                $collected[] = $p;
            }
        }
        $allOlder = $rows && array_reduce($rows, static fn($carry, $p) =>
            $carry && $p['createdAt'] && $nowMs - strtotime($p['createdAt']) * 1000 > PULSE_POOL_WINDOW_MS, true);
        if (count($collected) >= 8 || $allOlder || count($rows) < 20) break;
    }
    if ($collected) {
        usort($collected, static fn($a, $b) => strtotime($b['createdAt']) <=> strtotime($a['createdAt']));
        $value = [
            'kind' => 'new',
            'label' => 'New DEX pools from the last 24h',
            'minReserveUsd' => PULSE_POOL_MIN_RESERVE_USD,
            'scannedPages' => $scannedPages,
            'items' => array_slice($collected, 0, 8),
        ];
    } else {
        // Trending fallback, labelled as trending — never as new pools.
        $payload = pulse_cg('/onchain/networks/solana/trending_pools?page=1&include=base_token,quote_token,dex', $key, $config, $fetcher);
        $value = [
            'kind' => 'trending',
            'label' => 'Trending pools (not new pools — no new pool met the minimum reserve)',
            'minReserveUsd' => PULSE_POOL_MIN_RESERVE_USD,
            'scannedPages' => $scannedPages,
            'items' => array_slice(pulse_filter_pools(pulse_normalize_pools($payload, $nowMs, 'trending'), $nowMs, 'trending'), 0, 8),
        ];
    }
    pulse_cache_write($cacheDir, 'pools.json', $value, $nowMs);
    return $value;
}

function pulse_get(array $config, ?callable $fetcher = null, ?int $nowMs = null): array
{
    $fetcher = $fetcher ?: 'pulse_http_fetch';
    $nowMs = $nowMs ?? (int) round(microtime(true) * 1000);
    $key = trim((string) ($config['COINGECKO_API_KEY'] ?? ''));
    if ($key === '') return pulse_sample($nowMs);
    $cacheDir = pulse_cache_dir($config);
    $cached = pulse_cache_read($cacheDir, 'pulse.json');
    if ($cached && $nowMs - (int) $cached['at'] < PULSE_CACHE_TTL_SECONDS * 1000) return $cached['value'];

    try {
        $solRows = pulse_cg('/coins/markets?vs_currency=usd&ids=solana&price_change_percentage=1h,24h,7d,30d&sparkline=true', $key, $config, $fetcher);
        $globalPayload = pulse_cg_or_null('/global', $key, $config, $fetcher);
        $categoryRows = pulse_cg('/coins/markets?vs_currency=usd&category=solana-ecosystem&order=market_cap_desc&per_page=250&page=1&price_change_percentage=24h', $key, $config, $fetcher);
        $categoriesPayload = pulse_cg_or_null('/coins/categories', $key, $config, $fetcher);

        $sol = pulse_normalize_sol($solRows[0] ?? null);
        // Prefer sparkline_in_7d from the same response as the rolling 7d
        // percentage; daily market_chart is only a labelled fallback.
        $chartPayload = count($sol['sparkline7d'] ?? []) >= 2
            ? null
            : pulse_cg_or_null('/coins/solana/market_chart?vs_currency=usd&days=7&interval=daily', $key, $config, $fetcher);
        $global = pulse_normalize_global($globalPayload);
        $movers = pulse_normalize_markets($categoryRows);
        $ecosystem = pulse_ecosystem_aggregate($categoryRows, $global['totalMarketCapUsd'] ?? null);

        $snapshotPath = pulse_snapshot_path($config, $cacheDir);
        $snapshots = pulse_load_snapshots($snapshotPath);
        $dayKey = (new DateTimeImmutable('@' . intdiv($nowMs, 1000)))
            ->setTimezone(new DateTimeZone('Asia/Makassar'))->format('Y-m-d');
        $priorKeys = array_values(array_filter(array_keys($snapshots), static fn($k) => $k < $dayKey));
        sort($priorKeys);
        $priorKey = $priorKeys ? end($priorKeys) : null;
        $prior = $priorKey ? $snapshots[$priorKey] : null;
        $snapshots[$dayKey] = [
            'shareOfGlobalPercent' => $ecosystem['shareOfGlobalPercent'],
            'solDominancePercent' => $global['solDominancePercent'] ?? null,
            'marketCapUsd' => $ecosystem['marketCapUsd'],
        ];
        pulse_save_snapshots($snapshotPath, $snapshots);

        $poolNotice = null;
        try {
            $pools = pulse_fetch_pools($key, $config, $fetcher, $nowMs, $cacheDir);
        } catch (Throwable $e) {
            $pools = ['kind' => 'unavailable', 'label' => 'New pools temporarily unavailable from the API',
                'minReserveUsd' => PULSE_POOL_MIN_RESERVE_USD, 'scannedPages' => 0, 'items' => []];
            $poolNotice = 'Pool data is temporarily unavailable from the API.';
        }


        $value = [
            'mode' => 'live',
            'isSample' => false,
            'isStale' => false,
            'staleAsOf' => null,
            'generatedAt' => gmdate('Y-m-d\TH:i:s.000\Z', intdiv($nowMs, 1000)),
            'timezoneLabel' => 'UTC (WITA, UTC+8)',
            'notice' => $poolNotice,
            'today' => ['sol' => $sol, 'global' => $global],
            'movers' => $movers,
            'gainers' => $movers['gainers'],
            'losers' => $movers['losers'],
            'pools' => $pools,
            'newPools' => $pools['kind'] === 'new' ? $pools['items'] : [],
            'category' => [
                'ecosystem' => $ecosystem,
                'globalCategories' => pulse_normalize_global_categories($categoriesPayload),
                'snapshot' => $prior ? [
                    'available' => true,
                    'previousDate' => $priorKey,
                    'shareDeltaPp' => ($ecosystem['shareOfGlobalPercent'] !== null && ($prior['shareOfGlobalPercent'] ?? null) !== null)
                        ? $ecosystem['shareOfGlobalPercent'] - $prior['shareOfGlobalPercent'] : null,
                ] : ['available' => false, 'note' => 'No previous stored snapshot is available yet, so share change versus a prior snapshot cannot be calculated. Global categories are shown with their labels as provided.'],
            ],
            'insight' => pulse_build_insight($sol, $global, $nowMs, isset($prior['solDominancePercent']) ? pulse_num($prior['solDominancePercent']) : null),
            'chart7d' => pulse_build_chart_7d($sol, $chartPayload),
            'methodology' => PULSE_TIME_DISPLAY_DEFINITION . ' ' . PULSE_WINDOW_DEFINITION . ' ' . PULSE_CHANGE_7D_DEFINITION . ' Block 2 uses the ' . PULSE_MOVER_LABEL . ', filtered to market cap ≥ US$50M and 24h volume ≥ US$500K, with the app\'s named stablecoin ID/symbol exclusions and ' . PULSE_CROSS_CHAIN_EXCLUSION_NOTE . '. '
                . 'Block 3 uses ' . PULSE_POOL_SOURCE_LABEL . ' data, checks up to ' . PULSE_POOL_MAX_PAGES . ' pages returned by new_pools, keeps pools created within the prior 24h with reserve ≥ US$10K, drops null reserves, and labels pool volume as 24h volume. Pool ages are measured against generatedAt (the pull time), not the viewer\'s clock, and each pool shows its exact createdAt date/time in UTC. If none pass, a trending fallback may be shown and is labelled trending, not new. '
                . 'Block 4 market cap and 24h volume are a computed sum by this app across up to the first 250 /coins/markets rows tagged solana-ecosystem by CoinGecko (per_page=250, ordered by market cap), not a pure Solana-ecosystem total and not a CoinGecko category total. CoinGecko tagging may include cross-chain, wrapped, or stablecoin rows; overlaps/double counting are not removed. If the category exceeds 250, not every category token is included. A prior-day snapshot comparison is shown only when a stored snapshot is available. Global categories are labelled as global, and /coins/categories is not used for solana-ecosystem (null fields). '
                . 'The assembled pulse may be cached for up to 5 minutes (pools: up to 60 seconds); if CoinGecko fails, the last good snapshot is shown explicitly as stale with its as-of time, never as live. The key stays on the server.',
            'attribution' => 'Data by CoinGecko API',
        ];
        pulse_cache_write($cacheDir, 'pulse.json', $value, $nowMs);
        return $value;
    } catch (Throwable $e) {
        // Last-good snapshot (file cache outside docroot): served explicitly
        // as stale with its as-of time, never as live.
        $lastGood = $cached['value'] ?? null;
        if (is_array($lastGood) && ($lastGood['mode'] ?? null) === 'live' && empty($lastGood['isSample'])
            && !empty($lastGood['generatedAt']) && strtotime((string) $lastGood['generatedAt']) !== false
            && !empty($lastGood['today']['sol'])) {
            $lastGood['mode'] = 'stale';
            $lastGood['isStale'] = true;
            $lastGood['staleAsOf'] = $lastGood['generatedAt'];
            $lastGood['notice'] = 'CoinGecko is unavailable right now; showing the last good snapshot as of '
                . $lastGood['generatedAt'] . ' (stale, not live).';
            return $lastGood;
        }
        throw $e;
    }
}

// ---------- Entry point (skipped when included by tests) ----------
if (!defined('PULSE_NO_RUN') && PHP_SAPI !== 'cli') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    try {
        echo json_encode(pulse_get(pulse_resolve_config()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(502);
        echo json_encode(['mode' => 'error', 'error' => 'CoinGecko data could not be loaded and no last good snapshot is stored yet. Please retry later.']);
    }
}
