const $ = (id) => document.getElementById(id);
const esc = (s) => String(s ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const money = (v) => v == null ? "—" : new Intl.NumberFormat("en-US",{style:"currency",currency:"USD",notation:"compact",maximumFractionDigits:2}).format(v);
const price = (v) => v == null ? "—" : new Intl.NumberFormat("en-US",{style:"currency",currency:"USD",maximumFractionDigits:v < 1 ? 6 : 2}).format(v);
const pct = (v) => v == null ? "—" : `${v >= 0 ? "+" : ""}${v.toFixed(2)}%`;
const cls = (v) => v == null ? "" : v >= 0 ? "up" : "down";
const when = (iso) => {
  if (!iso) return "—";
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return "—";
  const utcDate = date.toLocaleDateString("en-US", { timeZone: "UTC", month: "short", day: "numeric", year: "numeric" });
  const utcTime = date.toLocaleTimeString("en-GB", { timeZone: "UTC", hour: "2-digit", minute: "2-digit", hourCycle: "h23" });
  const witaTime = date.toLocaleTimeString("en-GB", { timeZone: "Asia/Makassar", hour: "2-digit", minute: "2-digit", hourCycle: "h23" });
  return `${utcDate}, ${utcTime} UTC (${witaTime} WITA, UTC+8)`;
};
const whenUtc = (iso) => {
  if (!iso) return "created — UTC";
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return "created — UTC";
  const utcDate = date.toLocaleDateString("en-US", { timeZone: "UTC", month: "short", day: "numeric", year: "numeric" });
  const utcTime = date.toLocaleTimeString("en-GB", { timeZone: "UTC", hour: "2-digit", minute: "2-digit", second: "2-digit", hourCycle: "h23" });
  return `created ${utcDate}, ${utcTime} UTC`;
};
const poolAge = (pool, generatedAt) => {
  const created = Date.parse(pool?.createdAt), pulled = Date.parse(generatedAt);
  if (!Number.isFinite(created) || !Number.isFinite(pulled)) return "age — at pull time";
  const minutes = Math.max(0, Math.round((pulled - created) / 60000));
  return minutes < 60 ? `${Math.max(1, minutes)} min before pull` : `${(minutes / 60).toFixed(1)}h before pull`;
};

function stat(label, value, sub = "", valueCls = "") {
  return `<div class="stat"><div class="sub">${esc(label)}</div><div class="stat-value ${valueCls}">${esc(value)}</div>${sub ? `<div class="sub">${esc(sub)}</div>` : ""}</div>`;
}

function renderToday(d) {
  const sol = d.today?.sol, g = d.today?.global;
  if (!sol) return '<p class="sub">SOL data is not available yet (sample mode shows —, never invented numbers).</p>';
  return `<div class="stats">
    ${stat("SOL price", price(sol.priceUsd), `24h ${pct(sol.change24hPercent)}`, cls(sol.change24hPercent))}
    ${stat("Change 1h / rolling 7d / 30d", `${pct(sol.change1hPercent)} / ${pct(sol.change7dPercent)} / ${pct(sol.change30dPercent)}`, "CoinGecko markets")}
    ${stat("24h range", `${price(sol.low24hUsd)} – ${price(sol.high24hUsd)}`)}
    ${stat("Market cap", money(sol.marketCapUsd), sol.marketCapRank ? `rank #${sol.marketCapRank}` : "")}
    ${stat("24h volume", money(sol.volume24hUsd))}
    ${stat("ATH", price(sol.athUsd), `${pct(sol.athChangePercent)} from ATH`)}
    ${stat("Circulating / total supply", `${money(sol.circulatingSupply).replace("$","")} / ${money(sol.totalSupply).replace("$","")}`)}
    ${stat("SOL dominance (global)", g?.solDominancePercent == null ? "—" : g.solDominancePercent.toFixed(2) + "%", g ? `global market ${money(g.totalMarketCapUsd)} (${pct(g.marketCapChange24hPercent)} 24h)` : "")}
    ${stat("Category-row computed sum (market cap)", money(d.category?.ecosystem?.marketCapUsd), "computed sum across up to 250 rows tagged solana-ecosystem by CoinGecko; not a pure ecosystem total — cross-chain/wrapped/stablecoin rows may be included and overlaps are not removed")}
  </div><p class="sub">SOL updated ${when(sol.lastUpdated)} · global ${when(g?.updatedAt)}</p>`;
}

function renderChart(d) {
  const pts = (d.chart7d?.points || []).map(p => p.priceUsd).filter(v => v != null);
  if (pts.length < 2) return '<p class="sub">7-day chart is not available yet.</p>';
  const min = Math.min(...pts), max = Math.max(...pts), span = max - min || 1;
  const coords = pts.map((v,i) => `${(i/(pts.length-1))*100},${36 - ((v-min)/span)*32}`).join(" ");
  return `<svg viewBox="0 0 100 40" preserveAspectRatio="none" role="img" aria-label="SOL 7-day chart from ${price(pts[0])} to ${price(pts.at(-1))}"><polyline points="${coords}" fill="none" stroke="#14f195" stroke-width="1.6"/></svg><p class="sub">${esc(d.chart7d?.sourceLabel || "CoinGecko 7-day sparkline")}: ${price(pts[0])} → ${price(pts.at(-1))}. ${d.chart7d?.changeSource === "daily chart endpoints" ? `Daily endpoint change ${pct(d.chart7d.changePercent)} (fallback window, not CoinGecko's official rolling 7d change above). Note: Daily chart endpoints are sampled prices and may differ from the current SOL price because of sample timing.` : `CoinGecko official rolling 7d change ${pct(d.chart7d?.changePercent)} (markets field, not recomputed from chart endpoints). Note: Sparkline endpoints are sampled prices and may differ from the current SOL price because of sample timing. CoinGecko's official rolling 7d change is not calculated from the sparkline's first and last points, so the two percentages may differ.`}</p>`;
}

function coinRows(coins) {
  if (!coins?.length) return '<p class="sub">No tokens pass the filters yet.</p>';
  return coins.map(c => `<div class="row"><div><div class="name">${esc(c.symbol)} · ${esc(c.name)}</div><div class="sub">${price(c.priceUsd)} · MCap ${money(c.marketCapUsd)} · Vol ${money(c.volume24hUsd)}</div></div><div class="value ${cls(c.change24hPercent)}">${pct(c.change24hPercent)}<div class="sub">24h price</div></div></div>`).join("");
}

function poolRows(pools, generatedAt) {
  const items = pools?.items || [];
  if (!items.length) return '<p class="sub">No pools meet the minimum reserve right now.</p>';
  return items.map(p => `<div class="row"><div><div class="name">${esc(p.name)}</div><div class="sub">${esc(p.dex)} · ${poolAge(p, generatedAt)} · ${whenUtc(p.createdAt)}${p.addressShort ? ` · ${esc(p.addressShort)}` : ""}</div><div class="risk">${esc(p.riskLabel || "")}</div></div><div class="value">${money(p.reserveUsd)}<div class="sub">reserve · 24h volume ${money(p.volume24hUsd)}</div></div></div>`).join("");
}

function renderCategory(d) {
  const eco = d.category?.ecosystem, cats = d.category?.globalCategories || [], snap = d.category?.snapshot;
  const ecoHtml = eco ? `<div class="stats">
      ${stat("Category-row computed sum (market cap)", money(eco.marketCapUsd), `${eco.coinCount} tagged category rows; not a pure ecosystem total`)}
      ${stat("Share of global market", eco.shareOfGlobalPercent == null ? "—" : eco.shareOfGlobalPercent.toFixed(2) + "%")}
      ${stat("Weighted 24h change", pct(eco.weightedChange24hPercent), "", cls(eco.weightedChange24hPercent))}
      ${stat("Category-row computed sum (24h volume)", money(eco.volume24hUsd), "same tagged rows and overlap caveat as market cap")}
    </div><p class="sub">${esc(eco.method)}</p>`
    : '<p class="sub">Ecosystem aggregate is not available yet.</p>';
  const snapHtml = snap?.available
    ? `<p class="sub">Comparison snapshot ${esc(snap.previousDate)} (WITA date): share changed by ${snap.shareDeltaPp == null ? "—" : pct(snap.shareDeltaPp) + " percentage points"}.</p>`
    : `<p class="sub">${esc(snap?.note || "")}</p>`;
  const catHtml = cats.length
    ? `<h3>Top global categories (labels as provided)</h3>` + cats.map(c => `<div class="row"><div><div class="name">${esc(c.name)}</div><div class="sub">Vol ${money(c.volume24hUsd)} · ${when(c.updatedAt)}</div></div><div class="value">${money(c.marketCapUsd)}<div class="sub ${cls(c.marketCapChange24hPercent)}">${pct(c.marketCapChange24hPercent)} 24h</div></div></div>`).join("")
    : "";
  return ecoHtml + snapHtml + catHtml;
}

function makeRecap(d) {
  const line = (c) => `${c.symbol} ${pct(c.change24hPercent)}`;
  const sol = d.today?.sol;
  return `${d.isSample ? "[SAMPLE DATA — NOT MARKET DATA]\n" : ""}${d.isStale ? `[STALE DATA — last good snapshot as of ${when(d.staleAsOf || d.generatedAt)}; not live]\n` : ""}Solana Daily Pulse — ${when(d.generatedAt)}
1. Latest numbers: SOL ${price(sol?.priceUsd)} (${pct(sol?.change24hPercent)} 24h; CoinGecko official rolling 7d ${pct(sol?.change7dPercent)}), market cap ${money(sol?.marketCapUsd)}, volume ${money(sol?.volume24hUsd)}
2. What's moving (${d.movers?.label || "CoinGecko Solana Ecosystem category"}; filtered: market cap ≥ US$50M, 24h volume ≥ US$500K, stablecoin and five named cross-chain exclusions): gainers ${d.gainers.map(line).join(", ") || "—"}; losers ${d.losers.map(line).join(", ") || "—"}
3. ${d.pools?.label || "New pools"} (source: CoinGecko onchain (Solana network); ages measured at generatedAt/pull time): ${(d.pools?.items || []).slice(0,3).map(p => `${p.name} (${poolAge(p, d.generatedAt)}; ${whenUtc(p.createdAt)}; reserve ${money(p.reserveUsd)}, 24h volume ${money(p.volume24hUsd)})`).join(", ") || "—"}
4. Category-row computed sum (market cap and 24h volume summed by this app across up to 250 rows tagged solana-ecosystem by CoinGecko; not a pure ecosystem total or CoinGecko category total; cross-chain/wrapped/stablecoin rows may be included and overlaps/double counting are not removed): market cap ${money(d.category?.ecosystem?.marketCapUsd)} (${d.category?.ecosystem?.shareOfGlobalPercent == null ? "—" : d.category.ecosystem.shareOfGlobalPercent.toFixed(2) + "% global"}), 24h volume ${money(d.category?.ecosystem?.volume24hUsd)}
5. One insight (interpretation, descriptive only; no cause claimed): ${d.insight?.text || "—"}

Data by CoinGecko API`;
}

function wrapText(ctx, text, x, y, maxWidth, lineHeight, maxLines) {
  const words = String(text || "").split(/\s+/);
  let line = "", lines = 0;
  for (const word of words) {
    const test = line ? `${line} ${word}` : word;
    if (ctx.measureText(test).width > maxWidth && line) {
      ctx.fillText(line, x, y); y += lineHeight; lines++; line = word;
      if (lines >= maxLines) return y;
    } else line = test;
  }
  if (line && lines < maxLines) { ctx.fillText(line, x, y); y += lineHeight; }
  return y;
}

function drawShareCard(d) {
  const canvas = $("share-card"), ctx = canvas.getContext("2d");
  const grad = ctx.createLinearGradient(0, 0, 1200, 630);
  grad.addColorStop(0, "#07111f"); grad.addColorStop(1, "#2b1658");
  ctx.fillStyle = grad; ctx.fillRect(0, 0, 1200, 630);
  ctx.fillStyle = "#14f195"; ctx.font = "700 26px system-ui, sans-serif";
  ctx.fillText("SOLANA DAILY PULSE", 64, 84);
  ctx.fillStyle = "#eef6ff"; ctx.font = "800 64px system-ui, sans-serif";
  const sol = d.today?.sol;
  ctx.fillText(sol ? `SOL ${price(sol.priceUsd)}  ${pct(sol.change24hPercent)}` : "SOL —", 64, 168);
  ctx.font = "400 30px system-ui, sans-serif"; ctx.fillStyle = "#cfe2f5";
  const top = d.gainers?.[0], bottom = d.losers?.[0];
  ctx.fillText(`24h gainers: ${top ? `${top.symbol} ${pct(top.change24hPercent)}` : "—"}   24h losers: ${bottom ? `${bottom.symbol} ${pct(bottom.change24hPercent)}` : "—"} (filtered category)`, 64, 236);
  ctx.fillText(`${d.pools?.label || "New pools"}: ${d.pools?.items?.[0]?.name || "—"}${d.pools?.items?.[0] ? ` · ${poolAge(d.pools.items[0], d.generatedAt)} · ${whenUtc(d.pools.items[0].createdAt)}` : ""}`, 64, 292);
  ctx.font = "400 28px system-ui, sans-serif"; ctx.fillStyle = "#eef6ff";
  wrapText(ctx, d.insight?.text || "", 64, 360, 1072, 40, 4);
  ctx.font = "600 24px system-ui, sans-serif"; ctx.fillStyle = "#9db4cc";
  ctx.fillText(`${when(d.generatedAt)} · Data by CoinGecko API`, 64, 566);
  if (d.isSample) {
    ctx.fillStyle = "#ffe2a0"; ctx.font = "800 34px system-ui, sans-serif";
    ctx.fillText("SAMPLE DATA — NOT MARKET DATA", 64, 610);
  } else if (d.isStale) {
    ctx.fillStyle = "#ffe2a0"; ctx.font = "800 34px system-ui, sans-serif";
    ctx.fillText(`STALE DATA — as of ${when(d.staleAsOf || d.generatedAt)}`, 64, 610);
  }
}

let current = null;
async function load() {
  try {
    let res = await fetch("api/pulse", {headers:{accept:"application/json"}, signal: AbortSignal.timeout(20000)});
    if (!res.ok) res = await fetch("api/pulse.php", {headers:{accept:"application/json"}, signal: AbortSignal.timeout(20000)});
    if (!res.ok) throw new Error("proxy");
    const d = await res.json();
    current = d;
    $("status").textContent = d.isSample ? d.notice
      : d.isStale ? `Stale data — last good snapshot as of ${when(d.staleAsOf || d.generatedAt)} (not live)${d.notice ? ` · ${d.notice}` : ""}`
      : `Live data · ${when(d.generatedAt)}${d.notice ? ` · ${d.notice}` : ""}`;
    $("status").classList.toggle("sample", d.isSample || d.isStale);
    $("today").innerHTML = renderToday(d);
    $("chart").innerHTML = renderChart(d);
    const crossChainExclusions = d.movers?.filters?.crossChainExclusions?.join(", ") || "chainlink, aave, ethena, starknet, injective-protocol";
    $("movers-label").textContent = `${d.movers?.label || ""} · filters: market cap ≥ US$50M + 24h volume ≥ US$500K, named stablecoin ID/symbol exclusions; five named cross-chain exclusions: ${crossChainExclusions}; not an exhaustive cross-chain filter, so other cross-chain tokens may remain · ${d.movers?.eligibleCount ?? "—"} of ${d.movers?.scannedCount ?? "—"} pass`;
    $("gainers").innerHTML = coinRows(d.gainers);
    $("losers").innerHTML = coinRows(d.losers);
    $("pools-label").textContent = `${d.pools?.label || ""} · source: CoinGecko onchain (Solana network) · pool volume shown is 24h volume · ages measured at generatedAt/pull time, with exact createdAt UTC shown · reserve ≥ ${money(d.pools?.minReserveUsd)} · scanned ${d.pools?.scannedPages ?? 0} pages`;
    $("pools").innerHTML = poolRows(d.pools, d.generatedAt);
    $("category").innerHTML = renderCategory(d);
    $("insight").textContent = d.insight?.text ? `${d.insight.label || "Interpretation — descriptive only; no cause is claimed."} ${d.insight.text}` : "—";
    $("insight-asof").textContent = d.insight?.asOf ? `Based on data as of ${when(d.insight.asOf)} · no price prediction, no buy/sell call.` : "";
    $("recap").value = makeRecap(d);
    $("method").textContent = d.methodology;
    drawShareCard(d);
  } catch {
    const msg = "Data could not be loaded: CoinGecko is unavailable and no last good snapshot is stored yet. Please retry later.";
    $("status").textContent = msg;
    $("status").classList.add("sample");
    for (const id of ["today", "chart", "gainers", "losers", "pools", "category"]) $(id).innerHTML = `<p class="sub">${msg}</p>`;
    $("insight").textContent = msg;
    $("recap").value = msg;
    $("method").textContent = msg;
  }
}
$("copy").addEventListener("click", async () => {
  await navigator.clipboard.writeText($("recap").value);
  $("copy").textContent = "Copied";
});
$("download-card").addEventListener("click", () => {
  const a = document.createElement("a");
  a.href = $("share-card").toDataURL("image/png");
  a.download = `solana-daily-pulse${current?.isSample ? "-sample" : current?.isStale ? "-stale" : ""}.png`;
  a.click();
});
$("share-card-btn").addEventListener("click", async () => {
  const text = $("recap").value;
  try {
    if (navigator.share) await navigator.share({ title: "Solana Daily Pulse", text });
    else { await navigator.clipboard.writeText(text); $("share-card-btn").textContent = "Text copied"; }
  } catch { /* user cancelled share sheet */ }
});
load();
