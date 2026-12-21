<?php
$lang = isset($_GET['lang']) && $_GET['lang'] === 'es' ? 'es' : 'en';
$is_en = $lang === 'en';

$t = [
    'title'        => $is_en ? 'Trusted Panama Stays - Verified Tourist Rentals' : 'Trusted Panama Stays - Hospedajes Verificados',
    // 2026-11-27: richer description (search results, link previews, AI crawlers)
    'description'  => $is_en
        ? 'Directory of legally registered lodging in Panama: hotels, hostels, apart-hotels, cabins and vacation rentals listed with the Panama Tourism Authority (ATP), updated from the official ATP report. Search by name, province or type and book with confidence.'
        : 'Directorio de hospedajes registrados legalmente en Panamá: hoteles, hostales, apartahoteles, cabañas y alquileres vacacionales inscritos en la Autoridad de Turismo de Panamá (ATP), actualizado con el reporte oficial de la ATP. Busque por nombre, provincia o tipo y reserve con confianza.',
    'canonical'    => $is_en ? 'https://trustedpanamastays.com/index.php' : 'https://trustedpanamastays.com/index.php?lang=es',
    'html_lang'    => $lang,
    'heading'      => 'Trusted Panama Stays',
    'subheading'   => $is_en ? 'Registered and verified hotels, apartments and vacation rentals in Panama' : 'Hoteles, apartamentos y alquileres vacacionales registrados y verificados en Panamá',
    'about_link'   => $is_en ? 'About us' : 'Quiénes somos',
    'about_href'   => 'about.html?lang=' . $lang,
    'lang_switch'  => $is_en ? 'Español' : 'English',
    'lang_href'    => $is_en ? 'index.php?lang=es' : 'index.php?lang=en',
   'atp_label'    => $is_en  ? 'Based on public data from' : 'Basado en datos públicos de',
    'updated'      => $is_en ? 'Updated:' : 'Actualizado:',
    'loading'      => $is_en ? 'Loading...' : 'Cargando...',
    'destacado'    => $is_en ? 'Featured Accomodations' : 'Hospedajes Destacados',
    'use_search'   => $is_en ? 'Use the search input and the filters to find specific accomodations' : 'Use la búsqueda o los filtros para encontrar hospedajes específicos',
    'search_ph'    => $is_en ? 'Search by name, location, type...' : 'Buscar por nombre, ubicación, tipo...',
    'search_btn'   => $is_en ? 'Search' : 'Buscar',
    'clear_btn'    => $is_en ? '✕ Clear' : '✕ Limpiar',
    'province_lbl' => $is_en ? 'Province' : 'Provincia',
    'province_all' => $is_en ? 'All Provinces' : 'Todas las Provincias',
    'type_lbl'     => $is_en ? 'Type' : 'Tipo',
    'type_all'     => $is_en ? 'All Types' : 'Todos los Tipos',
    'keyword_lbl'  => $is_en ? 'Features' : 'Características',
    'keyword_all'  => $is_en ? 'All Features' : 'Todas',
    'no_results'   => $is_en ? 'Use search or filters to find registered accommodations' : 'Use la búsqueda o los filtros para encontrar hospedajes registrados',
    'join_text'    => $is_en ? 'Do you own a property registered with ATP?' : '¿Es propietario de un hospedaje registrado ante la ATP?',
    'join_btn'     => $is_en ? 'Register your property →' : 'Registre su hospedaje →',
    'footer_data'  => $is_en ? 'Based on public data from the' : 'Basado en datos públicos de la',
    'footer_extra' => $is_en ? 'with additional data provided by our members' : 'con datos adicionales proporcionados por nuestros miembros',
    'footer_owned' => $is_en ? 'Trusted Panama Stays is owned by Tuscany Real Estates SA' : 'Trusted Panama Stays es propiedad de Tuscany Real Estates SA',
    'lang_js'      => $is_en ? 'en' : 'es',
];

// ── Server-render featured listings (SEO/crawler fallback) ──────────────────
// JS replaces this for real visitors after load; it exists purely so
// crawlers that don't (fully) execute JS still see real content instead of
// a bare "use search" placeholder — which was triggering Google's soft-404
// detection on this exact page.
require_once __DIR__ . '/includes/supabase-config.php';

function ssr_featured_listings() {
    $today = date('Y-m-d');
    $select = 'id,name,province,rental_type,slug,registry_source,apatel_member,atp_active';
    $url = SUPABASE_URL . '/rest/v1/listings?select=' . $select
         . '&feature_rank=gt.0&is_member=eq.true&membership_paid_until=gte.' . $today
         . '&order=feature_rank.asc';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'apikey: ' . SUPABASE_KEY,
            'Authorization: Bearer ' . SUPABASE_KEY,
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    $data = json_decode($body, true);
    return is_array($data) ? $data : [];
}
$ssr_listings = ssr_featured_listings();

// ── Server-render the stats line and ATP report date (SEO/crawler fallback) ──
// Without these the HTML only contained "Cargando..." here, and if the API was
// briefly unavailable the page showed an "updating the system" message —
// both made Google classify the homepage as Soft 404 (Oct 2026).
function ssr_stats($is_en) {
    $out = ['total' => null, 'date' => null];
    $headers = ['apikey: ' . SUPABASE_KEY, 'Authorization: Bearer ' . SUPABASE_KEY, 'Accept: application/json'];
    // number of currently registered listings (same rule as the stats API: in the latest ATP report, or MiCI)
    $ch = curl_init(SUPABASE_URL . '/rest/v1/listings?select=id&or=(atp_active.eq.true,registry_source.eq.mici)');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_NOBODY => false,
        CURLOPT_HTTPHEADER => array_merge($headers, ['Prefer: count=exact', 'Range: 0-0']),
        CURLOPT_TIMEOUT => 5, CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);
    if ($resp && preg_match('/content-range:\s*[^\/\r\n]*\/(\d+)/i', $resp, $m)) $out['total'] = (int)$m[1];
    // ATP report date, from the report's file name (…-VIGENTE-3-8-2026.pdf)
    // pdf_meta is not readable with the public key (RLS) — read it with the
    // server-side secret key (from the private .env; never sent to browsers)
    $metaKey = (defined('SUPABASE_SERVICE_KEY') && SUPABASE_SERVICE_KEY) ? SUPABASE_SERVICE_KEY : SUPABASE_KEY;
    $ch = curl_init(SUPABASE_URL . '/rest/v1/pdf_meta?select=pdf_url&order=last_updated.desc&limit=1');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER => ['apikey: ' . $metaKey, 'Authorization: Bearer ' . $metaKey, 'Accept: application/json']]);
    $rows = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    $pdf = is_array($rows) && !empty($rows[0]['pdf_url']) ? $rows[0]['pdf_url'] : '';
    if (preg_match('/(\d{1,2})-(\d{1,2})-(\d{4})\.pdf/i', $pdf, $d) && checkdate((int)$d[2], (int)$d[1], (int)$d[3])) {
        $mEn = ['January','February','March','April','May','June','July','August','September','October','November','December'];
        $mEs = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
        $day = (int)$d[1]; $mon = (int)$d[2] - 1; $yr = $d[3];
        $out['date'] = $is_en ? "{$mEn[$mon]} {$day}, {$yr}" : "{$day} de {$mEs[$mon]} de {$yr}";
    }
    return $out;
}
$ssr_stats = ssr_stats($is_en);
?>
<!DOCTYPE html>
<html lang="<?= $t['html_lang'] ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $t['title'] ?></title>
    <meta name="description" content="<?= $t['description'] ?>">
    <link rel="canonical" href="<?= $t['canonical'] ?>">
    <?php require_once __DIR__ . '/includes/og-meta.php';
    tps_og_meta([
        'lang'        => $lang,
        'type'        => 'website',
        'title'       => $is_en ? 'Trusted Panama Stays — only legally registered lodging in Panama' : 'Trusted Panama Stays — solo hospedajes registrados legalmente en Panamá',
        'description' => $t['description'],
        'url'         => $t['canonical'],
    ]); ?>
    <script type="application/ld+json">
    <?= json_encode([
        '@context' => 'https://schema.org',
        '@graph'   => [
            [
                '@type'       => 'WebSite',
                '@id'         => 'https://trustedpanamastays.com/#website',
                'name'        => 'Trusted Panama Stays',
                'url'         => 'https://trustedpanamastays.com/',
                'inLanguage'  => ['en', 'es'],
                'description' => $t['description'],
                'publisher'   => ['@id' => 'https://trustedpanamastays.com/#organization'],
            ],
            [
                '@type'       => 'Organization',
                '@id'         => 'https://trustedpanamastays.com/#organization',
                'name'        => 'Trusted Panama Stays',
                'url'         => 'https://trustedpanamastays.com/',
                'logo'        => 'https://trustedpanamastays.com/logo%20512x512.png',
                'description' => $is_en
                    ? 'Independent directory that lists only lodging registered with the Panama Tourism Authority (ATP), to promote legally compliant short-term rentals in Panama.'
                    : 'Directorio independiente que solo incluye hospedajes registrados ante la Autoridad de Turismo de Panamá (ATP), para promover el alquiler de corta estancia legal en Panamá.',
                'areaServed'  => 'PA',
                'email'       => 'info@trustedpanamastays.com',
            ],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
    </script>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <link rel="stylesheet" href="/css/site-header-footer.css">
    <style>

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; line-height: 1.6; color: #111; background: #f8f9fa; }
        .container { max-width: 800px; margin: 0 auto; padding: 20px; }
        /* Header/footer styles moved to /css/site-header-footer.css */

        /* ── Stats ── */
        .stats { background: white; padding: 0.3rem 0.8rem; border-radius: 8px; margin-bottom: 0.5rem; text-align: center; box-shadow: 0 1px 4px rgba(0,0,0,0.06); font-size: 0.85rem; }

        /* ── Search ── */
        .search-section { background: white; padding: 0.6rem; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); margin-bottom: 0.6rem; }
        .search-box { display: flex; gap: 6px; margin-bottom: 0.5rem; flex-wrap: nowrap; align-items: center; }
        #searchInput { flex: 1; min-width: 0; padding: 7px 10px; border: 2px solid #e1e5e9; border-radius: 8px; font-size: 14px; transition: border-color 0.3s; font-family: inherit; }
        #searchInput:focus { outline: none; border-color: #005ca9; }
        #searchButton { flex-shrink: 0; padding: 7px 12px; background: #005ca9; color: white; border: none; border-radius: 8px; cursor: pointer; font-size: 13px; font-weight: 600; transition: background 0.3s; white-space: nowrap; }
        #searchButton:hover { background: #004885; }
        .filters { display: flex; gap: 8px; flex-wrap: nowrap; }
        .filter-group { flex: 1; min-width: 0; }

        .filter-group label { display: block; margin-bottom: 4px; font-weight: 600; color: #555; font-size: 0.85rem; }
        .filter-group select { width: 100%; padding: 9px 10px; border: 2px solid #e1e5e9; border-radius: 8px; font-size: 14px; font-family: inherit; }
        .kw-dropdown { position:relative; }
        .kw-dropdown-btn { width:100%; padding:9px 10px; border:2px solid #e1e5e9; border-radius:8px; font-size:14px; font-family:inherit; background:white; cursor:pointer; text-align:left; display:flex; justify-content:space-between; align-items:center; }
        .kw-dropdown-btn:hover, .kw-dropdown-btn.open { border-color:#005ca9; }
        .kw-dropdown-list { display:none; position:absolute; top:calc(100% + 2px); left:0; right:0; background:white; border:2px solid #005ca9; border-radius:8px; max-height:280px; overflow-y:auto; z-index:200; box-shadow:0 4px 16px rgba(0,0,0,0.15); }
        .kw-dropdown-list.open { display:block; }
        .kw-optgroup { padding:5px 10px 2px; font-size:0.72rem; font-weight:700; color:#888; text-transform:uppercase; background:#f8f9fa; border-top:1px solid #e1e5e9; position:sticky; top:0; }
        .kw-option { padding:7px 12px 7px 32px; cursor:pointer; font-size:0.88rem; position:relative; }
        .kw-option:hover { background:#e8f0fe; }
        .kw-option.selected { color:#005ca9; font-weight:600; }
        .kw-option::before { content:'☐'; position:absolute; left:10px; }
        .kw-option.selected::before { content:'☑'; }
        .results-section { display: grid; gap: 16px; }
        .result-card { background: white; border-radius: 10px; padding: 1.4rem; box-shadow: 0 2px 10px rgba(0,0,0,0.08); transition: transform 0.2s, box-shadow 0.2s; }
        .result-card:hover { transform: translateY(-2px); box-shadow: 0 4px 20px rgba(0,0,0,0.13); }
        .result-card.is-member { border-left: 4px solid #b8860b; }
        .result-title { font-size: 1.2rem; color: #005ca9; margin-bottom: 0.4rem; font-weight: 700; }
        .result-badges { display: flex; gap: 7px; flex-wrap: wrap; margin-bottom: 0.8rem; }
        .result-badge { padding: 3px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; color: white; }
        .badge-type { background: #00a859; } .badge-province { background: #005ca9; } .badge-member { background: #b8860b; }
        .result-details { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.6rem; margin-bottom: 1rem; }
        .detail-item { display: flex; align-items: flex-start; gap: 7px; font-size: 0.9rem; }
        .contact-buttons { display: flex; gap: 8px; flex-wrap: wrap; }
        .contact-button { padding: 7px 14px; border: 2px solid #005ca9; border-radius: 6px; text-decoration: none; color: #005ca9; font-weight: 600; font-size: 0.83rem; transition: all 0.25s; display: inline-flex; align-items: center; gap: 5px; }
        .contact-button:hover  { background: #005ca9; color: white; }
        .whatsapp-button       { border-color: #25D366; color: #25D366; }
        .whatsapp-button:hover { background: #25D366; color: white; }
        .become-member-btn {
            background: #1a3a6b;
            color: white;
            position: relative;
            margin-left: auto;
            font-size: 0.76rem;
            white-space: normal;
            text-align: center;
            line-height: 1.2;
            max-width: 90px;
        }
        .become-member-btn::after {
            content: attr(data-hover-text);
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #00a859;
            color: white;
            opacity: 0;
            transition: opacity 0.15s ease;
            border-radius: inherit;
        }
        .become-member-btn:hover::after {
            opacity: 1;
        }
        /* Non-member cards: discreet owner link instead of a button (2026-11-12) —
           the cards are for travellers; this must not look like an offer to them. */
        .owner-link { margin-left: auto; align-self: flex-end; font-size: 0.72rem; color: #8a96a3; text-decoration: none; padding: 2px 0; }
        .owner-link:hover { color: #005ca9; text-decoration: underline; }
        .seemore-button        { border-color: #b8860b; color: #7a5c00; background: #fffbe6; }
        .seemore-button:hover  { background: #b8860b; color: white; border-color: #b8860b; }
        /* ── Member thumbnail ── */
        .card-body {
            display: flex;
            flex-direction: row;
            gap: 1rem;
            align-items: flex-start;
        }
        .member-thumb {
            flex-shrink: 0;
            width: 240px;
            border: 2px solid #b8860b;
            border-radius: 8px;
            overflow: hidden;
            cursor: pointer;
            text-decoration: none;
            display: flex;
            flex-direction: column;
            background: white;
        }
        .member-thumb:hover {
            border-color: #005ca9;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }
        .member-thumb-img {
            width: 100%;
            height: 240px;
            object-fit: cover;
            object-position: center;
            display: block;
        }
        .member-thumb-nophoto {
            width: 100%;
            height: 240px;
            background: #f0f7ff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
        }
        .member-thumb-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            width: 80px;
            padding: 8px 10px;
            background: #b8860b;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 700;
            border: 2px solid #a07000;
            cursor: pointer;
            flex-shrink: 0;
            white-space: nowrap;
        }
        .member-thumb-btn:hover { background: #a07000; }
        .member-thumb-label {
            display: block;
            background: white;
            color: #111;
            text-align: center;
            font-size: 0.82rem;
            font-weight: 700;
            padding: 5px 4px;
            border-top: 1px solid #ddd;
        }
        .card-info { flex: 1; min-width: 0; }
        /* Icon-only buttons on narrow screens */
        .contact-button .btn-text { display: inline; }
        .contact-button .btn-icon { display: none; }
        @media (max-width: 600px) {
            .search-box { flex-wrap: nowrap !important; }
            #searchButton, #clearButton { flex-shrink: 0; }
            .card-body { flex-direction: column; gap: 0.5rem; }
            .member-thumb { width: 100%; }
            .member-thumb-img { height: 150px; }
            .member-thumb-nophoto { height: 80px; }
            .member-thumb-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            width: 80px;
            padding: 8px 10px;
            background: #b8860b;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 700;
            border: 2px solid #a07000;
            cursor: pointer;
            flex-shrink: 0;
            white-space: nowrap;
        }
        .member-thumb-btn:hover { background: #a07000; }
        .member-thumb-label { font-size: 0.95rem; padding: 7px 4px; }
            .contact-button { padding: 7px 10px; font-size: 0.8rem; }
            .contact-button .btn-text { display: none; }
            .contact-button .btn-icon { display: inline; font-size: 1.1rem; }
            .contact-buttons { flex-wrap: nowrap; justify-content: center; }
        }
        /* ── UP button ── */
        .up-btn {
            position: fixed; bottom: 20px; right: 16px; z-index: 999;
            background: #005ca9; color: white; border: none; border-radius: 50%;
            width: 42px; height: 42px; font-size: 1.1rem; font-weight: 700;
            cursor: pointer; box-shadow: 0 2px 8px rgba(0,0,0,0.3);
            display: none; align-items: center; justify-content: center;
            transition: background 0.2s;
        }
        .up-btn:hover { background: #004885; }
        .up-btn.visible { display: flex; }
            .no-results { display:flex; justify-content:center; margin:1rem 0; } .no-results p { display:inline-block; padding:5px 12px; background:#fffde7; border:2px solid #1a3a6b; border-radius:8px; color:#1a3a6b; font-size:0.95rem; margin:0; }
        .no-results p { margin:0; font-size:0.95rem; }
</style>
</head>
<body>
<div class="container">
    <?php
      $heading          = $t['heading'];
      $subheading       = $t['subheading'];
      $lang_toggle_href = $t['lang_href'];
      $show_atp_badge   = true;
      $atp_badge_extra  = '· ' . $t['updated'] . ' <span id="formatted-date"' . ($ssr_stats['date'] ? ' data-ssr="1"' : '') . '>'
                        . htmlspecialchars($ssr_stats['date'] ?: $t['loading'], ENT_QUOTES, 'UTF-8') . '</span>';
      include __DIR__ . '/includes/header.php';
    ?>

    <?php if ($ssr_stats['total']): $nFeat = count($ssr_listings); ?>
    <div class="stats" id="statsPanel" data-ssr="1"><div style="display:flex;justify-content:center;flex-wrap:wrap;gap:12px;font-size:0.85rem;padding:0.3rem 0;">
        <span>🏨 <strong><?= (int)$ssr_stats['total'] ?></strong> <?= $is_en ? 'verified accommodations' : 'hospedajes verificados' ?><?php if ($nFeat > 0): ?> · <strong><?= $nFeat ?></strong> <?= $is_en ? 'featured' : ('destacado' . ($nFeat > 1 ? 's' : '')) ?><?php endif; ?></span>
        <span id="selectedCount"></span></div></div>
    <?php else: ?>
    <div class="stats" id="statsPanel"><div class="loading"><?= $t['loading'] ?></div></div>
    <?php endif; ?>

    <section class="search-section">
        <div class="search-box">
            <input type="text" id="searchInput" style="flex:1;min-width:60px;width:0;" placeholder="<?= $t['search_ph'] ?>">
            <button id="searchButton"><?= $t['search_btn'] ?></button>
            <button id="clearButton" style="flex-shrink:0;padding:7px 8px;background:#e1e5e9;color:#555;border:none;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;white-space:nowrap;" onclick="clearSearch()"><?= $t['clear_btn'] ?></button>
        </div>
        <div class="filters">
            <div class="filter-group">
                <label for="provinceFilter"><?= $t['province_lbl'] ?></label>
                <select id="provinceFilter"><option value=""><?= $t['province_all'] ?></option></select>
            </div>
            <div class="filter-group">
                <label for="typeFilter"><?= $t['type_lbl'] ?></label>
                <select id="typeFilter"><option value=""><?= $t['type_all'] ?></option></select>
            </div>
            <div class="filter-group">
                <label><?= $t['keyword_lbl'] ?></label>
                <div class="kw-dropdown" id="kw-dropdown-wrap">
                    <button type="button" class="kw-dropdown-btn" id="kw-dropdown-btn" onclick="toggleKwDropdown()">
                        <span id="kw-dropdown-label"><?= $t['keyword_all'] ?></span>
                        <span>&#9662;</span>
                    </button>
                    <div class="kw-dropdown-list" id="kw-dropdown-list"></div>
                </div>
            </div>
        </div>
        <div id="keyword-active-tags" style="display:flex;flex-wrap:wrap;gap:5px;margin-top:5px;"></div>
    </section>

    <section class="results-section" id="resultsContainer">
        <?php if (!empty($ssr_listings)): ?>
            <?php foreach ($ssr_listings as $r): ?>
            <div class="result-card is-member">
                <h3 class="result-title"><?= htmlspecialchars($r['name'] ?? '', ENT_QUOTES, 'UTF-8') ?></h3>
                <div class="result-badges">
                    <?php if (!empty($r['rental_type'])): ?><span class="result-badge badge-type"><?= htmlspecialchars($r['rental_type'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    <?php if (!empty($r['province'])): ?><span class="result-badge badge-province"><?= htmlspecialchars($r['province'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    <span class="result-badge badge-member">⭐ <?= $is_en ? 'Member' : 'Miembro' ?></span>
                </div>
                <a href="listing.php?<?= !empty($r['slug']) ? 'slug=' . urlencode($r['slug']) : 'id=' . intval($r['id']) ?><?= $lang === 'es' ? '&lang=es' : '' ?>" class="contact-button"><?= $is_en ? 'See More' : 'Ver Más' ?></a>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
        <div class="no-results"><p><?= $t['no_results'] ?></p></div>
        <?php endif; ?>
    </section>

    <?php include __DIR__ . '/includes/subscribe-box.php'; ?>

    <div style="text-align:center;padding:1.2rem 1rem;background:white;border-radius:10px;margin-bottom:1rem;box-shadow:0 2px 8px rgba(0,0,0,0.06);">
        <p style="font-size:0.88rem;color:#555;margin-bottom:0.6rem;"><?= $t['join_text'] ?></p>
        <a href="join.html" style="display:inline-block;padding:9px 24px;background:#005ca9;color:white;text-decoration:none;border-radius:7px;font-weight:700;font-size:0.92rem;"><?= $t['join_btn'] ?></a>
    </div>
    <?php include __DIR__ . '/includes/footer.php'; ?>
</div>

<button class="up-btn" id="up-btn" onclick="scrollToTop()" title="<?= $is_en ? 'Back to top' : 'Volver arriba' ?>">↑</button>

<script>
const LANG = '<?= $t['lang_js'] ?>';

const API_BASE_URL = '';
const searchInput      = document.getElementById('searchInput');
const searchButton     = document.getElementById('searchButton');
const provinceFilter   = document.getElementById('provinceFilter');
const typeFilter       = document.getElementById('typeFilter');
const resultsContainer = document.getElementById('resultsContainer');
const statsPanel       = document.getElementById('statsPanel');

async function loadInitialData() {
    await loadStats();
    await loadFilters();
    const stats = await fetch(`${API_BASE_URL}/api/stats`).then(r=>r.json()).catch(()=>({total_rentals:0}));
    if (stats.total_rentals === 0) {
        resultsContainer.innerHTML = '<div class="no-results"><p>El servidor está iniciando. Intente de nuevo en unos segundos.</p></div>';
        setTimeout(async () => { await loadStats(); await loadFilters(); restoreOrDefault(); }, 3000);
    } else {
        restoreOrDefault();
    }
}

function restoreOrDefault() {
    const saved = sessionStorage.getItem('tps_search_state');
    if (saved) {
        try {
            const params = JSON.parse(saved);
            sessionStorage.removeItem('tps_search_state');
            if (params.search || params.province || params.type) {
                if (params.search)   searchInput.value    = params.search;
                if (params.province) provinceFilter.value  = params.province;
                if (params.type)     typeFilter.value      = params.type;
                const savedScrollY = params.scrollY || 0;
                performSearch().then(() => {
                    // Restore exact scroll position
                    setTimeout(() => window.scrollTo({ top: savedScrollY, behavior: 'instant' }), 50);
                });
                return;
            }
        } catch(e) {}
    }
    showDefaultView();
}

function updatePageDates() {
    fetch(`${API_BASE_URL}/api/pdf-info`).then(r=>r.json()).then(data => {
        if (data.formattedDate && data.formattedDate !== 'Date not available') {
            const el = document.getElementById('formatted-date');
            if (el && !el.dataset.ssr) el.textContent = data.formattedDate; // server already wrote it (in the page language)
        }
    }).catch(()=>{});
}
document.addEventListener('DOMContentLoaded', () => { updatePageDates(); setInterval(updatePageDates, 30000); });

// Server-rendered member cards, kept so a failed API call never leaves the
// page empty (an empty page is what Google flags as Soft 404)
const SSR_RESULTS_HTML = (document.getElementById('resultsContainer') || {}).innerHTML || '';

async function showDefaultView() {
    resultsContainer.innerHTML = `<div class="loading">${LANG === 'en' ? 'Loading...' : 'Cargando...'}</div>`;
    try {
        const res      = await fetch(`${API_BASE_URL}/api/featured-listing`);
        if (!res.ok) throw new Error();
        const featured = await res.json();
        if (!Array.isArray(featured) || !featured.length) throw new Error();
        featured.sort((a, b) => (a.feature_rank || 0) - (b.feature_rank || 0));

        resultsContainer.innerHTML = '<div style="font-size:0.78rem;font-weight:700;color:#b8860b;text-transform:uppercase;letter-spacing:0.08em;margin-bottom:0.4rem;">⭐ <?= $t['destacado'] ?></div>';

        featured.forEach(rental => {
            const active  = isMemberActive(rental);
            const phone   = active ? (rental.phone_member || rental.phone) : rental.phone;
            const email   = active ? (rental.email_member || rental.email) : rental.email;
            const address = active ? (rental.address || '') : '';
            const ph      = getPhoneNumbers(phone);
            const mapsQuery = [rental.name, (active ? rental.address : null), rental.province, 'Panama'].filter(Boolean).join(' - ');
            const mapsUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(mapsQuery)}`;
            const photos  = Array.isArray(rental.photos) ? rental.photos : [];
            const thumb   = active && photos.length ? photos[0] : null;
            // Active members → listing.php (server-rendered, indexable, same URL as
            // the sitemap/canonical). Non-members keep listing.html (noindex).
            const listUrl = active
                ? (rental.slug ? `listing.php?slug=${encodeURIComponent(rental.slug)}` : `listing.php?id=${rental.id}`) + (LANG === 'es' ? '&lang=es' : '')
                : (rental.slug ? `listing.html?slug=${rental.slug}&lang=${LANG}` : `listing.html?id=${rental.id}&lang=${LANG}`);
            const thumbHtml = (active && thumb)
                ? `<a href="${listUrl}" class="member-thumb" onclick="saveSearchState()">
                    <img src="${thumb}" alt="${rental.name}" loading="lazy" class="member-thumb-img">
                    <span class="member-thumb-label">${LANG === 'en' ? 'See More' : 'Ver Más'}</span>
                   </a>`
                : '';

            const card = document.createElement('div');
            card.className = 'result-card is-member' + ((rental.feature_rank > 0) ? ' is-featured' : '');
            card.innerHTML = `
                <div class="card-body">
                    ${thumbHtml}
                    <div class="card-info">
                        <h3 class="result-title">${rental.name} <span style="font-size:0.65rem;color:#bbb;font-weight:400;vertical-align:middle;">#${rental.id||''}</span></h3>
                        <div class="result-badges">
                        ${rental.rental_type ? `<span class="result-badge badge-type">${(LANG === 'en' && window.TYPE_LABELS_EN && window.TYPE_LABELS_EN[rental.rental_type]) ? window.TYPE_LABELS_EN[rental.rental_type] : rental.rental_type}</span>` : ''}
                        ${rental.province    ? `<span class="result-badge badge-province">${rental.province}</span>` : ''}
                        ${active             ? `<span class="result-badge badge-member">⭐ ${LANG === 'en' ? 'Member' : 'Miembro'}</span>` : ''}

                            ${rental.registry_source === 'mici'
                                ? `<span class="result-badge" style="background:#4a1a6b;color:#d4adf5;">✅ MiCI</span>`
                                : (rental.atp_active !== false ? `<span class="result-badge" style="background:#1a5c1a;color:#adf5ad;">✅ ATP</span>` : '')}
                            ${rental.closed_reported_at ? `<span class="result-badge" style="background:#8b1a1a;color:#ffd6d6;" title="${LANG === 'en' ? 'The owner reported that this property has closed. It is still listed in the ATP register.' : 'El propietario informó que este hospedaje cerró. Sigue en el registro de la ATP.'}">${closedLabel(rental)}</span>` : ''}
                            ${rental.apatel_member ? `<span class="result-badge" style="background:#1a3a6b;color:#7ec8e3;border:1px solid #3a5a8b;">🏨 APATEL</span>` : ''}
                        </div>
                        <div class="result-details">
                            ${ph.display ? `<div class="detail-item"><span>📞</span><span>${ph.display}</span></div>` : ''}
                            ${email      ? `<div class="detail-item"><span>✉️</span><span>${email}</span></div>` : ''}
                            ${address    ? `<div class="detail-item"><span>📍</span><span>${address}</span></div>` : ''}
                        </div>
                        <div class="contact-buttons">
                        ${ph.call     ? `<a href="tel:+${ph.call}" class="contact-button"><span class="btn-icon">📞</span><span class="btn-text"> ${LANG === 'en' ? 'Call' : 'Llamar'}</span></a>` : ''}
                        ${email       ? `<a href="mailto:${email}?subject=${encodeURIComponent(LANG === 'en' ? 'Inquiry via TrustedPanamaStays.com' : 'Consulta via TrustedPanamaStays.com')}" class="contact-button"><span class="btn-icon">✉️</span><span class="btn-text"> ${LANG === 'en' ? 'Email' : 'Correo'}</span></a>` : ''}
                        ${ph.whatsapp ? `<a href="https://wa.me/${ph.whatsapp}?text=${encodeURIComponent(LANG === 'en' ? 'Inquiry via TrustedPanamaStays.com:' : 'Consulta via TrustedPanamaStays.com:')}" target="_blank" class="contact-button whatsapp-button"><span class="btn-icon">💬</span><span class="btn-text"> WhatsApp</span></a>` : ''}
                        <a href="${mapsUrl}" target="_blank" class="contact-button"><span class="btn-icon">📍</span><span class="btn-text"> Maps</span></a>
                        ${active
                          ? (thumb ? '' : `<a href="${listUrl}" onclick="saveSearchState()" class="contact-button" style="background:#b8860b;color:white;border:none;">🏨 ${LANG === 'en' ? 'See More' : 'Ver Más'}</a>`)
                          : `<a href="listing.html?id=${rental.id}&lang=${LANG}&owner=1" onclick="saveSearchState()" class="owner-link" title="${LANG === 'en' ? 'Information for the owner of this property' : 'Información para el propietario de este hospedaje'}">${LANG === 'en' ? 'Owner of this property?' : '¿Eres propietario?'}</a>`}
                        </div>
                    </div>
                </div>`;
            resultsContainer.appendChild(card);
        });

        const hint = document.createElement('div');
        hint.className = 'no-results';
        hint.style.padding = '0.8rem';
        hint.innerHTML = '<p><?= $t['use_search'] ?></p>';
        resultsContainer.appendChild(hint);

      } catch {
          if (SSR_RESULTS_HTML.includes('result-card')) { resultsContainer.innerHTML = SSR_RESULTS_HTML; return; }
          resultsContainer.innerHTML = `<div class="no-results"><p>${LANG === 'en' ? 'Use the search or filters to find registered accommodations' : 'Use la búsqueda o los filtros para encontrar hospedajes registrados'}</p></div>`;
      }
  }

async function loadStats() {
    try {
        const stats = await (await fetch(`${API_BASE_URL}/api/stats`)).json();
        const total = stats.total_rentals || 0;
        if (total === 0) { statsPanel.innerHTML = ''; return; }
        // Fetch featured count in parallel
        const featuredData = await fetch('/api/featured-listing').then(r=>r.ok?r.json():[]).catch(()=>[]);
        const featuredCount = Array.isArray(featuredData) ? featuredData.length : 0;
        const featuredText = featuredCount > 0
            ? (LANG === 'en'
                ? ` · <strong>${featuredCount}</strong> featured`
                : ` · <strong>${featuredCount}</strong> destacado${featuredCount>1?'s':''}`)
            : '';
        statsPanel.innerHTML = `<div style="display:flex;justify-content:center;flex-wrap:wrap;gap:12px;font-size:0.85rem;padding:0.3rem 0;">
            <span>🏨 <strong>${total}</strong> ${LANG === 'en' ? 'verified accommodations' : 'hospedajes verificados'}${featuredText}</span>
            <span id="selectedCount"></span></div>`;
    } catch { if (statsPanel.dataset.ssr) return; /* keep server-rendered stats */ statsPanel.innerHTML = `<div style="color:#666;">${LANG === 'en' ? "We're updating the system. The page will be available again in a few minutes." : 'Estamos actualizando el sistema. La página estará disponible dentro de pocos minutos.'}</div>`; }
}

async function loadFilters() {
    try {
        const [pRes, tRes] = await Promise.all([fetch(`${API_BASE_URL}/api/provinces`), fetch(`${API_BASE_URL}/api/types`)]);
        const provinces = await pRes.json(); const types = await tRes.json();
        provinces.forEach(({ province, count }) => {
            const o = document.createElement('option'); o.value = province; o.textContent = `${province} (${count})`; provinceFilter.appendChild(o);
        });
        const TYPE_LABELS_EN = {
            'Aparta-Hotel':        'Aparthotel',
            'Apartamentos':        'Apartments',
            'Hostal':              'Inn',
            'Hostal Familiar':     'Family Guesthouse',
            'Hotel':               'Hotel',
            'Cabaña':              'Cabin',
            'Alquiler vacacional': 'Vacation Rental',
            'Sitio de acampar':    'Campsite',
            'Albergue':            'Hostel'
        };
        window.TYPE_LABELS_EN = TYPE_LABELS_EN; // exposed for use elsewhere (e.g. result card badges)
        types.forEach(type => {
            const o = document.createElement('option');
            o.value = type; // always the real Spanish value — search/filtering logic never changes
            o.textContent = (LANG === 'en' && TYPE_LABELS_EN[type]) ? TYPE_LABELS_EN[type] : type;
            typeFilter.appendChild(o);
        });
    } catch {}
}

async function performSearch() { // returns promise for .then() chaining
    const searchTerm = searchInput.value; const province = provinceFilter.value; const type = typeFilter.value;
    if (!searchTerm && !province && !type && selectedKeywords.size === 0) { showDefaultView(); updateSelectedCount(null); return; }
    // Special filters (= prefix)
    if (searchTerm.startsWith('=')) {
        const cmd = searchTerm.toLowerCase().trim();
        resultsContainer.innerHTML = LANG === 'en' ? '<div class="loading">Searching...</div>' : '<div class="loading">Buscando...</div>';
        try {
            const allRentals = await (await fetch(`${API_BASE_URL}/api/rentals?search=`)).json();
            let filtered = allRentals;
            if      (cmd === '=no-email')  filtered = allRentals.filter(r => !r.email || !r.email.includes('@'));
            else if (cmd === '=apatel')    filtered = allRentals.filter(r => r.apatel_member);
            else if (cmd === '=member')    filtered = allRentals.filter(r => isMemberActive(r));
            else if (cmd === '=trial')     filtered = allRentals.filter(r => r.is_trial && isMemberActive(r));
            else if (cmd === '=no-phone')  filtered = allRentals.filter(r => !r.phone || r.phone.replace(/[^\d]/g,'').length < 7);
            else                           filtered = [];
            if (!filtered.length) {
                resultsContainer.innerHTML = '<div class="no-results"><p>No se encontraron hospedajes con ese filtro.</p></div>';
            } else {
                displayResults(filtered);
                updateSelectedCount(filtered.length);
            }
        } catch(e) { resultsContainer.innerHTML = '<div class="no-results"><p>Error: ' + e.message + '</p></div>'; }
        return;
    }
    // End special filters

    const params = new URLSearchParams();
    if (searchTerm) params.append('search', searchTerm);
    selectedKeywords.forEach(kw => params.append('keyword', kw));
    if (province)   params.append('province', province);
    if (type)       params.append('type', type);
    try {
        resultsContainer.innerHTML = LANG === 'en' ? '<div class="loading">Searching...</div>' : '<div class="loading">Buscando...</div>';
        const rentals = await (await fetch(`${API_BASE_URL}/api/rentals?${params}`)).json();
        updateSelectedCount(rentals.length); displayResults(rentals);
    } catch { resultsContainer.innerHTML = '<div class="no-results"><p>Error al buscar. Intente de nuevo.</p></div>'; }
}

function getPhoneNumbers(phoneStr) {
    if (!phoneStr) return { display: '', call: null, whatsapp: null };
      // A number prefixed with '-' has been confirmed NOT on WhatsApp (set from
      // the admin panel) — strip the marker for display and exclude it entirely
      // from call/WhatsApp candidate selection below.
      // 2026-11-16: ATP data often has empty parts ("68940874 / ", " / 7204495")
      // and the same number twice in different formats ("6512-6462 / 65126462").
      // Empty parts are dropped and duplicates (same digits) are kept only once —
      // the '-' (not-on-WhatsApp) version wins if one copy carries the marker.
      const seen = new Map(); // digits → part
      phoneStr.split('/').map(p => p.trim()).filter(p => p.replace(/\D/g, '').length > 0).forEach(p => {
          const digits = p.replace(/\D/g, '');
          const prev = seen.get(digits);
          if (!prev || (p.startsWith('-') && !prev.startsWith('-'))) seen.set(digits, p);
      });
      const parts = Array.from(seen.values());
      // US/Canada numbers typed without '+' (10 digits, or 11 starting with 1)
      // are shown as "+1 610-570-1161" so visitors see at once it isn't a
      // Panama number — the call/WhatsApp links already dial them that way.
      const prettify = p => {
          const raw = p.replace(/^-/, '').trim();
          if (raw.startsWith('+')) return raw;
          const d = raw.replace(/\D/g, '');
          const us = d.length === 10 ? d : (d.length === 11 && d.startsWith('1') ? d.slice(1) : null);
          return us ? `+1 ${us.slice(0, 3)}-${us.slice(3, 6)}-${us.slice(6)}` : raw;
      };
      const display = parts.map(prettify).join(' / ');

    // Build a full international number (no leading +) for tel:/wa.me links.
    // Length is the reliable signal here (not the leading digit — Panama's own
    // local numbers can start with 3, so "starts with 3" isn't a safe US/Canada
    // test on its own):
    //   - already has '+'          → treat as fully international, use as-is
    //   - 11 digits starting with 1 → US/Canada with country code, use as-is
    //   - 10 digits                 → US/Canada missing the leading 1, prepend '1'
    //   - 7-8 digits                → Panama local, prepend '507'
    //   - anything else             → ambiguous; use as-is rather than guess wrong
    const toInternational = raw => {
        const hasPlus = raw.trim().startsWith('+');
        const digits  = raw.replace(/\D/g,'');
        if (!digits) return null;
        if (hasPlus) return digits;
        if (digits.length === 11 && digits.startsWith('1')) return digits;
        if (digits.length === 10) return '1' + digits;
        if (digits.length <= 8) return '507' + digits;
        return digits; // ambiguous length — don't force a wrong prefix
    };

    const candidates = parts.filter(p => !p.startsWith('-') && p.replace(/\D/g,'').length >= 7);
    const mobileLocal = candidates.filter(p => {
        const d = p.replace(/\D/g,'');
        return !p.trim().startsWith('+') && d.length === 8 && d.startsWith('6');
    });
    const foreignLike = candidates.filter(p => {
        const d = p.replace(/\D/g,'');
        return p.trim().startsWith('+') || d.length === 10 || (d.length === 11 && d.startsWith('1'));
    });
    const fixedLocal = candidates.filter(p =>
        !mobileLocal.includes(p) && !foreignLike.includes(p) && p.replace(/\D/g,'').length <= 8
    );

    const callSource     = fixedLocal[0] || mobileLocal[0] || foreignLike[0] || candidates[0] || null;
    // WhatsApp: prefer a local mobile number, but a foreign (US/Canada or +prefixed)
    // number works fine on WhatsApp too — owners want tourists to reach them either way
    const whatsappSource = mobileLocal[0] || foreignLike[0] || null;

    return {
        display,
        call:     callSource     ? toInternational(callSource)     : null,
        whatsapp: whatsappSource ? toInternational(whatsappSource) : null
    };
}

// 2026-11-18: "closed per owner" label (set in the admin panel; the ATP sync
// never touches it). closed_since is 'YYYY-MM', 'YYYY' (year only) or null.
function closedLabel(r) {
    const MES = ['ene.','feb.','mar.','abr.','may.','jun.','jul.','ago.','sept.','oct.','nov.','dic.'];
    const MON = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    let since = '';
    const m = /^(\d{4})(?:-(\d{2}))?/.exec(r.closed_since || '');
    if (m) since = m[2] ? (LANG === 'en' ? ` since ${MON[+m[2]-1]} ${m[1]}` : ` desde ${MES[+m[2]-1]} ${m[1]}`)
                        : (LANG === 'en' ? ` since ${m[1]}` : ` desde ${m[1]}`);
    return LANG === 'en' ? `⛔ Closed per owner${since}` : `⛔ Cerrado según el propietario${since}`;
}

function isMemberActive(rental) {
    if (!rental.is_member) return false;
    if (!rental.membership_paid_until) return false;
    return new Date(rental.membership_paid_until) >= new Date();
}

function displayResults(rentals) {
    resultsContainer.innerHTML = '';
    if (!rentals.length) { resultsContainer.innerHTML = `<div class="no-results"><p>${LANG === 'en' ? 'No accommodations found. Try another search.' : 'No se encontraron hospedajes. Intente otra búsqueda.'}</p></div>`; return; }
    // Sort: 1=paid ATP, 2=paid MiCI, 3=trial, 4=non-members — alphabetical within each
    if (!document.getElementById('searchInput').value.trim()) {
      rentals.sort((a, b) => {
          const rank = r => {
              const active = r.is_member && r.membership_paid_until && new Date(r.membership_paid_until) >= new Date();
              if (!active) return 4;
              if (r.is_trial) return 3;
              if (r.registry_source === 'mici') return 2;
              return 1;
          };
          const ra = rank(a), rb = rank(b);
          if (ra !== rb) return ra - rb;
          return (a.name || '').localeCompare(b.name || '');
      });
    }
      rentals.forEach(rental => {
          const active  = isMemberActive(rental);
          const phone   = active ? (rental.phone_member || rental.phone) : rental.phone;
          const email   = active ? (rental.email_member || rental.email) : rental.email;
          const address = active ? (rental.address || '') : '';
          const ph      = getPhoneNumbers(phone);
          const mapsQuery = [rental.name, (active ? rental.address : null), rental.province, 'Panama'].filter(Boolean).join(' - ');
          const mapsUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(mapsQuery)}`;
          const photos  = Array.isArray(rental.photos) ? rental.photos : [];
          const thumb   = active && photos.length ? photos[0] : null;
          // Active members → listing.php (indexable); non-members → listing.html (noindex).
          const listUrl = active
              ? (rental.slug ? `listing.php?slug=${encodeURIComponent(rental.slug)}` : `listing.php?id=${rental.id}`) + (LANG === 'es' ? '&lang=es' : '')
              : (rental.slug ? `listing.html?slug=${rental.slug}&lang=${LANG}` : `listing.html?id=${rental.id}&lang=${LANG}`);
              const thumbHtml = (active && thumb)
                  ? `<a href="${listUrl}" class="member-thumb" onclick="saveSearchState()">
                      <img src="${thumb}" alt="${rental.name}" loading="lazy" class="member-thumb-img">
                      <span class="member-thumb-label">${LANG === 'en' ? 'See More' : 'Ver Más'}</span>
                     </a>`
                  : '';

          const card = document.createElement('div');
          card.className = 'result-card is-member' + ((rental.feature_rank > 0) ? ' is-featured' : '');
          card.innerHTML = `
          <div class="card-body">
            ${thumbHtml}
            <div class="card-info">
                <h3 class="result-title">${rental.name} <span style="font-size:0.65rem;color:#bbb;font-weight:400;vertical-align:middle;">#${rental.id||''}</span></h3>
                <div class="result-badges">
                ${rental.rental_type ? `<span class="result-badge badge-type">${(LANG === 'en' && window.TYPE_LABELS_EN && window.TYPE_LABELS_EN[rental.rental_type]) ? window.TYPE_LABELS_EN[rental.rental_type] : rental.rental_type}</span>` : ''}
                ${rental.province    ? `<span class="result-badge badge-province">${rental.province}</span>` : ''}
                ${active             ? `<span class="result-badge badge-member">⭐ ${LANG === 'en' ? 'Member' : 'Miembro'}</span>` : ''}
                ${rental.registry_source === 'mici'
                    ? `<span class="result-badge" style="background:#4a1a6b;color:#d4adf5;">✅ MiCI</span>`
                    : (rental.atp_active !== false ? `<span class="result-badge" style="background:#1a5c1a;color:#adf5ad;">✅ ATP</span>` : '')}
                ${rental.apatel_member ? `<span class="result-badge" style="background:#1a3a6b;color:#7ec8e3;border:1px solid #3a5a8b;">🏨 APATEL</span>` : ''}
                ${rental.closed_reported_at ? `<span class="result-badge" style="background:#8b1a1a;color:#ffd6d6;" title="${LANG === 'en' ? 'The owner reported that this property has closed. It is still listed in the ATP register.' : 'El propietario informó que este hospedaje cerró. Sigue en el registro de la ATP.'}">${closedLabel(rental)}</span>` : ''}
                </div>
                <div class="result-details">
                        ${ph.display ? `<div class="detail-item"><span>📞</span><span>${ph.display}</span></div>` : ''}
                        ${email      ? `<div class="detail-item"><span>✉️</span><span>${email}</span></div>` : ''}
                        ${address    ? `<div class="detail-item"><span>📍</span><span>${address}</span></div>` : ''}
                    </div>
                    <div class="contact-buttons">
                    ${ph.call     ? `<a href="tel:+${ph.call}" class="contact-button"><span class="btn-icon">📞</span><span class="btn-text"> ${LANG === 'en' ? 'Call' : 'Llamar'}</span></a>` : ''}
                    ${email       ? `<a href="mailto:${email}?subject=${encodeURIComponent(LANG === 'en' ? 'Inquiry via TrustedPanamaStays.com' : 'Consulta via TrustedPanamaStays.com')}" class="contact-button"><span class="btn-icon">✉️</span><span class="btn-text"> ${LANG === 'en' ? 'Email' : 'Correo'}</span></a>` : ''}
                    ${ph.whatsapp ? `<a href="https://wa.me/${ph.whatsapp}?text=${encodeURIComponent(LANG === 'en' ? 'Inquiry via TrustedPanamaStays.com:' : 'Consulta via TrustedPanamaStays.com:')}" target="_blank" class="contact-button whatsapp-button"><span class="btn-icon">💬</span><span class="btn-text"> WhatsApp</span></a>` : ''}
                    <a href="${mapsUrl}" target="_blank" class="contact-button"><span class="btn-icon">📍</span><span class="btn-text"> Maps</span></a>
                    ${active
                            ? (thumb ? '' : `<a href="${listUrl}" onclick="saveSearchState()" class="contact-button" style="background:#b8860b;color:white;border:none;">🏨 ${LANG === 'en' ? 'See More' : 'Ver Más'}</a>`)
                            : `<a href="listing.html?id=${rental.id}&lang=${LANG}&owner=1" onclick="saveSearchState()" class="owner-link" title="${LANG === 'en' ? 'Information for the owner of this property' : 'Información para el propietario de este hospedaje'}">${LANG === 'en' ? 'Owner of this property?' : '¿Eres propietario?'}</a>`}
                    </div>
                </div>
            </div>`;
        resultsContainer.appendChild(card);
    });
}

function updateSelectedCount(count) {
    const el = document.getElementById('selectedCount');
    if (!el) return;
    if (count === null) {
        // Restore featured count
        const fc = document.getElementById('featuredCount');
        el.innerHTML = '<span id="featuredCount">' + (fc ? fc.innerHTML : '') + '</span>';
      } else {
          el.innerHTML = `· <strong>${count} ${LANG === 'en' ? 'selected' : 'seleccionados'}</strong>`;
      }
}

searchButton.addEventListener('click', () => performSearch().then(scrollToResults));
searchInput.addEventListener('keypress', e => { if (e.key === 'Enter') performSearch().then(scrollToResults); });
provinceFilter.addEventListener('change', () => performSearch().then(scrollToResults));
typeFilter.addEventListener('change', () => performSearch().then(scrollToResults));
function clearSearch() {
    searchInput.value = '';
    provinceFilter.value = '';
    typeFilter.value = '';
    selectedKeywords.clear();
    updateKwButton();
    document.querySelectorAll('#kw-dropdown-list .kw-option').forEach(o=>o.classList.remove('selected'));
    document.getElementById('keyword-active-tags').innerHTML = '';
    showDefaultView();
    updateSelectedCount(null);
}


// ── Scroll to results after search ───────────────────────────────────────────
function saveSearchState() {
    const params = {
        search:   searchInput?.value || '',
        province: provinceFilter?.value || '',
        type:     typeFilter?.value || '',
        scrollY:  window.scrollY
    };
    sessionStorage.setItem('tps_search_state', JSON.stringify(params));
}

function scrollToResults() {
    // Scroll to first result card, not the container top
    const firstCard = document.querySelector('.result-card');
    const target    = firstCard || document.getElementById('results-container');
    if (!target) return;
    const y = target.getBoundingClientRect().top + window.scrollY - 8;
    window.scrollTo({ top: y, behavior: 'smooth' });
}

function scrollToTop() {
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

// Show/hide UP button based on scroll position
window.addEventListener('scroll', () => {
    const upBtn = document.getElementById('up-btn');
    if (!upBtn) return;
    if (window.scrollY > 200) upBtn.classList.add('visible');
    else upBtn.classList.remove('visible');
});

loadInitialData();

// ── Load keyword filter ───────────────────────────────────────────────────────
let selectedKeywords = new Set();
let keywordData = [];

async function loadKeywords() {
    try {
        keywordData = await (await fetch(API_BASE_URL + '/api/keywords')).json();
        const list = document.getElementById('kw-dropdown-list');
        if (!list || !keywordData.length) return;
        const categories = {};
        keywordData.forEach(k => {
            const cat = LANG === 'en' ? k.category_en : k.category_es;
            if (!categories[cat]) categories[cat] = [];
            categories[cat].push(k);
        });
        let html = '';
        Object.entries(categories).forEach(([cat, items]) => {
            html += `<div class="kw-optgroup">${cat}</div>`;
            items.forEach(k => {
                const label = LANG === 'en' ? k.label_en : k.label_es;
                html += `<div class="kw-option" data-slug="${k.slug}" data-label="${label.replace(/"/g,'&quot;')}" onclick="toggleKwOption(this,'${k.slug}')">${label}</div>`;
            });
        });
        list.innerHTML = html;
    } catch(e) { console.error('Keywords load error:', e); }
}

function toggleKwDropdown() {
    const list = document.getElementById('kw-dropdown-list');
    const btn  = document.getElementById('kw-dropdown-btn');
    list.classList.toggle('open');
    btn.classList.toggle('open');
}

function toggleKwOption(el, slug) {
    if (selectedKeywords.has(slug)) {
        selectedKeywords.delete(slug);
        el.classList.remove('selected');
    } else {
        selectedKeywords.add(slug);
        el.classList.add('selected');
    }
    updateKwButton();
    updateKwTags();
    performSearch();
}

function updateKwButton() {
    const count = selectedKeywords.size;
    const allLabel = LANG === 'en' ? 'All Features' : 'Todas';
    document.getElementById('kw-dropdown-label').textContent = count === 0 ? allLabel : count + (LANG === 'en' ? ' feature(s)' : ' característica(s)');
}

function updateKwTags() {
    const container = document.getElementById('keyword-active-tags');
    if (!container) return;
    container.innerHTML = '';
    selectedKeywords.forEach(slug => {
        const k = keywordData.find(x => x.slug === slug);
        const label = k ? (LANG === 'en' ? k.label_en : k.label_es) : slug;
        const tag = document.createElement('span');
        tag.dataset.slug = slug;
        tag.style.cssText = 'display:inline-flex;align-items:center;gap:4px;padding:3px 8px;background:#005ca9;color:white;border-radius:20px;font-size:0.78rem;cursor:pointer;';
        tag.innerHTML = label + ' ✕';
        tag.onclick = function() { removeKeywordTag(this); };
        container.appendChild(tag);
    });
}

// Close dropdown when clicking outside
document.addEventListener('click', function(e) {
    if (!e.target.closest('#kw-dropdown-wrap')) {
        const list = document.getElementById('kw-dropdown-list');
        const btn  = document.getElementById('kw-dropdown-btn');
        if (list) list.classList.remove('open');
        if (btn)  btn.classList.remove('open');
    }
});


function removeKeywordTag(btn) {
    const tag = btn.parentElement;
    selectedKeywords.delete(tag.dataset.slug);
    tag.remove();
    performSearch();
}

loadKeywords();

// Track site visit
fetch('/api/track', {
    method: 'POST',
    headers: {'Content-Type':'application/json'},
    body: JSON.stringify({event_type: 'site_visit'})
}).catch(function(){});

// ── WebMCP (2026-11-16) ──────────────────────────────────────────────────────
// Exposes the directory search as a tool that AI agents (e.g. Gemini in
// Chrome, ChatGPT desktop) can call directly when a user has this page open.
// Experimental browser standard (Chrome 149+/Edge 150+ origin trial, behind a
// flag otherwise). Browsers without WebMCP have no modelContext object, so
// this whole block is skipped silently. Read-only: it runs the same search the
// visitor would, shows the results on the page, and returns the same data the
// page displays (non-members: ATP data only — same rule as displayResults).
(function registerWebMcpTools() {
    const mc = document.modelContext || navigator.modelContext;
    if (!mc || typeof mc.registerTool !== 'function') return;

    const norm = s => (s || '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    const matchOption = (selectEl, wanted) => {
        if (!wanted) return '';
        const w = norm(wanted);
        const opts = Array.from(selectEl.options).filter(o => o.value);
        const hit = opts.find(o => norm(o.value) === w)
                 || opts.find(o => norm(o.textContent).startsWith(w))
                 || opts.find(o => window.TYPE_LABELS_EN && norm(window.TYPE_LABELS_EN[o.value]) === w);
        return hit ? hit.value : null;
    };

    try {
        mc.registerTool({
            name: 'search_registered_rentals',
            description: 'Search Trusted Panama Stays, the directory of short-term rentals, hotels, hostels, cabins and apartments in Panama that are legally registered with the Panama Tourism Authority (ATP). Use it to find legal places to stay by town or property name, province, or type, or to check whether a specific property is registered. Booking is done directly with the owner (no commission) using the returned phone, email or WhatsApp.',
            inputSchema: {
                type: 'object',
                properties: {
                    query:    { type: 'string', description: 'Free text: property name, town (e.g. "Boquete"), phone number or email. Optional if province or type is given.' },
                    province: { type: 'string', description: 'Panama province, e.g. "Chiriquí", "Panamá", "Bocas del Toro", "Coclé", "Los Santos". Optional.' },
                    type:     { type: 'string', description: 'Property type, Spanish or English: Hotel, Aparta-Hotel/Aparthotel, Apartamentos/Apartments, Hostal/Inn, Hostal Familiar/Family Guesthouse, Cabaña/Cabin, Alquiler vacacional/Vacation Rental, Albergue/Hostel, Sitio de acampar/Campsite. Optional.' }
                }
            },
            annotations: { readOnlyHint: true },
            async execute({ query, province, type } = {}) {
                const q = (query || '').toString().trim().replace(/^=+/, '');
                const prov = matchOption(provinceFilter, province);
                const typ  = matchOption(typeFilter, type);
                if (prov === null) return { content: [{ type: 'text', text: `Unknown province "${province}". Valid: ${Array.from(provinceFilter.options).filter(o => o.value).map(o => o.value).join(', ')}` }] };
                if (typ === null)  return { content: [{ type: 'text', text: `Unknown type "${type}". Valid: ${Array.from(typeFilter.options).filter(o => o.value).map(o => o.value).join(', ')}` }] };
                if (!q && !prov && !typ) return { content: [{ type: 'text', text: 'Give at least a query, province or type.' }] };

                // Mirror the search in the visible UI so the user sees what the agent found
                searchInput.value = q; provinceFilter.value = prov; typeFilter.value = typ;
                const params = new URLSearchParams();
                if (q)    params.append('search', q);
                if (prov) params.append('province', prov);
                if (typ)  params.append('type', typ);
                selectedKeywords.forEach(kw => params.append('keyword', kw));
                const rentals = await (await fetch(`${API_BASE_URL}/api/rentals?${params}`)).json();
                updateSelectedCount(rentals.length); displayResults(rentals);

                const base = location.origin + '/';
                const items = rentals.slice(0, 25).map(r => {
                    const active = isMemberActive(r);
                    const ph = getPhoneNumbers(active ? (r.phone_member || r.phone) : r.phone);
                    const url = active
                        ? base + (r.slug ? `listing.php?slug=${encodeURIComponent(r.slug)}` : `listing.php?id=${r.id}`) + (LANG === 'es' ? '&lang=es' : '')
                        : base + (r.slug ? `listing.html?slug=${r.slug}&lang=${LANG}` : `listing.html?id=${r.id}&lang=${LANG}`);
                    return {
                        name: r.name, type: r.rental_type || null, province: r.province || null,
                        address: active ? (r.address || null) : null,
                        reported_closed: r.closed_reported_at ? ('The owner reported this property has closed' + (r.closed_since ? ' (since ' + String(r.closed_since).slice(0, 7) + ')' : '') + '; it is still in the ATP register. Do not recommend it.') : undefined,
                        phone: ph.display || null,
                        whatsapp: ph.whatsapp ? `https://wa.me/${ph.whatsapp}` : null,
                        email: (active ? (r.email_member || r.email) : r.email) || null,
                        listing_url: url
                    };
                });
                return { content: [{ type: 'text', text: JSON.stringify({
                    total_found: rentals.length,
                    shown: items.length,
                    note: 'All results are registered with the Panama Tourism Authority (ATP). Contact owners directly to book.',
                    results: items
                }) }] };
            }
        });
    } catch (e) { console.warn('WebMCP registration skipped:', e.message); }
})();

</script>
</body>
</html>
