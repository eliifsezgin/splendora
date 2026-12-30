<?php
/**
 * Splendora — Koleksiyon: tüm ürünler, filtre (kategori, fiyat, indirim, arama), sıralama, sayfalama.
 * Filtreler adres çubuğunda (GET) tutulur; bağlantı paylaşılabilir.
 */
require_once 'guvenlik.php';   // oturum (üst menüdeki hesap simgesi için)
include 'baglan.php';
require_once 'yardimci.php';
include 'seo.php';

const SAYFA_BASI = 12;
const SIRALAMALAR = [
    'yeni'         => 'En yeniler',
    'cok_satan'    => 'Çok satanlar',
    'fiyat_artan'  => 'Fiyat: düşükten yükseğe',
    'fiyat_azalan' => 'Fiyat: yüksekten düşüğe',
    'ad'           => 'Ada göre (A-Z)',
];

$kategoriler = $db->query("
    SELECT k.kategori_id, k.kategori_adi, COUNT(u.urun_id) AS adet
    FROM kategoriler k LEFT JOIN urunler u ON u.kategori_id = k.kategori_id AND u.stok > 0
    GROUP BY k.kategori_id, k.kategori_adi ORDER BY k.kategori_id
")->fetchAll(PDO::FETCH_ASSOC);
$kategori_adlari = array_column($kategoriler, 'kategori_adi', 'kategori_id');

// ── Gelen filtreler (geçersiz değerler yok sayılır) ──
$f = [
    'q'       => mb_substr(trim($_GET['q'] ?? ''), 0, 60),
    'kat'     => isset($kategori_adlari[(int)($_GET['kat'] ?? 0)]) ? (int)$_GET['kat'] : 0,
    'min'     => filter_var($_GET['min'] ?? '', FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0]]),
    'max'     => filter_var($_GET['max'] ?? '', FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0]]),
    'indirim' => !empty($_GET['indirim']),
    'sirala'  => isset(SIRALAMALAR[$_GET['sirala'] ?? '']) ? $_GET['sirala'] : 'yeni',
];
if ($f['min'] !== false && $f['max'] !== false && $f['min'] > $f['max']) {
    [$f['min'], $f['max']] = [$f['max'], $f['min']];   // ters girildiyse düzelt
}
$sayfa = max(1, (int)($_GET['sayfa'] ?? 1));

// ── Sorgu ──
$kosul = ['u.stok > 0'];
$p = [];
if ($f['q'] !== '') {
    $kosul[] = '(u.urun_adi LIKE ? OR u.aciklama LIKE ? OR k.kategori_adi LIKE ?)';
    $ara = '%' . addcslashes($f['q'], '%_\\') . '%';
    array_push($p, $ara, $ara, $ara);
}
if ($f['kat'])             { $kosul[] = 'u.kategori_id = ?';             $p[] = $f['kat']; }
if ($f['min'] !== false)   { $kosul[] = SATIS_FIYATI_SQL . ' >= CAST(? AS DECIMAL(12,2))';      $p[] = $f['min']; }
if ($f['max'] !== false)   { $kosul[] = SATIS_FIYATI_SQL . ' <= CAST(? AS DECIMAL(12,2))';      $p[] = $f['max']; }
if ($f['indirim'])         { $kosul[] = 'u.indirimli_fiyat > 0 AND u.indirimli_fiyat < u.fiyat'; }
$where = 'WHERE ' . implode(' AND ', $kosul);

$siralama = [
    'yeni'         => 'u.urun_id DESC',
    'cok_satan'    => 'satilan DESC, u.urun_id DESC',
    'fiyat_artan'  => 'satis_fiyati ASC, u.urun_id DESC',
    'fiyat_azalan' => 'satis_fiyati DESC, u.urun_id DESC',
    'ad'           => 'u.urun_adi ASC',
][$f['sirala']];

$say = $db->prepare("SELECT COUNT(*) FROM urunler u LEFT JOIN kategoriler k ON u.kategori_id = k.kategori_id $where");
$say->execute($p);
$toplam = (int)$say->fetchColumn();
$sayfa_sayisi = max(1, (int)ceil($toplam / SAYFA_BASI));
$sayfa = min($sayfa, $sayfa_sayisi);

$sorgu = $db->prepare("
    SELECT u.*, k.kategori_adi, " . SATIS_FIYATI_SQL . " AS satis_fiyati,
           (SELECT COALESCE(SUM(d.adet), 0) FROM siparis_detaylari d WHERE d.urun_id = u.urun_id) AS satilan
    FROM urunler u LEFT JOIN kategoriler k ON u.kategori_id = k.kategori_id
    $where ORDER BY $siralama
    LIMIT " . SAYFA_BASI . " OFFSET " . (($sayfa - 1) * SAYFA_BASI));
$sorgu->execute($p);
$urunler = $sorgu->fetchAll(PDO::FETCH_ASSOC);

// Fiyat kutularına ipucu: satıştaki en düşük / en yüksek fiyat
$aralik = $db->query("SELECT MIN(" . SATIS_FIYATI_SQL . "), MAX(" . SATIS_FIYATI_SQL . ") FROM urunler u WHERE u.stok > 0")->fetch(PDO::FETCH_NUM);
$indirimli_sayi = (int)$db->query("SELECT COUNT(*) FROM urunler u WHERE u.stok > 0 AND u.indirimli_fiyat > 0 AND u.indirimli_fiyat < u.fiyat")->fetchColumn();

/** Geçerli filtrelerle, verilen değişiklikleri uygulayarak koleksiyon adresi üretir */
function adres(array $f, array $degisiklik = []): string
{
    $q = array_merge([
        'q'       => $f['q'],
        'kat'     => $f['kat'] ?: '',
        'min'     => $f['min'] === false ? '' : $f['min'],
        'max'     => $f['max'] === false ? '' : $f['max'],
        'indirim' => $f['indirim'] ? 1 : '',
        'sirala'  => $f['sirala'] === 'yeni' ? '' : $f['sirala'],
    ], $degisiklik);
    $q = array_filter($q, fn($v) => $v !== '' && $v !== null && $v !== false);
    return 'koleksiyon.php' . ($q ? '?' . http_build_query($q) : '');
}

// Etkin filtre etiketleri (tıklayınca o filtre kalkar)
$etiketler = [];
if ($f['q'] !== '')      $etiketler[] = ['“' . $f['q'] . '”', adres($f, ['q' => ''])];
if ($f['kat'])           $etiketler[] = [$kategori_adlari[$f['kat']], adres($f, ['kat' => ''])];
if ($f['min'] !== false) $etiketler[] = ['En az ' . fiyat_yaz($f['min']), adres($f, ['min' => ''])];
if ($f['max'] !== false) $etiketler[] = ['En çok ' . fiyat_yaz($f['max']), adres($f, ['max' => ''])];
if ($f['indirim'])       $etiketler[] = ['İndirimdekiler', adres($f, ['indirim' => ''])];

$baslik = $f['kat'] ? $kategori_adlari[$f['kat']] : ($f['indirim'] ? 'İndirimdekiler' : 'Koleksiyon');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title><?= htmlspecialchars($baslik) ?> | Splendora</title>
    <?php
    // Yalnızca kategori / indirim sayfaları dizine girsin; arama, fiyat, sıralama ve sayfa varyasyonları girmesin
    $seo_yol = 'koleksiyon.php' . ($f['kat'] ? '?kat=' . $f['kat'] : ($f['indirim'] ? '?indirim=1' : ''));
    $seo_aciklama = $f['kat']
        ? 'Splendora ' . mb_strtolower($kategori_adlari[$f['kat']]) . ' modelleri: el yapımı, zarif ve özgün tasarımlar.'
        : ($f['indirim'] ? 'Splendora’da indirimdeki el yapımı takılar.' : 'Splendora koleksiyonu: el yapımı yüzük, küpe, kolye ve bileklikler.');
    $seo_noindex = $f['q'] !== '' || $f['min'] !== false || $f['max'] !== false || $f['sirala'] !== 'yeni' || $sayfa > 1 || ($f['kat'] && $f['indirim']);
    ?>
    <?= seo_etiketleri(['baslik' => $baslik . ' | Splendora', 'aciklama' => $seo_aciklama, 'yol' => $seo_yol, 'noindex' => $seo_noindex]) ?>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/magaza.css">
    <style>
        .kol-ust { padding: 46px 4% 10px; text-align: center; }
        .kol-ust .bolum-ust { display: block; font-size: 10px; font-weight: 500; letter-spacing: 4px; text-transform: uppercase; color: var(--altin-koyu); margin-bottom: 10px; }
        .kol-ust h1 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 36px; color: #4a3c3e; margin: 0; }
        .kol-ust p { font-family: 'Cormorant Garamond', serif; font-size: 18px; color: #7a6060; margin: 10px 0 0; }

        .kol-duzen { display: grid; grid-template-columns: 250px 1fr; gap: 36px; padding: 30px 4% 70px; align-items: start; }

        /* Filtre paneli */
        .filtre-panel { position: sticky; top: calc(var(--header-height) + 20px); }
        .filtre-ac { display: none; }
        .filtre-blok { padding: 0 0 22px; margin-bottom: 22px; border-bottom: 1px solid var(--border-color); }
        .filtre-blok h3 { font-size: 10px; font-weight: 600; letter-spacing: 2.5px; text-transform: uppercase; color: #888; margin: 0 0 14px; }
        .kat-liste { list-style: none; margin: 0; padding: 0; }
        .kat-liste a {
            display: flex; justify-content: space-between; padding: 8px 12px; margin: 0 -12px; border-radius: 10px;
            font-size: 13px; color: #555; text-decoration: none;
        }
        .kat-liste a:hover { background: var(--accent-pink); }
        .kat-liste a.secili { background: var(--main-pink); color: var(--logo-color); font-weight: 500; }
        .kat-liste small { color: #bbb; }
        .fiyat-alan { display: flex; align-items: center; gap: 8px; }
        .fiyat-alan input {
            width: 100%; min-width: 0; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 10px;
            font-family: inherit; font-size: 13px; outline: none;
        }
        .fiyat-alan input:focus { border-color: var(--logo-color); }
        .onay { display: flex; align-items: center; gap: 10px; font-size: 13px; color: #555; cursor: pointer; }
        .onay input { accent-color: var(--logo-color); width: 16px; height: 16px; }
        .onay small { color: #bbb; }
        .filtre-btn {
            width: 100%; padding: 12px; border: none; border-radius: 12px; cursor: pointer;
            background: #4a3c3e; color: #fff; font-family: inherit; font-size: 11px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase;
        }
        .filtre-btn:hover { background: var(--logo-color); }
        .temizle { display: block; text-align: center; margin-top: 12px; font-size: 12px; color: #999; }

        /* Sonuç üst çubuğu */
        .sonuc-ust { display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap; margin-bottom: 18px; }
        .sonuc-sayi { font-size: 13px; color: #888; }
        .sonuc-sayi strong { color: #4a3c3e; font-weight: 500; }
        .sirala { display: flex; align-items: center; gap: 10px; font-size: 12px; color: #888; }
        .sirala select {
            padding: 10px 36px 10px 14px; border: 1px solid var(--border-color); border-radius: 50px; background: #fff;
            font-family: inherit; font-size: 12px; color: #555; cursor: pointer; outline: none;
        }
        .etiketler { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 22px; }
        .etiket {
            display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px; border-radius: 50px;
            background: var(--main-pink); color: #8a6a70; font-size: 12px; text-decoration: none;
        }
        .etiket:hover { background: var(--button-bg); }
        .etiket i { font-size: 10px; }

        .bos-sonuc { text-align: center; padding: 70px 20px; border: 1px dashed var(--border-color); border-radius: 24px; color: #999; }
        .bos-sonuc i { font-size: 34px; color: var(--button-bg); display: block; margin-bottom: 14px; }
        .bos-sonuc a { color: var(--logo-color); }

        .sayfalama { display: flex; justify-content: center; gap: 8px; margin-top: 40px; }
        .sayfalama a, .sayfalama span {
            min-width: 40px; height: 40px; padding: 0 12px; border-radius: 50px; display: inline-flex; align-items: center; justify-content: center;
            border: 1px solid var(--border-color); font-size: 13px; color: #555; text-decoration: none;
        }
        .sayfalama a:hover { border-color: var(--logo-color); color: var(--logo-color); }
        .sayfalama .aktif { background: #4a3c3e; border-color: #4a3c3e; color: #fff; }

        .prod-grid { grid-template-columns: repeat(3, 1fr); }

        @media (max-width: 1100px) { .prod-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 900px) {
            .kol-duzen { grid-template-columns: 1fr; gap: 10px; }
            .filtre-panel { position: static; }
            .filtre-ac {
                display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; padding: 13px;
                border: 1px solid var(--border-color); border-radius: 14px; background: #fff; cursor: pointer;
                font-family: inherit; font-size: 11px; font-weight: 500; letter-spacing: 2px; text-transform: uppercase; color: #555;
            }
            .filtre-govde { display: none; padding: 22px 18px 4px; margin-top: 10px; border: 1px solid var(--border-color); border-radius: 18px; }
            .filtre-panel.acik .filtre-govde { display: block; }
            footer { flex-direction: column; gap: 25px; text-align: center; }
            .footer-left { align-items: center; }
        }
        @media (max-width: 576px) {
            .kol-ust h1 { font-size: 28px; }
            .sonuc-ust { flex-direction: column; align-items: stretch; }
            .sirala select { width: 100%; }
            .footer-nav { flex-direction: column; gap: 14px; }
        }
    </style>
</head>
<body>

<?php $aktif_sayfa = 'koleksiyonlar'; $istatistik_ek = ($f['q'] !== '' && $sayfa === 1) ? ['arama' => $f['q'], 'sonuc' => $toplam] : []; include 'header.php'; ?>

<div class="kol-ust">
    <span class="bolum-ust">Splendora</span>
    <h1><?= htmlspecialchars($baslik) ?></h1>
    <?php if ($f['indirim']): ?><p>Sezon sonu indirimindeki parçalar</p><?php endif; ?>
</div>

<div class="kol-duzen">
    <aside class="filtre-panel" id="filtrePanel">
        <button type="button" class="filtre-ac" id="filtreAc" aria-expanded="false" aria-controls="filtreGovde">
            <i class="fas fa-sliders-h"></i> Filtrele<?= $etiketler ? ' (' . count($etiketler) . ')' : '' ?>
        </button>
        <form class="filtre-govde" id="filtreGovde" method="GET" action="koleksiyon.php">
            <?php if ($f['sirala'] !== 'yeni'): ?><input type="hidden" name="sirala" value="<?= htmlspecialchars($f['sirala']) ?>"><?php endif; ?>

            <div class="filtre-blok">
                <h3>Ara</h3>
                <div class="fiyat-alan">
                    <input type="search" name="q" value="<?= htmlspecialchars($f['q']) ?>" placeholder="Ürün adı..." maxlength="60" aria-label="Ürün ara">
                </div>
            </div>

            <div class="filtre-blok">
                <h3>Kategori</h3>
                <ul class="kat-liste">
                    <li><a href="<?= htmlspecialchars(adres($f, ['kat' => '', 'sayfa' => ''])) ?>" class="<?= $f['kat'] ? '' : 'secili' ?>">Tümü <small><?= array_sum(array_column($kategoriler, 'adet')) ?></small></a></li>
                    <?php foreach ($kategoriler as $k): ?>
                        <li><a href="<?= htmlspecialchars(adres($f, ['kat' => $k['kategori_id']])) ?>" class="<?= $f['kat'] === (int)$k['kategori_id'] ? 'secili' : '' ?>">
                            <?= htmlspecialchars($k['kategori_adi']) ?> <small><?= (int)$k['adet'] ?></small>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($f['kat']): ?><input type="hidden" name="kat" value="<?= $f['kat'] ?>"><?php endif; ?>
            </div>

            <div class="filtre-blok">
                <h3>Fiyat (₺)</h3>
                <div class="fiyat-alan">
                    <input type="number" name="min" min="0" step="1" inputmode="numeric" aria-label="En düşük fiyat"
                           value="<?= $f['min'] === false ? '' : htmlspecialchars((string)$f['min']) ?>"
                           placeholder="<?= $aralik[0] !== null ? floor($aralik[0]) : 'En az' ?>">
                    <span>–</span>
                    <input type="number" name="max" min="0" step="1" inputmode="numeric" aria-label="En yüksek fiyat"
                           value="<?= $f['max'] === false ? '' : htmlspecialchars((string)$f['max']) ?>"
                           placeholder="<?= $aralik[1] !== null ? ceil($aralik[1]) : 'En çok' ?>">
                </div>
            </div>

            <div class="filtre-blok">
                <label class="onay">
                    <input type="checkbox" name="indirim" value="1" <?= $f['indirim'] ? 'checked' : '' ?>>
                    Sadece indirimdekiler <small>(<?= $indirimli_sayi ?>)</small>
                </label>
            </div>

            <button type="submit" class="filtre-btn">Uygula</button>
            <?php if ($etiketler): ?><a href="koleksiyon.php" class="temizle">Filtreleri temizle</a><?php endif; ?>
        </form>
    </aside>

    <main>
        <div class="sonuc-ust">
            <div class="sonuc-sayi"><strong><?= $toplam ?></strong> ürün</div>
            <form class="sirala" method="GET" action="koleksiyon.php">
                <?php foreach (['q', 'kat', 'min', 'max'] as $ad): if ($f[$ad] !== '' && $f[$ad] !== false && $f[$ad] !== 0): ?>
                    <input type="hidden" name="<?= $ad ?>" value="<?= htmlspecialchars((string)$f[$ad]) ?>">
                <?php endif; endforeach; ?>
                <?php if ($f['indirim']): ?><input type="hidden" name="indirim" value="1"><?php endif; ?>
                <label for="sirala">Sırala</label>
                <select name="sirala" id="sirala" onchange="this.form.submit()">
                    <?php foreach (SIRALAMALAR as $deger => $ad): ?>
                        <option value="<?= $deger ?>" <?= $f['sirala'] === $deger ? 'selected' : '' ?>><?= $ad ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit">Sırala</button></noscript>
            </form>
        </div>

        <?php if ($etiketler): ?>
            <div class="etiketler">
                <?php foreach ($etiketler as [$ad, $link]): ?>
                    <a class="etiket" href="<?= htmlspecialchars($link) ?>" title="Bu filtreyi kaldır"><?= htmlspecialchars($ad) ?> <i class="fas fa-times"></i></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!$urunler): ?>
            <div class="bos-sonuc">
                <i class="fas fa-gem"></i>
                Bu filtrelere uyan ürün bulunamadı.<br>
                <a href="koleksiyon.php">Tüm koleksiyonu gör</a>
            </div>
        <?php else: ?>
            <div class="prod-grid">
                <?php foreach ($urunler as $u): include 'urun_karti.php'; endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($sayfa_sayisi > 1): ?>
            <nav class="sayfalama" aria-label="Sayfalar">
                <?php if ($sayfa > 1): ?><a href="<?= htmlspecialchars(adres($f, ['sayfa' => $sayfa - 1])) ?>" aria-label="Önceki sayfa"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
                <?php for ($i = 1; $i <= $sayfa_sayisi; $i++): ?>
                    <?php if ($i === $sayfa): ?><span class="aktif" aria-current="page"><?= $i ?></span>
                    <?php else: ?><a href="<?= htmlspecialchars(adres($f, ['sayfa' => $i])) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
                <?php if ($sayfa < $sayfa_sayisi): ?><a href="<?= htmlspecialchars(adres($f, ['sayfa' => $sayfa + 1])) ?>" aria-label="Sonraki sayfa"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </main>
</div>

<?php include 'footer.php'; ?>

<script>
document.getElementById('filtreAc').addEventListener('click', function () {
    const panel = document.getElementById('filtrePanel');
    const acik = panel.classList.toggle('acik');
    this.setAttribute('aria-expanded', acik ? 'true' : 'false');
});
</script>
</body>
</html>
