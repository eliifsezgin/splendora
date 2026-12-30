<?php
/**
 * Splendora — arama motoru ve sosyal medya etiketleri
 *
 * Site gerçek bir alan adına taşındığında SITE_ADRESI'ni doldurun
 * (ör. 'https://www.splendora.com.tr/'). Boşken adres, gelen istekten hesaplanır.
 */
const SITE_ADRESI = '';
const SITE_ADI    = 'Splendora';
const SITE_ACIKLAMA_VARSAYILAN = 'Splendora el yapımı takı: yüzük, küpe, kolye ve bileklikte zarif, özgün tasarımlar. Kapıda ödeme ve sipariş takibi.';

/** Sitenin kök adresi, sonunda / ile. */
function site_adresi(): string
{
    if (SITE_ADRESI !== '') return rtrim(SITE_ADRESI, '/') . '/';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') == 443;
    // Host başlığı dışarıdan gelir: yalnızca alan adı karakterlerine izin ver
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    $klasor = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $klasor . '/';
}

/** Göreli yolu tam adrese çevirir (uploads/x.jpg → https://.../uploads/x.jpg). */
function tam_adres(string $yol): string
{
    return preg_match('#^https?://#', $yol) ? $yol : site_adresi() . ltrim($yol, '/');
}

/**
 * <head> içine açıklama, standart adres (canonical), Open Graph ve Twitter etiketlerini yazar.
 * Seçenekler: baslik, aciklama, yol (canonical, ör. 'urun.php?id=5'), gorsel, tur ('website'|'product'), noindex (bool)
 */
function seo_etiketleri(array $s): string
{
    $baslik   = $s['baslik'] ?? SITE_ADI;
    $aciklama = trim(preg_replace('/\s+/u', ' ', $s['aciklama'] ?? '')) ?: SITE_ACIKLAMA_VARSAYILAN;
    if (mb_strlen($aciklama) > 160) $aciklama = rtrim(mb_substr($aciklama, 0, 157)) . '…';
    $adres  = tam_adres($s['yol'] ?? basename($_SERVER['SCRIPT_NAME'] ?? 'anasayfa.php'));
    $gorsel = tam_adres($s['gorsel'] ?? 'img/yeni/kampanya-foto.webp');
    $e = fn($v) => htmlspecialchars($v, ENT_QUOTES);

    $h  = '<meta name="description" content="' . $e($aciklama) . "\">\n";
    if (!empty($s['noindex'])) {
        $h .= "    <meta name=\"robots\" content=\"noindex, follow\">\n";
    } else {
        $h .= '    <link rel="canonical" href="' . $e($adres) . "\">\n";
    }
    $h .= '    <meta property="og:site_name" content="' . SITE_ADI . "\">\n";
    $h .= "    <meta property=\"og:locale\" content=\"tr_TR\">\n";
    $h .= '    <meta property="og:type" content="' . $e($s['tur'] ?? 'website') . "\">\n";
    $h .= '    <meta property="og:title" content="' . $e($baslik) . "\">\n";
    $h .= '    <meta property="og:description" content="' . $e($aciklama) . "\">\n";
    $h .= '    <meta property="og:url" content="' . $e($adres) . "\">\n";
    $h .= '    <meta property="og:image" content="' . $e($gorsel) . "\">\n";
    $h .= "    <meta name=\"twitter:card\" content=\"summary_large_image\">\n";
    $h .= "    <meta name=\"theme-color\" content=\"#fcf9f6\">\n";
    return $h;
}

/** Arama motorları için yapılandırılmış veri (JSON-LD). */
function json_ld(array $veri): string
{
    return '<script type="application/ld+json">'
        . json_encode(['@context' => 'https://schema.org'] + $veri, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)
        . "</script>\n";
}
