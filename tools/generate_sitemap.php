<?php
/**
 * Génère un sitemap.xml unique (multilingue) avec annotations hreflang
 * (namespace xhtml) pour toutes les pages indexables :
 * - accueil, pages statiques (nouveautés, meilleures ventes, promos, contact)
 * - catégories actives, produits actifs, pages CMS actives
 *
 * Chaque URL du groupe déclare toutes les versions linguistiques + x-default.
 * URLs absolues, codes de langue génériques (fr, en, es, it).
 *
 * À exécuter sur le VPS : php /tmp/generate_sitemap.php
 */
define('_PS_ADMIN_DIR_', '/var/www/html/admin123');
require_once '/var/www/html/config/config.inc.php';

$db = Db::getInstance();
$base = 'https://fullpowerexhaust.com';

$langs = $db->executeS('SELECT id_lang, iso_code FROM `' . _DB_PREFIX_ . 'lang` WHERE active = 1 ORDER BY id_lang');
$defaultLang = (int) Configuration::get('PS_LANG_DEFAULT');
$isoById = [];
foreach ($langs as $l) {
    $isoById[(int) $l['id_lang']] = $l['iso_code'];
}

function mkUrl($base, $idLang, $defaultLang, $isoById, $path = '')
{
    $prefix = ((int) $idLang === (int) $defaultLang) ? '' : '/' . $isoById[(int) $idLang];
    $path = ltrim($path, '/');
    return $base . $prefix . '/' . $path;
}

function esc($s)
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/**
 * @param array $urlsByLang id_lang => url
 * @return string XML <url> block
 */
function emitGroup($urlsByLang, $defaultLang, $isoById)
{
    if (empty($urlsByLang)) {
        return '';
    }
    $out = '';
    $xdefault = isset($urlsByLang[$defaultLang]) ? $urlsByLang[$defaultLang] : reset($urlsByLang);
    foreach ($urlsByLang as $idLang => $url) {
        $out .= "  <url>\n";
        $out .= '    <loc>' . esc($url) . "</loc>\n";
        foreach ($urlsByLang as $altLang => $altUrl) {
            $out .= '    <xhtml:link rel="alternate" hreflang="' . esc($isoById[(int) $altLang]) . '" href="' . esc($altUrl) . '"/>' . "\n";
        }
        $out .= '    <xhtml:link rel="alternate" hreflang="x-default" href="' . esc($xdefault) . '"/>' . "\n";
        $out .= "  </url>\n";
    }
    return $out;
}

$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";

/* ---------- Accueil (1 groupe) ---------- */
$home = [];
foreach ($langs as $l) {
    $home[(int) $l['id_lang']] = mkUrl($base, (int) $l['id_lang'], $defaultLang, $isoById, '');
}
$xml .= emitGroup($home, $defaultLang, $isoById);

/* ---------- Pages statiques ---------- */
$staticPages = ['new-products', 'best-sales', 'prices-drop', 'contact'];
$metaRows = $db->executeS(
    'SELECT m.page, ml.id_lang, ml.url_rewrite FROM `' . _DB_PREFIX_ . 'meta` m
     JOIN `' . _DB_PREFIX_ . "meta_lang` ml ON ml.id_meta = m.id_meta
     WHERE m.page IN ('" . implode("','", $staticPages) . "')"
);
$metaByPage = [];
foreach ($metaRows as $r) {
    $metaByPage[$r['page']][(int) $r['id_lang']] = $r['url_rewrite'];
}
foreach ($staticPages as $page) {
    if (empty($metaByPage[$page])) {
        continue;
    }
    $urls = [];
    foreach ($langs as $l) {
        $idLang = (int) $l['id_lang'];
        if (!empty($metaByPage[$page][$idLang])) {
            $urls[$idLang] = mkUrl($base, $idLang, $defaultLang, $isoById, $metaByPage[$page][$idLang]);
        }
    }
    $xml .= emitGroup($urls, $defaultLang, $isoById);
}

/* ---------- Pages CMS ---------- */
$cmsRows = $db->executeS(
    'SELECT cl.id_cms, cl.id_lang, cl.link_rewrite FROM `' . _DB_PREFIX_ . 'cms_lang` cl
     JOIN `' . _DB_PREFIX_ . 'cms` c ON c.id_cms = cl.id_cms
     WHERE c.active = 1 AND c.indexation = 1 AND cl.id_shop = 1'
);
$cms = [];
foreach ($cmsRows as $r) {
    $cms[(int) $r['id_cms']][(int) $r['id_lang']] = $r['link_rewrite'];
}
foreach ($cms as $idCms => $byLang) {
    $urls = [];
    foreach ($byLang as $idLang => $lr) {
        $urls[$idLang] = mkUrl($base, $idLang, $defaultLang, $isoById, 'content/' . $idCms . '-' . $lr);
    }
    $xml .= emitGroup($urls, $defaultLang, $isoById);
}

/* ---------- Catégories ---------- */
$catRows = $db->executeS(
    'SELECT cl.id_category, cl.id_lang, cl.link_rewrite FROM `' . _DB_PREFIX_ . 'category_lang` cl
     JOIN `' . _DB_PREFIX_ . 'category` c ON c.id_category = cl.id_category
     WHERE c.active = 1 AND cl.id_shop = 1 AND cl.id_category > 2'
);
$cats = [];
foreach ($catRows as $r) {
    $cats[(int) $r['id_category']][(int) $r['id_lang']] = $r['link_rewrite'];
}
foreach ($cats as $idCat => $byLang) {
    $urls = [];
    foreach ($byLang as $idLang => $lr) {
        $urls[$idLang] = mkUrl($base, $idLang, $defaultLang, $isoById, $idCat . '-' . $lr);
    }
    $xml .= emitGroup($urls, $defaultLang, $isoById);
}

/* ---------- Produits ---------- */
$prodRows = $db->executeS(
    'SELECT pl.id_product, pl.id_lang, pl.link_rewrite FROM `' . _DB_PREFIX_ . 'product_lang` pl
     JOIN `' . _DB_PREFIX_ . 'product` p ON p.id_product = pl.id_product
     WHERE p.active = 1 AND pl.id_shop = 1'
);
$prods = [];
foreach ($prodRows as $r) {
    $prods[(int) $r['id_product']][(int) $r['id_lang']] = $r['link_rewrite'];
}
foreach ($prods as $idProd => $byLang) {
    $urls = [];
    foreach ($byLang as $idLang => $lr) {
        $urls[$idLang] = mkUrl($base, $idLang, $defaultLang, $isoById, $idProd . '-' . $lr . '.html');
    }
    $xml .= emitGroup($urls, $defaultLang, $isoById);
}

$xml .= '</urlset>' . "\n";

$target = '/var/www/html/sitemap.xml';
file_put_contents($target, $xml);
@chown($target, 'www-data');
@chmod($target, 0644);

echo "sitemap.xml genere : " . strlen($xml) . " octets\n";
echo "produits: " . count($prods) . ", categories: " . count($cats) . ", cms: " . count($cms) . "\n";
echo "TERMINE\n";
