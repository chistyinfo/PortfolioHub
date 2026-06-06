<?php
/**
 * api/dse_prices.php
 * Fetches DSE latest share prices from the LTP scroll page and returns JSON.
 * Source: https://www.dsebd.org/latest_share_price_scroll_by_ltp.php
 *
 * Column layout on that page (0-indexed td):
 *   0: #   1: Trading Code   2: LTP   3: High   4: Low   5: Close   6: YCP ...
 *
 * Query params:
 *   ?symbols=BEXIMCO,BATBC   — filter to specific symbols (comma-separated)
 *   ?debug=1                 — dump ALL parsed symbols + raw HTML snippet
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$url = 'https://www.dsebd.org/latest_share_price_scroll_by_ltp.php';

$ctx = stream_context_create([
    'http' => [
        'method'     => 'GET',
        'timeout'    => 15,
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
        'header'     => implode("\r\n", [
            "Accept: text/html,application/xhtml+xml",
            "Accept-Language: en-US,en;q=0.9",
            "Referer: https://www.dsebd.org/",
            "Cache-Control: no-cache",
        ]),
    ],
    'ssl' => [
        'verify_peer'      => false,
        'verify_peer_name' => false,
    ],
]);

$html = @file_get_contents($url, false, $ctx);

if ($html === false || strlen($html) < 500) {
    http_response_code(502);
    echo json_encode([
        'success' => false,
        'error'   => 'Could not reach DSE server. Response: ' . substr((string)$html, 0, 200),
    ]);
    exit;
}

// ── Parse with DOMDocument ────────────────────────────────────────────────────
$dom = new DOMDocument();
libxml_use_internal_errors(true);
$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
libxml_clear_errors();

$xpath  = new DOMXPath($dom);
$prices = [];   // [ 'SYMBOL' => (float) LTP ]

/**
 * Extract Trading Code + LTP from a single <tr>.
 * Col 1 = Trading Code (may be wrapped in <a href="...scrip...">)
 * Col 2 = LTP
 * Returns [symbol, price] or null if row is a header / empty.
 */
function parseRow(DOMElement $row): ?array
{
    $cells = $row->getElementsByTagName('td');
    if ($cells->length < 3) return null;          // header rows use <th>, skip

    $codeCell  = $cells->item(1);                 // Trading Code column
    $priceCell = $cells->item(2);                 // LTP column

    if (!$codeCell || !$priceCell) return null;

    // DSE wraps the code in <a href="/displayCompany.php?name=SYMBOL">SYMBOL</a>
    $anchors = $codeCell->getElementsByTagName('a');
    $symbol  = $anchors->length > 0
        ? trim($anchors->item(0)->textContent)
        : trim($codeCell->textContent);

    $symbol = strtoupper(preg_replace('/\s+/', '', $symbol));   // normalise

    $raw   = trim($priceCell->textContent);
    $price = floatval(str_replace([',', ' '], '', $raw));

    if ($symbol === '' || $price <= 0) return null;

    return [$symbol, $price];
}

// Strategy 1: id="myTable"  (DSE uses this id on most price pages)
// Strategy 2: any .table    (Bootstrap class fallback)
// Strategy 3: any table     (last resort DOM walk)
$tableSets = [
    $xpath->query('//table[@id="myTable"]//tr'),
    $xpath->query('//table[contains(@class,"table")]//tr'),
    $xpath->query('//table//tr'),
];

foreach ($tableSets as $rows) {
    if (!$rows || $rows->length < 2) continue;

    foreach ($rows as $row) {
        $result = parseRow($row);
        if ($result !== null) {
            [$sym, $ltp]  = $result;
            $prices[$sym] = $ltp;
        }
    }

    if (count($prices) > 10) break;   // meaningful data found — stop
}

// ── Last-resort regex (if DOM walk found nothing) ─────────────────────────────
if (count($prices) === 0) {
    // Matches: <td><a href="...scrip...">SYMBOL</a></td><td>PRICE</td>
    preg_match_all(
        '/<td[^>]*>\s*<a[^>]*href=[^>]*(?:scrip|displayCompany)[^>]*>([A-Z0-9]+)<\/a>\s*<\/td>\s*<td[^>]*>([\d,]+\.?\d*)<\/td>/i',
        $html,
        $m
    );
    if (!empty($m[1])) {
        foreach ($m[1] as $i => $sym) {
            $prices[strtoupper(trim($sym))] = floatval(str_replace(',', '', $m[2][$i]));
        }
    }
}

// ── Debug mode: ?debug=1 ──────────────────────────────────────────────────────
if (!empty($_GET['debug'])) {
    echo json_encode([
        'success'      => true,
        'source'       => $url,
        'total_parsed' => count($prices),
        'all_symbols'  => $prices,              // full symbol → LTP map
        'html_snippet' => substr($html, 0, 3000),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Optional symbol filter: ?symbols=A,B,C ───────────────────────────────────
$requested = [];
if (!empty($_GET['symbols'])) {
    $requested = array_map(
        'strtoupper',
        array_map('trim', explode(',', $_GET['symbols']))
    );
}

$filtered = [];
$notFound = [];
$fuzzyMap = [];   // requested key → actual DSE key (when fuzzy-matched)

foreach ($requested as $sym) {
    if (isset($prices[$sym])) {
        // Exact match
        $filtered[$sym] = $prices[$sym];
    } else {
        // Prefix fuzzy: e.g. "BEXIMCO" matches "BEXIMCO1" or vice-versa
        $found = false;
        foreach ($prices as $dseKey => $price) {
            if (strpos($dseKey, $sym) === 0 || strpos($sym, $dseKey) === 0) {
                $filtered[$sym] = $price;
                $fuzzyMap[$sym] = $dseKey;
                $found = true;
                break;
            }
        }
        if (!$found) $notFound[] = $sym;
    }
}

// No filter supplied → return everything
if (empty($requested)) {
    $filtered = $prices;
}

echo json_encode([
    'success'    => true,
    'source'     => $url,
    'timestamp'  => date('c'),
    'count'      => count($filtered),
    'prices'     => $filtered,       // { "BEXIMCO": 23.5, "BATBC": 680.0, … }
    'fuzzy_used' => $fuzzyMap,       // which symbols were fuzzy-matched and to what
    'not_found'  => $notFound,
    'tip'        => count($notFound) > 0
        ? 'Add ?debug=1 to see ALL symbols available on DSE to find the correct code'
        : null,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
