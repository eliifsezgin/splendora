<?php
/**
 * Splendora — Admin: çerezsiz ziyaretçi istatistikleri (ziyaret_kaydi.php'nin topladığı günlük sayılar).
 *   istatistikler.php?gun=7|30|90
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'yardimci.php';

$gun_sayisi = in_array((int)($_GET['gun'] ?? 30), [7, 30, 90], true) ? (int)($_GET['gun'] ?? 30) : 30;
$bas = date('Y-m-d', strtotime('-' . ($gun_sayisi - 1) . ' days'));
$bugun = date('Y-m-d');

$toplam = function (string $tur) use ($db, $bas): int {
    $s = $db->prepare("SELECT COALESCE(SUM(adet), 0) FROM ziyaret_istatistik WHERE tur = ? AND gun >= ?");
    $s->execute([$tur, $bas]);
    return (int)$s->fetchColumn();
};
$enler = function (string $tur, int $sinir = 10) use ($db, $bas): array {
    $s = $db->prepare("SELECT anahtar, SUM(adet) AS adet FROM ziyaret_istatistik WHERE tur = ? AND gun >= ? GROUP BY anahtar ORDER BY adet DESC, anahtar LIMIT $sinir");
    $s->execute([$tur, $bas]);
    return $s->fetchAll(PDO::FETCH_KEY_PAIR);
};

$ziyaretci = $toplam('ziyaretci');
$goruntuleme = $toplam('goruntuleme');
$s = $db->prepare("SELECT COUNT(*), COALESCE(SUM(toplam_tutar), 0) FROM siparisler WHERE durum <> 'İptal' AND siparis_tarihi >= ?");
$s->execute([$bas . ' 00:00:00']);
[$siparis_sayisi, $ciro] = $s->fetch(PDO::FETCH_NUM);
$donusum = $ziyaretci ? $siparis_sayisi * 100 / $ziyaretci : 0;

// Günlük ziyaretçi (boş günler 0)
$gunluk = [];
for ($i = $gun_sayisi - 1; $i >= 0; $i--) $gunluk[date('Y-m-d', strtotime("-$i days"))] = ['z' => 0, 'g' => 0];
$s = $db->prepare("SELECT gun, tur, SUM(adet) FROM ziyaret_istatistik WHERE tur IN ('ziyaretci', 'goruntuleme') AND gun >= ? GROUP BY gun, tur");
$s->execute([$bas]);
foreach ($s->fetchAll(PDO::FETCH_NUM) as [$g, $t, $a]) if (isset($gunluk[$g])) $gunluk[$g][$t === 'ziyaretci' ? 'z' : 'g'] = (int)$a;
$en_yuksek = max(1, max(array_column($gunluk, 'z')));

// Ürünler: görüntülenme + aynı dönemde satılan adet
$urun_goruntu = $enler('urun', 10);
$urunler = [];
if ($urun_goruntu) {
    $idler = array_map('intval', array_keys($urun_goruntu));
    $yer = implode(',', array_fill(0, count($idler), '?'));
    $q = $db->prepare("SELECT u.urun_id, u.urun_adi, u.gorsel,
            (SELECT COALESCE(SUM(d.adet), 0) FROM siparis_detaylari d JOIN siparisler s ON s.siparis_id = d.siparis_id
             WHERE d.urun_id = u.urun_id AND s.durum <> 'İptal' AND s.siparis_tarihi >= ?) AS satilan
        FROM urunler u WHERE u.urun_id IN ($yer)");
    $q->execute(array_merge([$bas . ' 00:00:00'], $idler));
    $bilgi = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $bilgi[(int)$r['urun_id']] = $r;
    foreach ($urun_goruntu as $id => $adet) {
        if (isset($bilgi[(int)$id])) $urunler[] = $bilgi[(int)$id] + ['goruntu' => (int)$adet];
    }
}

const SAYFA_ADLARI = [
    'anasayfa' => 'Ana sayfa', 'koleksiyon' => 'Koleksiyon / arama', 'urun' => 'Ürün sayfaları', 'siparis' => 'Sepet / sipariş formu',
    'siparis_tamam' => 'Sipariş tamamlandı', 'hakkimizda' => 'Hakkımızda', 'iletisim' => 'İletişim', 'sss' => 'Sık sorulanlar',
    'siparis_takip' => 'Sipariş takibi', 'hediye_ceki' => 'Hediye çeki', 'olcu_rehberi' => 'Ölçü rehberi', 'yasal' => 'Yasal sayfalar',
    'uye_giris' => 'Üye girişi', 'hesap' => 'Hesabım', 'odeme' => 'Kartla ödeme', 'bulten' => 'E-bülten', 'iade_talep' => 'İade talebi',
];
$sayfalar = $enler('sayfa', 12);
$aramalar = $enler('arama', 10);
$bos_aramalar = $enler('arama_bos', 10);
$kaynaklar = $enler('kaynak', 8);
$cihaz = $enler('cihaz', 2);
$cihaz_toplam = max(1, array_sum($cihaz));
$sayi = fn($n) => number_format((float)$n, 0, ',', '.');
$tr_tarih = fn(string $g) => (int)substr($g, 8, 2) . ' ' . ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'][(int)substr($g, 5, 2) - 1];

function liste_kutusu(string $baslik, string $ikon, array $satirlar, string $bos, ?callable $ad = null, string $birim = ''): void
{
    $en = max(1, $satirlar ? max($satirlar) : 1);
    echo '<div class="kutu"><h3><i class="fas ' . $ikon . '"></i> ' . htmlspecialchars($baslik) . '</h3>';
    if (!$satirlar) { echo '<p class="bos-not">' . htmlspecialchars($bos) . '</p></div>'; return; }
    echo '<ul class="liste">';
    foreach ($satirlar as $k => $v) {
        $etiket = $ad ? $ad((string)$k) : (string)$k;
        echo '<li><span class="ad">' . htmlspecialchars($etiket) . '</span><span class="cubuk"><i style="width:' . round($v * 100 / $en, 1) . '%"></i></span><b>' . number_format((float)$v, 0, ',', '.') . $birim . '</b></li>';
    }
    echo '</ul></div>';
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | İstatistikler</title>
    <meta name="robots" content="noindex, nofollow">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .ust-arac { display: flex; align-items: center; gap: 8px; margin-bottom: 18px; flex-wrap: wrap; }
        .ust-arac a { padding: 8px 14px; border-radius: 10px; border: 1px solid var(--border); background: var(--white); color: #4a2f2c; text-decoration: none; font-size: 12px; font-weight: 600; }
        .ust-arac a.aktif { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .ust-arac .not { margin-left: auto; font-size: 11px; color: var(--muted); }
        .kartlar { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 18px; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 18px 20px; }
        .kart strong { display: block; font-family: 'Playfair Display', serif; font-size: 28px; font-weight: 400; color: #4a2f2c; }
        .kart small { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); }
        .kart span { display: block; font-size: 11px; color: var(--muted); margin-top: 4px; }
        .kutu { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 20px 22px; }
        .kutu h3 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 17px; margin: 0 0 14px; color: #4a2f2c; }
        .kutu h3 i { color: var(--rose-dark); font-size: 14px; margin-right: 4px; }
        .izgara { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 16px; }
        /* Günlük ziyaretçi grafiği: tek seri, tek renk; değerler üzerine gelince ve tabloda */
        .grafik { position: relative; height: 200px; display: flex; align-items: flex-end; gap: 2px; padding: 0 0 0 34px; border-bottom: 1px solid var(--border); }
        .grafik .izgara-cizgi { position: absolute; left: 34px; right: 0; border-top: 1px dashed #efe6e6; font-size: 10px; color: var(--muted); }
        .grafik .izgara-cizgi span { position: absolute; left: -34px; top: -7px; width: 28px; text-align: right; }
        .grafik .sutun { flex: 1; height: 100%; display: flex; align-items: flex-end; position: relative; cursor: default; min-width: 3px; }
        .grafik .sutun i { display: block; width: 100%; background: #b07d84; border-radius: 4px 4px 0 0; min-height: 0; transition: background .15s; }
        .grafik .sutun.bos i { background: transparent; }
        .grafik .sutun:hover i, .grafik .sutun:focus i { background: #4a2f2c; }
        .grafik .ipucu { display: none; position: absolute; bottom: calc(100% + 6px); left: 50%; transform: translateX(-50%); background: #4a2f2c; color: #fff; font-size: 11px; padding: 6px 9px; border-radius: 8px; white-space: nowrap; z-index: 2; pointer-events: none; }
        .grafik .sutun:hover .ipucu, .grafik .sutun:focus .ipucu { display: block; }
        .grafik .sutun .ipucu { bottom: auto; top: -38px; }
        .eksen { display: flex; justify-content: space-between; padding-left: 34px; font-size: 10px; color: var(--muted); margin-top: 6px; }
        details.tablo { margin-top: 10px; font-size: 12px; }
        details.tablo summary { cursor: pointer; color: var(--rose-dark); }
        details.tablo table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        details.tablo td, details.tablo th { padding: 5px 8px; border-bottom: 1px solid var(--border); text-align: left; }
        .liste { list-style: none; margin: 0; padding: 0; }
        .liste li { display: grid; grid-template-columns: minmax(0, 1.3fr) 1fr 52px; gap: 10px; align-items: center; padding: 7px 0; font-size: 13px; border-bottom: 1px solid #f6eeee; }
        .liste li:last-child { border-bottom: none; }
        .liste .ad { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .liste .cubuk { height: 8px; background: #f6eeee; border-radius: 4px; overflow: hidden; }
        .liste .cubuk i { display: block; height: 100%; background: #b07d84; border-radius: 4px; }
        .liste b { text-align: right; font-weight: 600; color: #4a2f2c; }
        .urun-satir { display: grid; grid-template-columns: 42px 1fr 80px 70px 70px; gap: 12px; align-items: center; padding: 8px 0; border-bottom: 1px solid #f6eeee; font-size: 13px; }
        .urun-satir img, .urun-satir .yer { width: 42px; height: 42px; border-radius: 10px; object-fit: cover; background: var(--pink); }
        .urun-satir.baslik { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); border-bottom: 1px solid var(--border); }
        .urun-satir .sag { text-align: right; }
        .bos-not { font-size: 13px; color: var(--muted); margin: 0; }
        .cihaz { display: flex; height: 14px; border-radius: 7px; overflow: hidden; gap: 2px; margin: 6px 0 10px; }
        .cihaz i:first-child { background: #b07d84; } .cihaz i:last-child { background: #e3cdd0; }
        .cihaz-etiket { display: flex; justify-content: space-between; font-size: 12px; }
        .cihaz-etiket span::before { content: ''; display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 6px; vertical-align: -1px; }
        .cihaz-etiket span:first-child::before { background: #b07d84; } .cihaz-etiket span:last-child::before { background: #e3cdd0; }
        .gizlilik { font-size: 11px; color: var(--muted); margin-top: 16px; line-height: 1.6; }
        @media (max-width: 900px) { .kartlar { grid-template-columns: 1fr 1fr; } .izgara { grid-template-columns: 1fr; } .urun-satir { grid-template-columns: 42px 1fr 60px 60px; } .urun-satir .gizle { display: none; } }
    </style>
</head>
<body>
<?php $aktif_admin = 'istatistik'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">İstatistikler</h1></div>
    <div class="content">
        <div class="ust-arac">
            <?php foreach ([7 => 'Son 7 gün', 30 => 'Son 30 gün', 90 => 'Son 90 gün'] as $g => $ad): ?>
                <a href="istatistikler.php?gun=<?= $g ?>" class="<?= $gun_sayisi === $g ? 'aktif' : '' ?>"><?= $ad ?></a>
            <?php endforeach; ?>
            <span class="not"><i class="fas fa-user-shield"></i> Çerez yok · IP saklanmaz · sizin ziyaretleriniz sayılmaz</span>
        </div>

        <div class="kartlar">
            <div class="kart"><small>Tekil ziyaretçi</small><strong><?= $sayi($ziyaretci) ?></strong><span>günlük tekil toplamı</span></div>
            <div class="kart"><small>Sayfa görüntüleme</small><strong><?= $sayi($goruntuleme) ?></strong><span><?= $ziyaretci ? number_format($goruntuleme / $ziyaretci, 1, ',', '') : '0' ?> sayfa / ziyaretçi</span></div>
            <div class="kart"><small>Sipariş</small><strong><?= $sayi($siparis_sayisi) ?></strong><span><?= fiyat_yaz($ciro) ?> (iptaller hariç)</span></div>
            <div class="kart"><small>Dönüşüm oranı</small><strong>%<?= number_format($donusum, $donusum < 10 ? 1 : 0, ',', '') ?></strong><span>sipariş / ziyaretçi</span></div>
        </div>

        <div class="kutu">
            <h3><i class="fas fa-chart-bar"></i> Günlük tekil ziyaretçi</h3>
            <?php if (!$ziyaretci): ?>
                <p class="bos-not">Henüz ziyaret kaydı yok. Site yayına girip ziyaretçi geldikçe burası dolacak.</p>
            <?php else: ?>
                <?php $adim = max(1, (int)ceil($en_yuksek / 4)); $ust = $adim * 4; ?>
                <div class="grafik" role="img" aria-label="Son <?= $gun_sayisi ?> günün günlük tekil ziyaretçi sayıları; değerler aşağıdaki tabloda">
                    <?php for ($c = 1; $c <= 4; $c++): ?><div class="izgara-cizgi" style="bottom:<?= $c * 25 ?>%"><span><?= $sayi($adim * $c) ?></span></div><?php endfor; ?>
                    <?php foreach ($gunluk as $g => $v): ?>
                        <div class="sutun <?= $v['z'] ? '' : 'bos' ?>" tabindex="0"><i style="height:<?= round($v['z'] * 100 / $ust, 1) ?>%"></i><span class="ipucu"><?= $tr_tarih($g) ?> · <?= $sayi($v['z']) ?> ziyaretçi · <?= $sayi($v['g']) ?> görüntüleme</span></div>
                    <?php endforeach; ?>
                </div>
                <div class="eksen"><span><?= $tr_tarih($bas) ?></span><span><?= $tr_tarih(array_keys($gunluk)[(int)floor($gun_sayisi / 2)]) ?></span><span>Bugün</span></div>
                <details class="tablo"><summary>Tablo olarak göster</summary>
                    <table><thead><tr><th>Gün</th><th>Tekil ziyaretçi</th><th>Görüntüleme</th></tr></thead><tbody>
                    <?php foreach (array_reverse($gunluk, true) as $g => $v): ?><tr><td><?= date('d.m.Y', strtotime($g)) ?></td><td><?= $sayi($v['z']) ?></td><td><?= $sayi($v['g']) ?></td></tr><?php endforeach; ?>
                    </tbody></table>
                </details>
            <?php endif; ?>
        </div>

        <div class="kutu" style="margin-top:16px">
            <h3><i class="fas fa-gem"></i> En çok bakılan ürünler</h3>
            <?php if (!$urunler): ?>
                <p class="bos-not">Bu dönemde ürün sayfası görüntülenmedi.</p>
            <?php else: ?>
                <div class="urun-satir baslik"><span></span><span>Ürün</span><span class="sag">Görüntülenme</span><span class="sag">Satılan</span><span class="sag gizle">Oran</span></div>
                <?php foreach ($urunler as $u): ?>
                    <div class="urun-satir">
                        <?php if ($u['gorsel']): ?><img src="uploads/<?= htmlspecialchars($u['gorsel']) ?>" alt=""><?php else: ?><span class="yer"></span><?php endif; ?>
                        <a href="urun_ekle.php?id=<?= (int)$u['urun_id'] ?>" style="color:inherit;text-decoration:none"><?= htmlspecialchars($u['urun_adi']) ?></a>
                        <span class="sag"><?= $sayi($u['goruntu']) ?></span>
                        <span class="sag"><?= $sayi($u['satilan']) ?></span>
                        <span class="sag gizle" title="Satılan adet / görüntülenme">%<?= number_format($u['satilan'] * 100 / max(1, $u['goruntu']), 1, ',', '') ?></span>
                    </div>
                <?php endforeach; ?>
                <p class="gizlilik" style="margin-top:10px">Çok bakılıp az satılan ürünlerde fiyatı, fotoğrafları ya da açıklamayı gözden geçirmek iyi bir başlangıçtır.</p>
            <?php endif; ?>
        </div>

        <div class="izgara">
            <?php liste_kutusu('Sonuçsuz aramalar', 'fa-search-minus', $bos_aramalar, 'Bu dönemde sonuçsuz arama yok.'); ?>
            <?php liste_kutusu('En çok arananlar', 'fa-search', $aramalar, 'Bu dönemde arama yapılmadı.'); ?>
            <?php liste_kutusu('En çok ziyaret edilen sayfalar', 'fa-file-alt', $sayfalar, 'Henüz kayıt yok.', fn($k) => SAYFA_ADLARI[$k] ?? $k); ?>
            <?php liste_kutusu('Ziyaretçiler nereden geldi?', 'fa-route', $kaynaklar, 'Henüz kayıt yok.', fn($k) => $k === '' ? 'Doğrudan / yer imi' : $k); ?>
        </div>

        <?php if (array_sum($cihaz)): $mobil = round(($cihaz['mobil'] ?? 0) * 100 / $cihaz_toplam); ?>
        <div class="kutu" style="margin-top:16px;max-width:520px">
            <h3><i class="fas fa-mobile-alt"></i> Cihaz</h3>
            <div class="cihaz" role="img" aria-label="Mobil yüzde <?= $mobil ?>, bilgisayar yüzde <?= 100 - $mobil ?>"><i style="width:<?= $mobil ?>%"></i><i style="width:<?= 100 - $mobil ?>%"></i></div>
            <div class="cihaz-etiket"><span>Mobil %<?= $mobil ?></span><span>Bilgisayar %<?= 100 - $mobil ?></span></div>
        </div>
        <?php endif; ?>

        <p class="gizlilik">Bu istatistikler çerez kullanmadan toplanır: IP adresi ve kişisel bilgi saklanmaz; aynı gün içindeki tekrar ziyaretler, her gün değişen tek yönlü bir özetle ayıklanır ve bu özetler ertesi gün silinir.
            Arama motoru botları ve panel oturumunuz sayılmaz. Bu yüzden çerez izni gerekmez.</p>
    </div>
</div>
</body>
</html>
