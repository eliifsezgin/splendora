<?php
/**
 * Splendora — Ürün detay sayfası (urun.php?id=5)
 */
require 'guvenlik.php';   // oturum + güvenlik anahtarı (yorum formu)
include 'baglan.php';
require_once 'yardimci.php';
include 'seo.php';
require_once 'secenek.php';

const YORUM_SINIRI = 3;       // bir oturumdan 10 dakikada en fazla yorum

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$sorgu = $db->prepare("
    SELECT u.*, k.kategori_adi
    FROM urunler u
    LEFT JOIN kategoriler k ON u.kategori_id = k.kategori_id
    WHERE u.urun_id = ?
");
$sorgu->execute([$id]);
$urun = $sorgu->fetch(PDO::FETCH_ASSOC);

if (!$urun) {
    http_response_code(404);
}

// Öneriler: aynı serinin diğer parçaları ("Setini Tamamla"), yoksa başka kategorilerden tamamlayıcılar
require_once 'seri.php';
require_once 'kisisel.php';
require_once 'yorum_foto.php';
require_once 'set_ayar.php';
require_once 'uye.php';
$benzerler = [];
$oneri_baslik = $oneri_aciklama = '';
$oneri_seri = false;
if ($urun) {
    [$oneri_baslik, $oneri_aciklama, $benzerler, $oneri_seri] = urun_onerileri($db, $urun);
}

// ── Yorum gönderme ──
$yorum_form = ['ad' => '', 'puan' => 0, 'yorum' => ''];
$yorum_hatalar = [];
if ($urun && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['yorum_gonder'])) {
    csrf_dogrula();
    $yorum_form = [
        'ad'    => trim($_POST['ad'] ?? ''),
        'puan'  => (int)($_POST['puan'] ?? 0),
        'yorum' => trim($_POST['yorum'] ?? ''),
    ];
    $_SESSION['yorum_zamanlari'] = array_filter($_SESSION['yorum_zamanlari'] ?? [], fn($t) => $t > time() - 600);

    if (!empty($_POST['web_sitesi'])) {          // görünmez tuzak alan doluysa bot: kaydetmeden geç
        header("Location: urun.php?id={$urun['urun_id']}&yorum=alindi#yorumlar");
        exit;
    }
    if (count($_SESSION['yorum_zamanlari']) >= YORUM_SINIRI) {
        $yorum_hatalar[] = 'Kısa sürede çok fazla yorum gönderdiniz. Lütfen biraz sonra tekrar deneyin.';
    }
    $ad_uz = mb_strlen($yorum_form['ad']);
    if ($ad_uz < 2 || $ad_uz > 60)                               $yorum_hatalar[] = 'Adınızı yazın (2-60 karakter).';
    if ($yorum_form['puan'] < 1 || $yorum_form['puan'] > 5)     $yorum_hatalar[] = '1 ile 5 arasında bir puan seçin.';
    $y_uz = mb_strlen($yorum_form['yorum']);
    if ($y_uz < 10 || $y_uz > 1000)                              $yorum_hatalar[] = 'Yorum 10 ile 1000 karakter arasında olmalı.';

    // Fotoğraflar (isteğe bağlı, en fazla 3): metin hatası yoksa işlenir; biri hatalıysa hiçbiri kaydedilmez
    $foto_adlari = [];
    $foto_dosyalari = yorum_foto_dosyalari($_FILES['fotolar'] ?? null);
    if (!$yorum_hatalar && count($foto_dosyalari) > YORUM_FOTO_SINIR) {
        $yorum_hatalar[] = 'En fazla ' . YORUM_FOTO_SINIR . ' fotoğraf ekleyebilirsiniz.';
    } elseif (!$yorum_hatalar) {
        foreach ($foto_dosyalari as $fd) {
            $sonuc = yorum_foto_kaydet($fd);
            if ($sonuc['hata'] !== '') { $yorum_hatalar[] = $sonuc['hata'] . ' Fotoğrafları yeniden seçmeniz gerekiyor.'; break; }
            $foto_adlari[] = $sonuc['ad'];
        }
        if ($yorum_hatalar) { foreach ($foto_adlari as $fa) gorsel_sil($fa); $foto_adlari = []; }
    }

    if (!$yorum_hatalar) {
        $db->prepare("INSERT INTO yorumlar (urun_id, ad, puan, yorum) VALUES (?, ?, ?, ?)")
           ->execute([$urun['urun_id'], $yorum_form['ad'], $yorum_form['puan'], $yorum_form['yorum']]);
        $yeni_yorum = (int)$db->lastInsertId();
        $foto_ekle = $db->prepare("INSERT INTO yorum_fotolari (yorum_id, gorsel, sira) VALUES (?, ?, ?)");
        foreach ($foto_adlari as $i => $fa) $foto_ekle->execute([$yeni_yorum, $fa, $i]);
        $_SESSION['yorum_zamanlari'][] = time();
        header("Location: urun.php?id={$urun['urun_id']}&yorum=alindi#yorumlar");
        exit;
    }
}

// ── Onaylı yorumlar ve puan özeti ──
$yorumlar  = [];
$puan_ozet = ['sayi' => 0, 'ortalama' => 0.0, 'dagilim' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]];
if ($urun) {
    $y = $db->prepare("SELECT yorum_id, ad, puan, yorum, tarih FROM yorumlar WHERE urun_id = ? AND onayli = 1 ORDER BY yorum_id DESC");
    $y->execute([$urun['urun_id']]);
    $yorumlar = $y->fetchAll(PDO::FETCH_ASSOC);
    foreach ($yorumlar as $yr) $puan_ozet['dagilim'][(int)$yr['puan']]++;
    $puan_ozet['sayi']     = count($yorumlar);
    $puan_ozet['ortalama'] = $yorumlar ? array_sum(array_column($yorumlar, 'puan')) / count($yorumlar) : 0.0;
}

// ── Fotoğraf galerisi: ana görsel + ek fotoğraflar ──
$galeri = [];
if ($urun) {
    if (!empty($urun['gorsel'])) $galeri[] = $urun['gorsel'];
    $g = $db->prepare("SELECT gorsel FROM urun_gorselleri WHERE urun_id = ? ORDER BY sira, gorsel_id");
    $g->execute([$urun['urun_id']]);
    $galeri = array_merge($galeri, $g->fetchAll(PDO::FETCH_COLUMN));
}

// ── 360° görünüm ──
require_once 'donen360.php';
$donen = $urun ? donen_bilgi($db, (int)$urun['urun_id']) : null;

// ── Seçenekler (yüzük ölçüsü vb.) ──
$secenekler = $urun && secenekli_mi($urun) ? urun_secenekleri($db, (int)$urun['urun_id']) : [];
$rehber_linki = $secenekler ? olcu_rehberi_linki($urun['secenek_turu']) : '';

$stokta = $urun && $urun['stok'] > 0;
$maks   = $urun ? min(20, (int)$urun['stok']) : 0;
$aktif_sayfa = 'koleksiyonlar';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title><?= $urun ? htmlspecialchars($urun['urun_adi']) . ' | Splendora' : 'Ürün bulunamadı | Splendora' ?></title>
    <?php if ($urun): ?>
        <?= seo_etiketleri([
            'baslik'   => $urun['urun_adi'] . ' | Splendora',
            'aciklama' => trim($urun['aciklama']) !== '' ? $urun['aciklama'] : $urun['urun_adi'] . ' — Splendora el yapımı ' . mb_strtolower($urun['kategori_adi'] ?? 'takı') . '.',
            'yol'      => 'urun.php?id=' . (int)$urun['urun_id'],
            'gorsel'   => $galeri ? 'uploads/' . $galeri[0] : null,
            'tur'      => 'product',
        ]) ?>
        <meta property="product:price:amount" content="<?= number_format(satis_fiyati($urun), 2, '.', '') ?>">
        <meta property="product:price:currency" content="TRY">
        <?php
        $ld = [
            '@type' => 'Product',
            'name'  => $urun['urun_adi'],
            'sku'   => 'SPL-' . (int)$urun['urun_id'],
            'brand' => ['@type' => 'Brand', 'name' => SITE_ADI],
            'image' => array_map(fn($g) => tam_adres('uploads/' . $g), $galeri),
            'offers' => [
                '@type' => 'Offer',
                'url' => tam_adres('urun.php?id=' . (int)$urun['urun_id']),
                'priceCurrency' => 'TRY',
                'price' => number_format(satis_fiyati($urun), 2, '.', ''),
                'availability' => 'https://schema.org/' . ($stokta ? 'InStock' : 'OutOfStock'),
                'itemCondition' => 'https://schema.org/NewCondition',
            ],
        ];
        if (trim($urun['aciklama']) !== '') $ld['description'] = $urun['aciklama'];
        if (!empty($urun['kategori_adi']))  $ld['category'] = $urun['kategori_adi'];
        if ($puan_ozet['sayi']) {
            $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => round($puan_ozet['ortalama'], 1), 'reviewCount' => $puan_ozet['sayi'], 'bestRating' => 5, 'worstRating' => 1];
            $ld['review'] = array_map(fn($y) => [
                '@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => $y['ad']],
                'datePublished' => date('Y-m-d', strtotime($y['tarih'])), 'reviewBody' => $y['yorum'],
                'reviewRating' => ['@type' => 'Rating', 'ratingValue' => (int)$y['puan'], 'bestRating' => 5],
            ], array_slice($yorumlar, 0, 10));
        }
        echo json_ld($ld);
        echo json_ld(['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Ana Sayfa', 'item' => tam_adres('anasayfa.php')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $urun['kategori_adi'] ?? 'Koleksiyon', 'item' => tam_adres('koleksiyon.php?kat=' . (int)$urun['kategori_id'])],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $urun['urun_adi']],
        ]]);
        ?>
    <?php else: ?>
        <meta name="robots" content="noindex">
    <?php endif; ?>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <?php if ($donen): ?><link rel="stylesheet" href="assets/donen.css?v=1"><?php endif; ?>
    <link rel="stylesheet" href="assets/urun.css">
    <style>
        .urun-sayfa { max-width: 1100px; margin: 0 auto; padding: 30px 4% 70px; }

        .yol { font-size: 11px; letter-spacing: 1.5px; text-transform: uppercase; color: #999; margin-bottom: 26px; }
        .yol a { color: #999; text-decoration: none; }
        .yol a:hover { color: var(--logo-color); }
        .yol span { margin: 0 8px; }

        .urun-izgara { display: grid; grid-template-columns: 1fr 1fr; gap: 56px; align-items: start; }

        .urun-gorsel {
            background: #f5eeec; border-radius: 28px; aspect-ratio: 1 / 1; overflow: hidden;
            display: flex; align-items: center; justify-content: center; position: relative;
        }
        .urun-gorsel img { width: 100%; height: 100%; object-fit: cover; transition: transform .5s; cursor: zoom-in; }
        .urun-gorsel.yakin img { transform: scale(1.8); cursor: zoom-out; }
        .urun-gorsel > i { font-size: 80px; color: var(--button-bg); }
        .tukendi-etiket {
            position: absolute; top: 18px; left: 18px; background: #2e2222; color: #fff;
            font-size: 10px; letter-spacing: 2px; text-transform: uppercase; padding: 6px 12px; border-radius: 20px;
        }

        .urun-bilgi .kategori { font-size: 11px; letter-spacing: 3px; text-transform: uppercase; color: var(--logo-color); font-weight: 500; }
        .urun-bilgi h1 {
            font-family: 'Playfair Display', serif; font-weight: 400; font-size: 34px; line-height: 1.25;
            color: #2e2222; margin: 10px 0 16px;
        }
        .urun-fiyat { font-size: 24px; font-weight: 500; color: #2e2222; margin-bottom: 8px; }
        .stok-bilgi { font-size: 12px; margin-bottom: 26px; }

        /* Seçenek (ölçü) seçimi */
        .secenek-sec { margin: -6px 0 24px; }
        .secenek-ust { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 10px; font-size: 13px; color: #6b5a5c; }
        .secenek-ust strong { color: #2e2222; font-weight: 500; }
        .secenek-ust a { font-size: 12px; color: #a0646c; text-decoration: none; white-space: nowrap; }
        .secenek-ust a:hover { text-decoration: underline; }
        .secenek-cipler { display: flex; flex-wrap: wrap; gap: 8px; }
        .secenek-cip {
            min-width: 52px; padding: 10px 14px; border: 1px solid var(--border-color); border-radius: 12px; background: #fff;
            font-family: inherit; font-size: 13px; color: #4a3c3e; cursor: pointer; transition: all .2s;
        }
        .secenek-cip:hover:not(:disabled) { border-color: var(--logo-color); }
        .secenek-cip.secili { background: #4a2f2c; border-color: #4a2f2c; color: #fff; }
        .secenek-cip:disabled { color: #c9bcbd; background: #faf6f6; text-decoration: line-through; cursor: not-allowed; }
        .secenek-cip:focus-visible { outline: 2px solid var(--logo-color); outline-offset: 2px; }
        .secenek-uyari { margin-top: 10px; font-size: 12px; color: #c0505a; }
        .secenek-sec.eksik .secenek-cipler { animation: secenekSalla .4s; }
        .secenek-sec.eksik .secenek-cip:not(:disabled) { border-color: #e3a0a8; }
        @keyframes secenekSalla { 0%, 100% { transform: none; } 25% { transform: translateX(-5px); } 75% { transform: translateX(5px); } }
        .stok-bilgi.var { color: #5a9e7a; }
        .stok-bilgi.az { color: #c27a5a; }
        .stok-bilgi.yok { color: #e07070; }

        .aciklama { font-size: 14px; line-height: 1.9; color: #666; white-space: pre-line; margin-bottom: 30px; }

        .satin-al { display: flex; gap: 12px; align-items: stretch; flex-wrap: wrap; }
        .adet-secici {
            display: flex; align-items: center; border: 1px solid var(--border-color); border-radius: 14px; overflow: hidden;
        }
        .adet-secici button {
            width: 42px; height: 50px; border: none; background: #fff; font-size: 18px; color: #777; cursor: pointer;
        }
        .adet-secici button:hover { background: var(--accent-pink); color: var(--logo-color); }
        .adet-secici input {
            width: 46px; height: 50px; border: none; text-align: center; font-family: inherit; font-size: 15px;
            -moz-appearance: textfield;
        }
        .adet-secici input::-webkit-inner-spin-button { -webkit-appearance: none; }

        .btn-sepet, .btn-hemen {
            flex: 1; min-width: 170px; padding: 0 22px; height: 52px; border-radius: 14px; border: none; cursor: pointer;
            font-family: 'Poppins', sans-serif; font-size: 11px; font-weight: 600; letter-spacing: 2.5px; text-transform: uppercase;
            transition: all .3s;
        }
        .btn-sepet { background: var(--button-bg); color: #555; }
        .btn-sepet:hover { background: #ddb0b4; box-shadow: 0 6px 18px rgba(201,162,168,.35); }
        .btn-hemen { background: #2e2222; color: #fff; }
        .btn-hemen:hover { background: #4a3a3a; }
        .btn-sepet:disabled, .btn-hemen:disabled { opacity: .45; cursor: not-allowed; box-shadow: none; }

        .guven { display: flex; gap: 22px; flex-wrap: wrap; margin-top: 30px; padding-top: 24px; border-top: 1px solid var(--border-color); }
        .guven div { display: flex; align-items: center; gap: 10px; font-size: 12px; color: #777; }
        .guven i { color: var(--logo-color); font-size: 16px; }

        .benzer { margin-top: 80px; }
        .benzer h2 {
            font-family: 'Playfair Display', serif; font-weight: 400; font-size: 24px; letter-spacing: 4px;
            text-transform: uppercase; text-align: center; color: #2e2222; margin-bottom: 30px;
        }
        .benzer-izgara { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; }
        .benzer h2 { margin-bottom: 8px; }
        .benzer-aciklama { text-align: center; font-family: 'Cormorant Garamond', serif; font-size: 18px; color: #8a6b6d; margin: 0 0 30px; }
        .seri-oneri .benzer-izgara { grid-template-columns: repeat(auto-fit, minmax(180px, 250px)); justify-content: center; }
        .seri-oneri { background: linear-gradient(180deg, #fbf3f1 0%, rgba(251,243,241,0) 100%); border-radius: 28px; padding: 40px 30px 10px; }
        .set-bilgi { width: fit-content; margin: -14px auto 30px; padding: 10px 18px; border-radius: 30px; background: #fff; border: 1px solid #ecd9c4; color: #8a6b4d; font-size: 12px; text-align: center; }
        .set-bilgi i { color: #b08d5b; margin-right: 6px; }
        .set-bilgi strong { color: #4a2f2c; font-weight: 600; }
        .stok-haber { background: #fbf3f1; border: 1px solid #f0dcd8; border-radius: 18px; padding: 16px 18px; margin: 0 0 22px; }
        .stok-haber p { margin: 0 0 12px; font-size: 13px; color: #6b5052; line-height: 1.6; }
        .stok-haber p i, .stok-haber-ac i { color: var(--logo-color); margin-right: 4px; }
        .stok-haber-satir { display: flex; gap: 8px; flex-wrap: wrap; }
        .stok-haber-satir[hidden] { display: none; }
        .stok-haber-satir input, .stok-haber-satir select { flex: 1; min-width: 140px; padding: 11px 14px; border: 1px solid #ecd9d5; border-radius: 12px; font-family: inherit; font-size: 13px; background: #fff; }
        .stok-haber-satir select { flex: 0 0 auto; }
        .stok-haber-satir button { padding: 0 20px; height: 42px; border: none; border-radius: 12px; background: #2e2222; color: #fff; font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; cursor: pointer; }
        .stok-haber-satir button:disabled { opacity: .6; }
        .stok-haber-sonuc { font-size: 12px; margin-top: 10px; }
        .stok-haber-sonuc:empty { display: none; }
        .stok-haber-sonuc.ok { color: #2f7a55; } .stok-haber-sonuc.hata { color: #b54848; }
        .stok-haber.kapali { background: none; border: none; padding: 0; }
        .stok-haber.kapali .stok-haber-form { display: none; }
        .stok-haber:not(.kapali) .stok-haber-ac { display: none; }
        .stok-haber-ac { border: none; background: none; padding: 0; font-family: inherit; font-size: 12px; color: #8a6b6d; text-decoration: underline; cursor: pointer; }
        .benzer-kat { display: block; font-size: 9px; letter-spacing: 2px; text-transform: uppercase; color: var(--logo-color); margin-bottom: 4px; }
        .seri-etiket { color: #b08d5b; letter-spacing: 2px; }
        .benzer-kart {
            background: #fff; border: 1px solid var(--border-color); border-radius: 20px; padding: 14px;
            text-decoration: none; color: inherit; transition: transform .3s, box-shadow .3s;
        }
        .benzer-kart:hover { transform: translateY(-4px); box-shadow: 0 10px 28px rgba(201,162,168,.15); }
        .benzer-kart .kutu {
            background: #f5eeec; border-radius: 14px; aspect-ratio: 1/1; overflow: hidden; margin-bottom: 12px;
            display: flex; align-items: center; justify-content: center;
        }
        .benzer-kart img { width: 100%; height: 100%; object-fit: cover; }
        .benzer-kart h4 { font-size: 13px; font-weight: 500; margin: 0 0 4px; }
        .benzer-kart span { font-size: 13px; color: var(--logo-color); font-weight: 500; }

        .bulunamadi { text-align: center; padding: 80px 20px; }
        .bulunamadi i { font-size: 46px; color: var(--button-bg); margin-bottom: 18px; }
        .bulunamadi h1 { font-family: 'Playfair Display', serif; font-weight: 400; margin-bottom: 12px; }
        .bulunamadi a {
            display: inline-block; margin-top: 18px; background: var(--button-bg); color: #555; padding: 14px 34px;
            border-radius: 14px; text-decoration: none; font-size: 11px; letter-spacing: 2.5px; text-transform: uppercase; font-weight: 600;
        }

        @media (max-width: 900px) {
            .urun-izgara { grid-template-columns: 1fr; gap: 30px; }
            .benzer-izgara, .seri-oneri .benzer-izgara { grid-template-columns: repeat(2, 1fr); }
            .seri-oneri { padding: 30px 16px 6px; }
        }
        .donen-secici { display: inline-flex; gap: 4px; padding: 4px; margin-bottom: 12px; border-radius: 30px; background: #f6ebe9; }
        .donen-secici button { border: none; background: none; padding: 7px 16px; border-radius: 30px; cursor: pointer; font-family: 'Poppins', sans-serif; font-size: 11px; font-weight: 600; letter-spacing: 1px; color: #8a6b6d; transition: background .3s, color .3s; }
        .donen-secici button.aktif { background: #4a2f2c; color: #f4e6cf; }
        .urun-donen .donen-rozet { left: auto; right: 16px; }
        .urun-donen { background: radial-gradient(circle at 50% 40%, #fff 0%, #f6e8e6 100%); }
        .urun-donen[hidden], .urun-gorsel[hidden], .galeri-kucuk[hidden] { display: none !important; }
    </style>
</head>
<body>

<?php $istatistik_ek = $urun ? ['urun' => (int)$urun['urun_id']] : []; include 'header.php'; ?>

<main class="urun-sayfa">
<?php if (!$urun): ?>
    <div class="bulunamadi">
        <i class="fas fa-gem"></i>
        <h1>Ürün bulunamadı</h1>
        <p>Aradığınız ürün kaldırılmış olabilir.</p>
        <a href="anasayfa.php#koleksiyonlar">Koleksiyona Dön</a>
    </div>
<?php else: ?>
    <div class="yol">
        <a href="anasayfa.php">Ana Sayfa</a><span>/</span>
        <a href="koleksiyon.php?kat=<?= (int)$urun['kategori_id'] ?>"><?= htmlspecialchars($urun['kategori_adi'] ?? 'Koleksiyon') ?></a><span>/</span>
        <?= htmlspecialchars($urun['urun_adi']) ?>
    </div>

    <div class="urun-izgara">
        <div class="urun-galeri">
            <?php if ($donen): ?>
                <div class="donen-secici" role="tablist" aria-label="Görünüm">
                    <button type="button" class="aktif" role="tab" aria-selected="true" data-gorunum="donen"><i class="fas fa-sync-alt"></i> 360°</button>
                    <button type="button" role="tab" aria-selected="false" data-gorunum="foto"><i class="far fa-image"></i> Fotoğraflar</button>
                </div>
                <div class="urun-gorsel urun-donen donen-kap" id="urunDonen" data-ayar='<?= htmlspecialchars(json_encode(donen_ayar($donen), JSON_UNESCAPED_SLASHES), ENT_QUOTES) ?>'>
                    <span class="donen-rozet"><i class="fas fa-sync-alt"></i> 360°</span>
                    <span class="donen-ipucu"><i class="fas fa-arrows-alt-h"></i> Çevirmek için sürükleyin</span>
                    <?php if (!$stokta): ?><span class="tukendi-etiket">Tükendi</span><?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="urun-gorsel" id="urunGorsel"<?= $donen ? ' hidden' : '' ?>>
                <?php if ($galeri): ?>
                    <img src="uploads/<?= htmlspecialchars($galeri[0]) ?>" alt="<?= htmlspecialchars($urun['urun_adi']) ?>" id="anaGorsel">
                <?php else: ?>
                    <i class="fas fa-gem"></i>
                <?php endif; ?>
                <?php if (!$stokta): ?><span class="tukendi-etiket">Tükendi</span><?php endif; ?>
                <?php if (count($galeri) > 1): ?>
                    <button type="button" class="galeri-ok sol" onclick="galeriGit(-1)" aria-label="Önceki fotoğraf"><i class="fas fa-chevron-left"></i></button>
                    <button type="button" class="galeri-ok sag" onclick="galeriGit(1)" aria-label="Sonraki fotoğraf"><i class="fas fa-chevron-right"></i></button>
                    <span class="galeri-sayac" id="galeriSayac">1 / <?= count($galeri) ?></span>
                <?php endif; ?>
            </div>
            <?php if (count($galeri) > 1): ?>
                <div class="galeri-kucuk" id="galeriKucuk" role="tablist"<?= $donen ? ' hidden' : '' ?> aria-label="Ürün fotoğrafları">
                    <?php foreach ($galeri as $i => $gor): ?>
                        <button type="button" class="<?= $i === 0 ? 'aktif' : '' ?>" onclick="galeriSec(<?= $i ?>)"
                                role="tab" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" aria-label="Fotoğraf <?= $i + 1 ?>">
                            <img src="uploads/<?= htmlspecialchars($gor) ?>" alt="" loading="lazy">
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="urun-bilgi">
            <div class="kategori"><?= htmlspecialchars($urun['kategori_adi'] ?? '') ?><?php if (!empty($urun['seri'])): ?> <span class="seri-etiket">· <?= htmlspecialchars($urun['seri']) ?> serisi</span><?php endif; ?></div>
            <h1><?= htmlspecialchars($urun['urun_adi']) ?></h1>
            <?php if ($puan_ozet['sayi']): ?>
                <a href="#yorumlar" class="puan-ozet-kisa">
                    <?= yildiz_html($puan_ozet['ortalama']) ?> <?= number_format($puan_ozet['ortalama'], 1, ',', '') ?>
                    <span>(<?= $puan_ozet['sayi'] ?> yorum)</span>
                </a>
            <?php endif; ?>
            <div class="urun-fiyat"><?= fiyat_html($urun) ?>
                <?php if (indirim_yuzde($urun)): ?><span class="indirim-rozet" style="vertical-align:middle;margin-left:8px">%<?= indirim_yuzde($urun) ?> indirim</span><?php endif; ?>
            </div>

            <div id="stokBilgi">
            <?php if (!$stokta): ?>
                <div class="stok-bilgi yok"><i class="fas fa-times-circle"></i> Bu ürün şu an stokta yok</div>
            <?php elseif ($urun['stok'] <= 3 && !$secenekler): ?>
                <div class="stok-bilgi az"><i class="fas fa-fire"></i> Acele edin, son <?= (int)$urun['stok'] ?> adet!</div>
            <?php else: ?>
                <div class="stok-bilgi var"><i class="fas fa-check-circle"></i> Stokta var</div>
            <?php endif; ?>
            </div>

            <?php if (trim($urun['aciklama']) !== ''): ?>
                <p class="aciklama"><?= htmlspecialchars($urun['aciklama']) ?></p>
            <?php endif; ?>

            <?php if ($secenekler && $stokta): ?>
                <div class="secenek-sec" id="secenekSec">
                    <div class="secenek-ust">
                        <span id="secenekEtiket"><?= htmlspecialchars($urun['secenek_turu']) ?>: <strong id="seciliSecenek">Seçiniz</strong></span>
                        <?php if ($rehber_linki): ?>
                            <a href="<?= $rehber_linki ?>" target="_blank" rel="noopener"><i class="fas fa-ruler"></i> Ölçü rehberi</a>
                        <?php endif; ?>
                    </div>
                    <div class="secenek-cipler" role="radiogroup" aria-labelledby="secenekEtiket">
                        <?php foreach ($secenekler as $s): ?>
                            <button type="button" class="secenek-cip" role="radio" aria-checked="false"
                                    data-id="<?= (int)$s['secenek_id'] ?>" data-ad="<?= htmlspecialchars($s['ad']) ?>" data-stok="<?= (int)$s['stok'] ?>"
                                    <?= $s['stok'] > 0 ? '' : 'disabled title="Tükendi"' ?>><?= htmlspecialchars($s['ad']) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="secenek-uyari" id="secenekUyari" role="alert" hidden>
                        <i class="fas fa-exclamation-circle"></i> Lütfen bir <?= htmlspecialchars(mb_strtolower($urun['secenek_turu'])) ?> seçin.
                    </div>
                </div>
            <?php endif; ?>

            <?php $tukenen_olculer = array_values(array_filter($secenekler, fn($s) => (int)$s['stok'] <= 0));
                  $haber_uye = aktif_uye($db); ?>
            <?php if (!$stokta || $tukenen_olculer): ?>
                <div class="stok-haber<?= $stokta ? ' kapali' : '' ?>" id="stokHaber">
                    <?php if ($stokta): ?>
                        <button type="button" class="stok-haber-ac" onclick="document.getElementById('stokHaber').classList.remove('kapali')"><i class="far fa-bell"></i> Aradığınız <?= htmlspecialchars(mb_strtolower($urun['secenek_turu'])) ?> tükendi mi? Gelince haber verelim</button>
                    <?php endif; ?>
                    <form class="stok-haber-form" id="stokHaberForm">
                        <p><i class="far fa-bell"></i> <strong>Stok gelince haber verelim.</strong> E-postanızı bırakın, yeniden stoklandığında size yazalım.</p>
                        <div class="stok-haber-satir">
                            <?php if ($tukenen_olculer): ?>
                                <select name="secenek_id" aria-label="<?= htmlspecialchars($urun['secenek_turu']) ?>" required>
                                    <option value=""><?= htmlspecialchars($urun['secenek_turu']) ?> seçin</option>
                                    <?php foreach ($tukenen_olculer as $s): ?><option value="<?= (int)$s['secenek_id'] ?>"><?= htmlspecialchars($s['ad']) ?></option><?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="hidden" name="secenek_id" value="0">
                            <?php endif; ?>
                            <input type="email" name="email" required maxlength="150" placeholder="E-posta adresiniz" autocomplete="email" value="<?= htmlspecialchars($haber_uye['email'] ?? '') ?>">
                            <button type="submit">Haber ver</button>
                        </div>
                        <div class="stok-haber-sonuc" id="stokHaberSonuc" role="status"></div>
                    </form>
                </div>
            <?php endif; ?>

            <?php if ($stokta && kisisel_acik($urun)): $k_sinir = kisisel_sinir($urun); $k_ucret = kisisel_ucret($urun); ?>
                <div class="kisisel" id="kisisel">
                    <label class="kisisel-ac">
                        <input type="checkbox" id="kisiselAc">
                        <span><i class="fas fa-pen-nib"></i> Kişiye özel yazı ekle</span>
                        <em><?= $k_ucret > 0 ? '+' . fiyat_yaz($k_ucret) : 'Ücretsiz' ?></em>
                    </label>
                    <div class="kisisel-alan" id="kisiselAlan" hidden>
                        <input type="text" id="kisiselYazi" maxlength="<?= $k_sinir ?>" placeholder="Örn: Elif, E.S. ya da 24.12.2026" autocomplete="off" aria-label="Kişiye özel yazı">
                        <div class="kisisel-alt"><span>En fazla <?= $k_sinir ?> karakter · <?= htmlspecialchars(KISISEL_IZINLI_ACIKLAMA) ?></span><span id="kisiselSayac">0/<?= $k_sinir ?></span></div>
                        <div class="kisisel-onizleme" id="kisiselOnizleme" hidden></div>
                        <div class="kisisel-uyari" id="kisiselUyari" role="alert" hidden></div>
                        <p class="kisisel-bilgi"><i class="fas fa-info-circle"></i> Kişiye özel hazırlanan ürünlerde cayma hakkı kullanılamaz.</p>
                    </div>
                </div>
            <?php endif; ?>

            <div class="satin-al">
                <div class="adet-secici">
                    <button type="button" onclick="adetDegis(-1)" aria-label="Azalt" <?= $stokta ? '' : 'disabled' ?>>−</button>
                    <input type="number" id="adet" value="1" min="1" max="<?= max(1, $maks) ?>" aria-label="Adet" <?= $stokta ? '' : 'disabled' ?>>
                    <button type="button" onclick="adetDegis(1)" aria-label="Artır" <?= $stokta ? '' : 'disabled' ?>>+</button>
                </div>
                <button class="btn-sepet" onclick="sepeteEkle(false)" <?= $stokta ? '' : 'disabled' ?>>
                    <i class="fas fa-shopping-bag" style="margin-right:8px"></i>Sepete Ekle
                </button>
                <button class="btn-hemen" onclick="sepeteEkle(true)" <?= $stokta ? '' : 'disabled' ?>>Hemen Al</button>
                <button type="button" class="fav-btn fav-btn-buyuk" data-fav="<?= (int)$urun['urun_id'] ?>" onclick="favoriDegistir(<?= (int)$urun['urun_id'] ?>)"
                        aria-pressed="false" aria-label="Favorilere ekle" title="Favorilere ekle"><i class="far fa-heart"></i></button>
            </div>

            <div class="guven">
                <div><i class="fas fa-truck"></i> <a href="siparis_takip.php" style="color:inherit">Sipariş takibi</a></div>
                <div><i class="fas fa-hand-holding-heart"></i> Kapıda ödeme</div>
            </div>
        </div>
    </div>

    <?php include 'urun_yorumlar.php'; ?>

    <?php if ($benzerler): ?>
        <section class="benzer<?= $oneri_seri ? ' seri-oneri' : '' ?>">
            <h2><?= htmlspecialchars($oneri_baslik) ?></h2>
            <p class="benzer-aciklama"><?= htmlspecialchars($oneri_aciklama) ?></p>
            <?php if ($oneri_seri && set_acik($set_ayar = set_ayarlari($db))): ?>
                <p class="set-bilgi"><i class="fas fa-gift"></i> Aynı seriden <strong>2 parçaya <?= set_yuzde_yaz($set_ayar['iki_yuzde']) ?></strong>, <strong>3 ve üzeri parçaya <?= set_yuzde_yaz($set_ayar['uc_yuzde']) ?></strong> set indirimi — sepette otomatik uygulanır.</p>
            <?php endif; ?>
            <div class="benzer-izgara">
                <?php foreach ($benzerler as $b): ?>
                    <a class="benzer-kart" href="urun.php?id=<?= (int)$b['urun_id'] ?>">
                        <div class="kutu">
                            <?php if (!empty($b['gorsel'])): ?>
                                <img src="uploads/<?= htmlspecialchars($b['gorsel']) ?>" alt="<?= htmlspecialchars($b['urun_adi']) ?>" loading="lazy">
                            <?php else: ?>
                                <i class="fas fa-gem" style="font-size:32px;color:var(--button-bg)"></i>
                            <?php endif; ?>
                        </div>
                        <small class="benzer-kat"><?= htmlspecialchars($b['kategori_adi'] ?? '') ?></small>
                        <h4><?= htmlspecialchars($b['urun_adi']) ?></h4>
                        <span><?= fiyat_html($b) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
    <section class="son-bakilan" id="sonBakilan" data-haric="<?= (int)$urun['urun_id'] ?>" hidden aria-labelledby="sonBakilanBaslik">
    <div class="son-bakilan-ust">
        <h2 id="sonBakilanBaslik">Son baktıklarınız</h2>
        <button type="button" id="sonBakilanTemizle">Listeyi temizle</button>
    </div>
    <div class="son-bakilan-serit" id="sonBakilanSerit"></div>
</section>
<?php endif; ?>
</main>

<?php include 'footer.php'; ?>
<script>
// Son baktıklarınız listesine ekle (yalnızca bu tarayıcıda tutulur)
<?php if ($urun): ?>sonBakilanEkle(<?= (int)$urun['urun_id'] ?>);<?php endif; ?>

// Stok gelince haber ver
document.getElementById('stokHaberForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.target, sonuc = document.getElementById('stokHaberSonuc'), btn = form.querySelector('button');
    const veri = new FormData(form);
    veri.append('csrf_token', <?= json_encode(csrf_token()) ?>);
    veri.append('urun_id', <?= (int)($urun['urun_id'] ?? 0) ?>);
    btn.disabled = true;
    try {
        const c = await (await fetch('stok_talep.php', { method: 'POST', body: veri, credentials: 'same-origin' })).json();
        sonuc.textContent = c.mesaj; sonuc.className = 'stok-haber-sonuc ' + (c.ok ? 'ok' : 'hata');
        if (c.ok) form.querySelector('.stok-haber-satir').hidden = true;
    } catch (err) {
        sonuc.textContent = 'Kaydedilemedi. Bağlantınızı kontrol edip tekrar deneyin.'; sonuc.className = 'stok-haber-sonuc hata';
    }
    btn.disabled = false;
});
</script>
<?php if ($donen): ?>
<script src="assets/donen.js?v=1"></script>
<script>
(() => {
    const kap = document.getElementById('urunDonen');
    let goruntu = null;
    const goster = gorunum => {
        const donen = gorunum === 'donen';
        kap.hidden = !donen;
        document.getElementById('urunGorsel').hidden = donen;
        const kucuk = document.getElementById('galeriKucuk'); if (kucuk) kucuk.hidden = donen;
        document.querySelectorAll('.donen-secici button').forEach(b => { const a = b.dataset.gorunum === gorunum; b.classList.toggle('aktif', a); b.setAttribute('aria-selected', a); });
        if (donen && !goruntu) goruntu = new Donen360(kap, JSON.parse(kap.dataset.ayar), { sigdir: 'cover' });
    };
    document.querySelectorAll('.donen-secici button').forEach(b => b.addEventListener('click', () => goster(b.dataset.gorunum)));
    goster('donen');
})();
</script>
<?php endif; ?>

<?php if ($urun): ?>
<script>
const URUN = <?= urun_sepet_json($urun) ?>;
const adetKutusu = document.getElementById('adet');

function adetDegis(fark) {
    const maks = Number(adetKutusu.max);
    adetKutusu.value = Math.min(maks, Math.max(1, (parseInt(adetKutusu.value, 10) || 1) + fark));
}
adetKutusu.addEventListener('change', () => adetDegis(0));

// Seçenek (ölçü) seçimi: seçenekli üründe sepete eklemeden önce zorunlu
const SECENEK_TURU = <?= json_encode($secenekler ? $urun['secenek_turu'] : null, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
let secili = null;
document.querySelectorAll('.secenek-cip').forEach(cip => cip.addEventListener('click', () => {
    secili = { id: Number(cip.dataset.id), ad: cip.dataset.ad, stok: Number(cip.dataset.stok) };
    document.querySelectorAll('.secenek-cip').forEach(c => {
        c.classList.toggle('secili', c === cip);
        c.setAttribute('aria-checked', c === cip ? 'true' : 'false');
    });
    document.getElementById('seciliSecenek').textContent = secili.ad;
    document.getElementById('secenekUyari').hidden = true;
    document.getElementById('secenekSec').classList.remove('eksik');
    adetKutusu.max = Math.max(1, Math.min(20, secili.stok));
    adetDegis(0);
    const bilgi = document.getElementById('stokBilgi');
    bilgi.innerHTML = secili.stok <= 3
        ? '<div class="stok-bilgi az"><i class="fas fa-fire"></i> Bu ölçüde son ' + secili.stok + ' adet!</div>'
        : '<div class="stok-bilgi var"><i class="fas fa-check-circle"></i> Bu ölçü stokta var</div>';
}));

function sepeteEkle(hemenAl) {
    if (SECENEK_TURU && !secili) {
        const kutu = document.getElementById('secenekSec');
        document.getElementById('secenekUyari').hidden = false;
        kutu.classList.remove('eksik'); void kutu.offsetWidth; kutu.classList.add('eksik');
        kutu.scrollIntoView({ block: 'center', behavior: 'smooth' });
        return;
    }
    let urun = secili
        ? { ...URUN, secenek: secili.id, secenek_adi: SECENEK_TURU + ': ' + secili.ad, stok: secili.stok }
        : URUN;
    if (KISISEL && document.getElementById('kisiselAc').checked) {
        const yazi = kisiselYaziAl();
        if (yazi === null) return;
        urun = { ...urun, yazi, ek: KISISEL.ucret };
    }
    addToCart(urun, parseInt(adetKutusu.value, 10) || 1);
    if (hemenAl) window.location.href = 'siparis.php';
}

// Kişiye özel yazı
const KISISEL = <?= json_encode($stokta ? kisisel_js($urun) : null) ?>;
const KISISEL_DESEN = /^[\p{L}\p{N} .&\-♥]+$/u;
function kisiselYaziAl() {
    const kutu = document.getElementById('kisiselYazi');
    const uyari = document.getElementById('kisiselUyari');
    const yazi = kutu.value.replace(/\s+/g, ' ').trim();
    let hata = '';
    if (!yazi) hata = 'Lütfen yazdırmak istediğiniz yazıyı girin ya da kutunun işaretini kaldırın.';
    else if (!KISISEL_DESEN.test(yazi)) hata = 'Yazıda yalnızca <?= KISISEL_IZINLI_ACIKLAMA ?> kullanılabilir.';
    else if ([...yazi].length > KISISEL.sinir) hata = 'Yazı en fazla ' + KISISEL.sinir + ' karakter olabilir.';
    uyari.textContent = hata;
    uyari.hidden = !hata;
    if (hata) { kutu.focus(); return null; }
    return yazi;
}
if (KISISEL) {
    const ac = document.getElementById('kisiselAc'), alan = document.getElementById('kisiselAlan');
    const kutu = document.getElementById('kisiselYazi'), onizleme = document.getElementById('kisiselOnizleme');
    ac.addEventListener('change', () => { alan.hidden = !ac.checked; if (ac.checked) kutu.focus(); });
    kutu.addEventListener('input', () => {
        document.getElementById('kisiselSayac').textContent = [...kutu.value].length + '/' + KISISEL.sinir;
        const y = kutu.value.trim();
        onizleme.textContent = y;
        onizleme.hidden = !y;
        document.getElementById('kisiselUyari').hidden = true;
    });
}

// Fotoğraf galerisi
const GALERI = <?= json_encode(array_map(fn($g) => 'uploads/' . $g, $galeri), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
let galeriSira = 0;
function galeriSec(i) {
    if (GALERI.length < 2) return;
    galeriSira = (i + GALERI.length) % GALERI.length;
    const ana = document.getElementById('anaGorsel');
    ana.src = GALERI[galeriSira];
    document.getElementById('urunGorsel').classList.remove('yakin');
    document.getElementById('galeriSayac').textContent = (galeriSira + 1) + ' / ' + GALERI.length;
    document.querySelectorAll('.galeri-kucuk button').forEach((b, j) => {
        b.classList.toggle('aktif', j === galeriSira);
        b.setAttribute('aria-selected', j === galeriSira ? 'true' : 'false');
    });
}
function galeriGit(fark) { galeriSec(galeriSira + fark); }
// Telefonda kaydırarak geçiş
(function () {
    const kutu = document.getElementById('urunGorsel');
    let baslangic = null;
    kutu.addEventListener('touchstart', e => { baslangic = e.touches[0].clientX; }, { passive: true });
    kutu.addEventListener('touchend', e => {
        if (baslangic === null || kutu.classList.contains('yakin')) return;
        const fark = e.changedTouches[0].clientX - baslangic;
        if (Math.abs(fark) > 40) galeriGit(fark < 0 ? 1 : -1);
        baslangic = null;
    });
})();
document.addEventListener('keydown', e => {
    if (GALERI.length < 2 || /INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) return;
    if (e.key === 'ArrowLeft') galeriGit(-1);
    if (e.key === 'ArrowRight') galeriGit(1);
});

// Görsele tıklayınca yakınlaştır
const gorselKutusu = document.getElementById('urunGorsel');
const gorsel = gorselKutusu.querySelector('img');
if (gorsel) {
    gorsel.addEventListener('click', () => gorselKutusu.classList.toggle('yakin'));
    gorselKutusu.addEventListener('mousemove', e => {
        if (!gorselKutusu.classList.contains('yakin')) return;
        const r = gorselKutusu.getBoundingClientRect();
        gorsel.style.transformOrigin = `${(e.clientX - r.left) / r.width * 100}% ${(e.clientY - r.top) / r.height * 100}%`;
    });
}
</script>
<?php endif; ?>

</body>
</html>
