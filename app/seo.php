<?php
declare(strict_types=1);

/**
 * SEO / 搜索引擎优化模块
 * 负责：页面 meta、Open Graph、Twitter Card、结构化数据、robots.txt、sitemap.xml、
 *       站长验证、统计代码、百度/IndexNow 主动推送、后台配置页。
 */

function seo_defaults(): array
{
    return [
        'enabled'           => '1',
        // 基础
        'home_title'        => '{site} - 高速稳定节点订阅',
        'home_desc'         => '{site}：高速稳定的节点订阅服务，多地区线路可选，支付后自动开通，支持 Windows、macOS、Android、iOS 全平台客户端，流量透明可查。',
        'home_keywords'     => '节点订阅,机场推荐,高速节点,VPN,科学上网,全球节点',
        'title_tpl'         => '{title} - {site}',
        'desc'              => '{site}：高速稳定的节点订阅服务，多地区线路可选，支付后自动开通。',
        'keywords'          => '节点订阅,VPN,全球节点,高速线路',
        'lang'              => 'zh-CN',
        'author'            => '',
        // 索引
        'canonical_on'      => '1',
        'sitemap_on'        => '1',
        'noindex_query'     => '1',
        'noindex_private'   => '1',
        'robots'            => '',
        'sitemap_extra'     => '',
        // 社交
        'og_on'             => '1',
        'og_type'           => 'website',
        'og_image'          => '',
        'twitter_on'        => '1',
        'twitter_card'      => 'summary_large_image',
        'twitter_site'      => '',
        // 结构化数据
        'jsonld_on'         => '1',
        'org_name'          => '',
        'org_logo'          => '',
        'org_phone'         => '',
        'org_email'         => '',
        'jsonld_extra'      => '',
        // 站长验证
        'verify_google'     => '',
        'verify_bing'       => '',
        'verify_baidu'      => '',
        'verify_yandex'     => '',
        'verify_360'        => '',
        'verify_sogou'      => '',
        // 统计与自定义代码
        'ga4'               => '',
        'baidu_hm'          => '',
        'cf_token'          => '',
        'head_code'         => '',
        'body_code'         => '',
        // 主动推送
        'baidu_push_token'  => '',
        'indexnow_key'      => '',
    ];
}

function seo_all(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $out = [];
    foreach (seo_defaults() as $k => $v) {
        $out[$k] = setting('seo_' . $k, $v);
    }
    $cache = $out;
    return $out;
}

function seo_get(string $k, string $d = ''): string
{
    $all = seo_all();
    return $all[$k] ?? $d;
}

function seo_base(): string
{
    $u = trim((string)cfg('site_url', ''));
    if ($u === '') {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $u = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    if (!preg_match('#^https?://#i', $u)) $u = 'https://' . $u;
    return rtrim($u, '/');
}

function seo_url(string $pathOrUrl): string
{
    if (preg_match('#^https?://#i', $pathOrUrl)) return $pathOrUrl;
    if ($pathOrUrl === '' || $pathOrUrl[0] !== '/') $pathOrUrl = '/' . $pathOrUrl;
    return seo_base() . $pathOrUrl;
}

/** 当前请求的规范路径 */
function seo_path(): string
{
    $p = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
    return $p === '' ? '/' : $p;
}

/** 该页面是否允许被收录 */
function seo_noindex(string $path): bool
{
    $s = seo_all();
    if (http_response_code() === 404) return true;
    if (str_starts_with($path, '/admin')) return true;
    if ($path === '/query' && $s['noindex_query'] === '1') return true;
    if ($s['noindex_private'] === '1'
        && preg_match('#^/(s|order|pay|notify|mock-pay)(/|$)#', $path)) return true;
    return false;
}

/** 取购买页对应的套餐（用于生成商品结构化数据） */
function seo_plan(): ?array
{
    $id = (int)($_GET['plan'] ?? 0);
    if ($id <= 0) return null;
    try {
        $st = db()->prepare("SELECT * FROM plans WHERE id=? AND enabled=1");
        $st->execute([$id]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function seo_meta(string $path, string $pageTitle): array
{
    $s    = seo_all();
    $site = (string)cfg('site_name', '云商城');
    $base = seo_base();
    $isHome = ($path === '/');

    $tpl = $isHome ? ($s['home_title'] !== '' ? $s['home_title'] : '{site}') : ($s['title_tpl'] !== '' ? $s['title_tpl'] : '{title} - {site}');
    $title = strtr($tpl, ['{site}' => $site, '{title}' => $pageTitle]);
    $title = trim(preg_replace('/\s+/u', ' ', $title) ?: $title);

    $desc = $isHome ? $s['home_desc'] : $s['desc'];
    $desc = strtr($desc, ['{site}' => $site, '{title}' => $pageTitle]);

    // 购买页：用套餐信息生成更有信息量的描述
    if (preg_match('#^/buy#', $path) && ($p = seo_plan())) {
        $days = (int)$p['days'] > 0 ? ((int)$p['days'] . ' 天') : '长期';
        $gb   = function_exists('gb_text') ? gb_text((float)$p['traffic_gb']) : ((float)$p['traffic_gb'] . ' GB');
        $auto = '购买' . $p['name'] . '：' . $days . '，' . $gb . '流量，￥' . number_format((float)$p['price'], 2, '.', '') . '。支付后自动开通，多地区节点可选，支持全平台客户端。';
        $desc = mb_strlen(trim((string)$p['descr'])) >= 40 ? (string)$p['descr'] : $auto;
    }
    $desc = trim(preg_replace('/\s+/u', ' ', (string)$desc) ?: (string)$desc);

    $noindex = seo_noindex($path);

    // canonical：保留 plan 参数，其余追踪参数丢弃
    $canonical = '';
    if ($s['canonical_on'] === '1' && !$noindex) {
        $q = '';
        if ($path === '/buy' && isset($_GET['plan'])) $q = '?plan=' . (int)$_GET['plan'];
        $canonical = $base . ($path === '/' ? '/' : $path) . $q;
    }

    $ogImage = trim($s['og_image']);
    if ($ogImage !== '') $ogImage = seo_url($ogImage);

    return [
        'title'     => $title,
        'desc'      => $desc,
        'keywords'  => $isHome ? $s['home_keywords'] : $s['keywords'],
        'lang'      => $s['lang'] !== '' ? $s['lang'] : 'zh-CN',
        'author'    => $s['author'],
        'canonical' => $canonical,
        'noindex'   => $noindex,
        'og_image'  => $ogImage,
        'site'      => $site,
        'base'      => $base,
        'path'      => $path,
        'plan'      => (preg_match('#^/buy#', $path) ? seo_plan() : null),
    ];
}

function seo_jsonld(array $m): string
{
    $s = seo_all();
    if ($s['jsonld_on'] !== '1') return '';
    $base = $m['base'];
    $site = $m['site'];
    $org  = $s['org_name'] !== '' ? $s['org_name'] : $site;
    $logo = $s['org_logo'] !== '' ? seo_url($s['org_logo']) : ($m['og_image'] !== '' ? $m['og_image'] : '');

    $orgNode = [
        '@type' => 'Organization',
        '@id'   => $base . '/#organization',
        'name'  => $org,
        'url'   => $base . '/',
    ];
    if ($logo !== '') $orgNode['logo'] = ['@type' => 'ImageObject', 'url' => $logo];
    if ($s['org_phone'] !== '') $orgNode['telephone'] = $s['org_phone'];
    if ($s['org_email'] !== '') $orgNode['email'] = $s['org_email'];

    $web = [
        '@type'      => 'WebSite',
        '@id'        => $base . '/#website',
        'url'        => $base . '/',
        'name'       => $site,
        'inLanguage' => $m['lang'],
        'publisher'  => ['@id' => $base . '/#organization'],
    ];

    $graph = [$orgNode, $web];

    if (!empty($m['plan'])) {
        $p = $m['plan'];
        $prod = [
            '@type'       => 'Product',
            'name'        => (string)$p['name'],
            'description' => (string)($p['descr'] !== '' ? $p['descr'] : $m['desc']),
            'url'         => $base . '/buy?plan=' . (int)$p['id'],
            'brand'       => ['@type' => 'Brand', 'name' => $site],
            'offers'      => [
                '@type'         => 'Offer',
                'price'         => number_format((float)$p['price'], 2, '.', ''),
                'priceCurrency' => 'CNY',
                'availability'  => 'https://schema.org/InStock',
                'url'           => $base . '/buy?plan=' . (int)$p['id'],
            ],
        ];
        if ($m['og_image'] !== '') $prod['image'] = $m['og_image'];
        $graph[] = $prod;
    }

    $out = ['@context' => 'https://schema.org', '@graph' => $graph];
    $json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $html = '<script type="application/ld+json">' . $json . '</script>';

    $extra = trim($s['jsonld_extra']);
    if ($extra !== '') {
        $decoded = json_decode($extra, true);
        if (is_array($decoded)) {
            $html .= '<script type="application/ld+json">' . json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
        }
    }
    return $html;
}

function seo_head_html(array $m): string
{
    $s  = seo_all();
    $h  = '';
    if ($s['enabled'] !== '1') {
        $h .= '<meta name="robots" content="noindex,nofollow">';
        return $h;
    }

    if ($m['desc'] !== '')    $h .= '<meta name="description" content="' . e($m['desc']) . '">' . "\n";
    if ($m['keywords'] !== '') $h .= '<meta name="keywords" content="' . e($m['keywords']) . '">' . "\n";
    if ($m['author'] !== '')   $h .= '<meta name="author" content="' . e($m['author']) . '">' . "\n";
    $h .= $m['noindex']
        ? '<meta name="robots" content="noindex,follow">' . "\n"
        : '<meta name="robots" content="index,follow,max-image-preview:large">' . "\n";
    if ($m['canonical'] !== '') $h .= '<link rel="canonical" href="' . e($m['canonical']) . '">' . "\n";

    // Open Graph
    if ($s['og_on'] === '1') {
        $ogType = in_array($s['og_type'], ['website', 'article', 'product'], true) ? $s['og_type'] : 'website';
        $h .= '<meta property="og:type" content="' . e($ogType) . '">' . "\n";
        $h .= '<meta property="og:site_name" content="' . e($m['site']) . '">' . "\n";
        $h .= '<meta property="og:title" content="' . e($m['title']) . '">' . "\n";
        $h .= '<meta property="og:description" content="' . e($m['desc']) . '">' . "\n";
        $h .= '<meta property="og:url" content="' . e($m['canonical'] !== '' ? $m['canonical'] : ($m['base'] . ($m['path'] === '/' ? '/' : $m['path']))) . '">' . "\n";
        $h .= '<meta property="og:locale" content="' . e(str_replace('-', '_', $m['lang'])) . '">' . "\n";
        if ($m['og_image'] !== '') {
            $h .= '<meta property="og:image" content="' . e($m['og_image']) . '">' . "\n";
            $h .= '<meta property="og:image:alt" content="' . e($m['title']) . '">' . "\n";
        }
    }
    // Twitter / X
    if ($s['twitter_on'] === '1') {
        $card = in_array($s['twitter_card'], ['summary', 'summary_large_image'], true) ? $s['twitter_card'] : 'summary_large_image';
        $h .= '<meta name="twitter:card" content="' . e($card) . '">' . "\n";
        $h .= '<meta name="twitter:title" content="' . e($m['title']) . '">' . "\n";
        $h .= '<meta name="twitter:description" content="' . e($m['desc']) . '">' . "\n";
        if ($s['twitter_site'] !== '') $h .= '<meta name="twitter:site" content="' . e($s['twitter_site']) . '">' . "\n";
        if ($m['og_image'] !== '')     $h .= '<meta name="twitter:image" content="' . e($m['og_image']) . '">' . "\n";
    }

    // 站长平台验证
    $verify = [
        'google-site-verification' => $s['verify_google'],
        'msvalidate.01'            => $s['verify_bing'],
        'baidu-site-verification'  => $s['verify_baidu'],
        'yandex-verification'      => $s['verify_yandex'],
        '360-site-verification'    => $s['verify_360'],
        'sogou_site_verification'  => $s['verify_sogou'],
    ];
    foreach ($verify as $name => $val) {
        if (trim($val) !== '') $h .= '<meta name="' . e($name) . '" content="' . e(trim($val)) . '">' . "\n";
    }

    $h .= seo_jsonld($m);
    $h .= seo_analytics();
    $hc = trim((string)$s['head_code']);
    if ($hc !== '' && $hc !== '0') $h .= "\n" . $hc . "\n";
    return $h;
}

function seo_analytics(): string
{
    $s = seo_all();
    $h = '';
    $ga = trim($s['ga4']);
    if ($ga !== '' && preg_match('/^(G|UA)-[A-Z0-9\-]+$/i', $ga)) {
        $h .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . e($ga) . '"></script>'
            . '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config","' . e($ga) . '");</script>';
    }
    $hm = trim($s['baidu_hm']);
    if ($hm !== '' && preg_match('/^[a-f0-9]{8,64}$/i', $hm)) {
        $h .= '<script>var _hmt=_hmt||[];(function(){var hm=document.createElement("script");hm.src="https://hm.baidu.com/hm.js?' . e($hm) . '";var s=document.getElementsByTagName("script")[0];s.parentNode.insertBefore(hm,s);})();</script>';
    }
    $cf = trim($s['cf_token']);
    if ($cf !== '' && preg_match('/^[a-zA-Z0-9]{10,64}$/', $cf)) {
        $h .= '<script defer src="https://static.cloudflareinsights.com/beacon.min.js" data-cf-beacon=\'{"token":"' . e($cf) . '"}\'></script>';
    }
    return $h;
}

function seo_body_html(): string
{
    $s = seo_all();
    $bc = trim((string)$s['body_code']);
    return ($bc !== '' && $bc !== '0') ? "\n" . $bc . "\n" : '';
}

/* ================= robots.txt / sitemap.xml ================= */

function seo_urls(): array
{
    $base = seo_base();
    $out  = [
        ['loc' => $base . '/', 'priority' => '1.0', 'changefreq' => 'daily'],
        ['loc' => $base . '/tutorial', 'priority' => '0.7', 'changefreq' => 'weekly'],
    ];
    try {
        foreach (db()->query("SELECT id,name FROM plans WHERE enabled=1 ORDER BY sort,id") as $p) {
            $out[] = [
                'loc'        => $base . '/buy?plan=' . (int)$p['id'],
                'priority'   => '0.8',
                'changefreq' => 'weekly',
            ];
        }
    } catch (Throwable $e) {}

    $extra = trim((string)seo_get('sitemap_extra'));
    if ($extra !== '') {
        foreach (preg_split('/\r\n|\r|\n/', $extra) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            $out[] = ['loc' => seo_url($line), 'priority' => '0.5', 'changefreq' => 'monthly'];
        }
    }
    // 去重
    $seen = [];
    $uniq = [];
    foreach ($out as $u) {
        if (isset($seen[$u['loc']])) continue;
        $seen[$u['loc']] = true;
        $uniq[] = $u;
    }
    return $uniq;
}

function seo_robots(): string
{
    $custom = trim((string)seo_get('robots'));
    $sitemapLine = 'Sitemap: ' . seo_base() . '/sitemap.xml';
    if ($custom !== '') {
        if (str_contains($custom, '{sitemap}')) {
            $custom = str_replace('{sitemap}', seo_base() . '/sitemap.xml', $custom);
        } elseif (seo_get('sitemap_on') === '1' && !preg_match('/^\s*Sitemap:/mi', $custom)) {
            $custom .= "\n" . $sitemapLine;
        }
        return rtrim($custom) . "\n";
    }
    $lines = [
        'User-agent: *',
        'Allow: /',
        'Disallow: /admin',
        'Disallow: /order/',
        'Disallow: /pay/',
        'Disallow: /s/',
        'Disallow: /notify/',
        'Disallow: /mock-pay',
        'Disallow: /install.php',
    ];
    if (seo_get('sitemap_on') === '1') $lines[] = '';
    if (seo_get('sitemap_on') === '1') $lines[] = $sitemapLine;
    return implode("\n", $lines) . "\n";
}

function seo_sitemap(): string
{
    $rows = [];
    $today = date('c');
    foreach (seo_urls() as $u) {
        $rows[] = '  <url><loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>'
            . '<lastmod>' . $today . '</lastmod>'
            . '<changefreq>' . $u['changefreq'] . '</changefreq>'
            . '<priority>' . $u['priority'] . '</priority></url>';
    }
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
        . implode("\n", $rows) . "\n</urlset>\n";
}

/* ================= 主动推送 ================= */

function seo_http(string $url, string $body, array $headers, int $timeout = 15): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        return ['code' => $code, 'body' => (string)$resp, 'err' => $err];
    }
    $ctx = stream_context_create(['http' => [
        'method'        => 'POST',
        'header'        => implode("\r\n", $headers),
        'content'       => $body,
        'timeout'       => $timeout,
        'ignore_errors' => true,
    ]]);
    $resp = @file_get_contents($url, false, $ctx);
    return ['code' => $resp === false ? 0 : 200, 'body' => (string)$resp, 'err' => $resp === false ? '请求失败' : ''];
}

/** 推送全部公开 URL 到百度 + IndexNow。返回可直接展示的结果数组 */
function seo_ping_all(): array
{
    $urls = array_column(seo_urls(), 'loc');
    $out  = ['time' => date('Y-m-d H:i:s'), 'total' => count($urls), 'items' => []];

    $token = trim((string)seo_get('baidu_push_token'));
    if ($token !== '') {
        $host = parse_url(seo_base(), PHP_URL_HOST) ?: '';
        $r = seo_http(
            'http://data.zz.baidu.com/urls?site=' . urlencode((string)$host) . '&token=' . urlencode($token),
            implode("\n", $urls),
            ['Content-Type: text/plain']
        );
        $out['items'][] = ['name' => '百度', 'code' => $r['code'], 'body' => mb_substr($r['body'], 0, 400), 'err' => $r['err']];
    } else {
        $out['items'][] = ['name' => '百度', 'code' => 0, 'body' => '未填写推送 token，已跳过', 'err' => ''];
    }

    $key = trim((string)seo_get('indexnow_key'));
    if ($key !== '') {
        $host = parse_url(seo_base(), PHP_URL_HOST) ?: '';
        $payload = json_encode([
            'host'        => $host,
            'key'         => $key,
            'keyLocation' => seo_base() . '/' . $key . '.txt',
            'urlList'     => $urls,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $r = seo_http('https://api.indexnow.org/indexnow', (string)$payload, ['Content-Type: application/json; charset=utf-8']);
        $out['items'][] = ['name' => 'IndexNow（Bing / Yandex / Seznam）', 'code' => $r['code'], 'body' => mb_substr($r['body'], 0, 400), 'err' => $r['err']];
    } else {
        $out['items'][] = ['name' => 'IndexNow', 'code' => 0, 'body' => '未配置 Key，已跳过', 'err' => ''];
    }

    set_setting('seo_last_ping', json_encode($out, JSON_UNESCAPED_UNICODE));
    slog('info', 'seo ping: ' . json_encode(array_map(fn($i) => $i['name'] . ':' . $i['code'], $out['items']), JSON_UNESCAPED_UNICODE));
    return $out;
}

/* ================= 后台配置页 ================= */

function seo_f(string $key, string $label, string $hint = '', string $ph = '', int $rows = 0): void
{
    $v = seo_get($key);
    echo '<label class="seo-f">' . e($label);
    if ($hint !== '') echo '<span class="muted small">' . e($hint) . '</span>';
    if ($rows > 0) {
        echo '<textarea name="seo_' . e($key) . '" rows="' . $rows . '" data-count="seo_' . e($key) . '"'
            . ($ph !== '' ? ' placeholder="' . e($ph) . '"' : '') . '>' . e($v) . '</textarea>';
    } else {
        echo '<input type="text" name="seo_' . e($key) . '" value="' . e($v) . '" id="seo_' . e($key) . '" data-count="seo_' . e($key) . '"'
            . ($ph !== '' ? ' placeholder="' . e($ph) . '"' : '') . '>';
    }
    echo '</label>';
}

function seo_c(string $key, string $label, string $hint = ''): void
{
    echo '<label class="row seo-c"><input type="checkbox" name="seo_' . e($key) . '" value="1"'
        . (seo_get($key) === '1' ? ' checked' : '') . '> <b>' . e($label) . '</b>';
    if ($hint !== '') echo '<span class="muted small">' . e($hint) . '</span>';
    echo '</label>';
}

function seo_sel(string $key, string $label, array $opts): void
{
    echo '<label class="seo-f">' . e($label) . '<select name="seo_' . e($key) . '">';
    foreach ($opts as $v => $t) {
        echo '<option value="' . e((string)$v) . '"' . (seo_get($key) === (string)$v ? ' selected' : '') . '>' . e($t) . '</option>';
    }
    echo '</select></label>';
}

/** 设置页内嵌的 SEO 区块（不含 form 标签） */
function seo_fields(): void
{
    $s    = seo_all();
    $base = seo_base();
    $site = (string)cfg('site_name', '云商城');
    $homeTitle = strtr($s['home_title'], ['{site}' => $site]);
    $homeDesc  = strtr($s['home_desc'],  ['{site}' => $site]);
    $key = trim((string)$s['indexnow_key']);

    echo '<details class="fold" id="seo"><summary>SEO 搜索优化</summary><div class="foldbody">';
    echo '<input type="hidden" name="seo_section" value="1">';
    echo '<style>
    .seo-preview{border:1px solid rgba(127,127,127,.25);border-radius:14px;padding:14px 16px;margin:4px 0 14px;background:rgba(127,127,127,.05)}
    .seo-preview .pv-url{font-size:12px;opacity:.65;margin-bottom:4px;word-break:break-all}
    .seo-preview .pv-title{font-size:19px;color:#8ab4f8;line-height:1.35;margin-bottom:4px;word-break:break-word}
    .seo-preview .pv-desc{font-size:13px;opacity:.8;line-height:1.6;word-break:break-word}
    </style>';
    echo '<p class="muted small" style="margin:0 0 10px">填好标题和描述就行，robots.txt、sitemap.xml、结构化数据会自动生成。</p>';
    echo '<div class="seo-preview"><div class="pv-url">' . e($base) . '</div>';
    echo '<div class="pv-title" id="pv-title">' . e($homeTitle) . '</div>';
    echo '<div class="pv-desc" id="pv-desc">' . e($homeDesc) . '</div></div>';

    seo_f('home_title', '首页标题', '建议 15–30 字');
    seo_f('home_desc', '首页描述', '建议 50–120 字', '', 3);
    seo_f('home_keywords', '关键词', '英文逗号分隔');
    seo_f('title_tpl', '内页标题模板', '默认 {title} - {site}');

    seo_f('og_image', '分享图地址', '建议 1200×630');
    echo '<label class="seo-f">上传分享图<span class="muted small">≤2MB，JPG/PNG/WebP</span><input type="file" name="og_file" accept="image/jpeg,image/png,image/webp"></label>';
    echo '<label class="row" style="margin-top:8px"><input type="checkbox" name="og_clear" value="1"> 清除已上传的分享图</label>';

    seo_f('verify_google', 'Google 验证码', 'Search Console');
    seo_f('verify_baidu', '百度验证码', '搜索资源平台');
    seo_f('verify_bing', 'Bing 验证码', 'Webmaster');

    seo_f('ga4', 'GA4 统计 ID', 'G-XXXXXXX，可留空');
    seo_f('baidu_hm', '百度统计 ID', '可留空');
    seo_f('head_code', '自定义 head 代码', '可留空', '', 3);
    seo_f('baidu_push_token', '百度推送 token', '可留空');
    seo_f('indexnow_key', 'IndexNow Key', '8 位以上字母数字，可留空');
    echo '<p class="muted small" style="margin:8px 0 0">不知道填什么就点 <a href="#" id="seo-genkey">随机生成</a>。';
    if ($key !== '') echo ' 验证文件：<a href="/' . e($key) . '.txt" target="_blank">/' . e($key) . '.txt</a>';
    echo '</p>';
    echo '<p class="muted small" style="margin:8px 0 0">自动生成：<a target="_blank" href="/robots.txt">robots.txt</a> · <a target="_blank" href="/sitemap.xml">sitemap.xml</a></p>';
    echo '</div></details>';

    $siteJs = json_encode($site, JSON_UNESCAPED_UNICODE);
    echo '<script>(function(){
var SITE=' . $siteJs . ';
[["seo_home_title","pv-title"],["seo_home_desc","pv-desc"]].forEach(function(p){
  var el=document.getElementById(p[0]), pv=document.getElementById(p[1]);
  if(!el||!pv)return;
  el.addEventListener("input",function(){pv.textContent=el.value.replace(/\{site\}/g,SITE);});
});
var g=document.getElementById("seo-genkey");
if(g)g.addEventListener("click",function(e){e.preventDefault();var a="abcdef0123456789",s="";for(var i=0;i<32;i++)s+=a[Math.floor(Math.random()*a.length)];var el=document.getElementById("seo_indexnow_key");if(el){el.value=s;el.focus();}});
if(location.hash==="#seo"){var d=document.getElementById("seo");if(d)d.open=true;}
})();</script>';
}

/** 保存 SEO 字段（供系统设置表单调用） */
function seo_save(array $post, array $files, string &$err = ''): void
{
    $text = ['home_title','home_desc','home_keywords','title_tpl','desc','keywords','lang','author',
             'robots','sitemap_extra','og_type','og_image','twitter_card','twitter_site',
             'org_name','org_logo','org_phone','org_email','jsonld_extra',
             'verify_google','verify_bing','verify_baidu','verify_yandex','verify_360','verify_sogou',
             'ga4','baidu_hm','cf_token','head_code','body_code','baidu_push_token','indexnow_key'];
    foreach ($text as $k) {
        if (!array_key_exists('seo_' . $k, $post)) continue;
        $v = trim((string)$post['seo_' . $k]);
        if (in_array($k, ['head_code', 'body_code'], true) && $v === '0') $v = '';
        set_setting('seo_' . $k, $v);
    }
    if (isset($post['seo_section'])) {
        foreach (['enabled','canonical_on','sitemap_on','noindex_query','noindex_private','og_on','twitter_on','jsonld_on'] as $k) {
            set_setting('seo_' . $k, '1');
        }
    }
    $ik = trim((string)setting('seo_indexnow_key', ''));
    if ($ik !== '') {
        $clean = (string)preg_replace('/[^A-Za-z0-9\-]/', '', $ik);
        if (strlen($clean) < 8) { set_setting('seo_indexnow_key', ''); $err = 'IndexNow Key 不合法（至少 8 位字母或数字），已清空'; }
        elseif ($clean !== $ik) { set_setting('seo_indexnow_key', $clean); }
    }
    if (!empty($post['og_clear'])) set_setting('seo_og_image', '');
    $uf = $files['og_file'] ?? null;
    if ($uf && (int)($uf['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file((string)$uf['tmp_name'])) {
        if ((int)$uf['size'] > 2 * 1024 * 1024) {
            $err = '分享图不能超过 2MB';
        } else {
            $info = @getimagesize((string)$uf['tmp_name']);
            $map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
            if (!$info || !isset($map[$info[2]])) {
                $err = '分享图只支持 JPG / PNG / WebP';
            } else {
                $updir = APP_ROOT . '/public/uploads';
                if (!is_dir($updir)) @mkdir($updir, 0755, true);
                $name = 'seo_og_' . date('YmdHis') . '.' . $map[$info[2]];
                if (@move_uploaded_file((string)$uf['tmp_name'], $updir . '/' . $name)) {
                    set_setting('seo_og_image', '/uploads/' . $name);
                } else {
                    $err = '分享图保存失败，请检查 public/uploads 目录权限';
                }
            }
        }
    }
}
