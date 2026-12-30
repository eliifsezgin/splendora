<?php
/**
 * Splendora — Admin: Özet (girişten sonra açılan ilk sayfa)
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'yardimci.php';

/** Tek bir değer döndüren sorgu (COUNT, SUM…) */
$tek = function (string $sql, array $p = []) use ($db) {
    $s = $db->prepare($sql);
    $s->execute($p);
    return $s->fetchColumn();
};

$ay_basi  = date('Y-m-01 00:00:00');
$bugun    = date('Y-m-d 00:00:00');

// İptal edilen siparişler satışa sayılmaz
$toplam_satis   = (float)$tek("SELECT COALESCE(SUM(toplam_tutar), 0) FROM siparisler WHERE durum <> 'İptal'");
$ay_satis       = (float)$tek("SELECT COALESCE(SUM(toplam_tutar), 0) FROM siparisler WHERE durum <> 'İptal' AND siparis_tarihi >= ?", [$ay_basi]);
$ay_siparis     = (int)$tek("SELECT COUNT(*) FROM siparisler WHERE durum <> 'İptal' AND siparis_tarihi >= ?", [$ay_basi]);
$bugun_siparis  = (int)$tek("SELECT COUNT(*) FROM siparisler WHERE siparis_tarihi >= ?", [$bugun]);
$bekleyen       = (int)$tek("SELECT COUNT(*) FROM siparisler WHERE durum IN ('Yeni', 'Hazırlanıyor')");
$yeni           = (int)$tek("SELECT COUNT(*) FROM siparisler WHERE durum = 'Yeni'");
$urun_sayisi    = (int)$tek("SELECT COUNT(*) FROM urunler");
$tukenen        = (int)$tek("SELECT COUNT(*) FROM urunler WHERE stok <= 0");
$ortalama_sepet = $ay_siparis ? $ay_satis / $ay_siparis : 0;

$son_siparisler = $db->query("
    SELECT s.siparis_id, s.siparis_tarihi, s.toplam_tutar, s.durum, m.ad, m.soyad
    FROM siparisler s JOIN musteriler m ON s.musteri_id = m.musteri_id
    ORDER BY s.siparis_id DESC LIMIT 6
")->fetchAll(PDO::FETCH_ASSOC);

$cok_satanlar = $db->query("
    SELECT u.urun_id, u.urun_adi, u.gorsel, SUM(d.adet) AS adet, SUM(d.adet * d.birim_fiyat) AS ciro
    FROM siparis_detaylari d
    JOIN siparisler s ON d.siparis_id = s.siparis_id
    JOIN urunler u ON d.urun_id = u.urun_id
    WHERE s.durum <> 'İptal'
    GROUP BY u.urun_id, u.urun_adi, u.gorsel
    ORDER BY adet DESC, ciro DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

require_once 'stok_uyari.php';
$stok_uyarilari = stok_uyarilari($db);
$az_stok = array_slice($stok_uyarilari, 0, 8);

$okunmamis = 0;
try {
    $okunmamis = (int)$db->query("SELECT COUNT(*) FROM mesajlar WHERE okundu = 0")->fetchColumn();
} catch (PDOException $e) { /* mesajlar tablosu henüz yok */ }

$durum_sinif = ['Yeni' => 'yeni', 'Hazırlanıyor' => 'hazir', 'Kargoda' => 'kargo', 'Teslim Edildi' => 'teslim', 'İptal' => 'iptal'];
$ad = explode('@', $_SESSION['admin_email'] ?? '')[0];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Özet</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .karsilama { margin-bottom: 22px; }
        .karsilama h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 22px; }
        .karsilama p { font-size: 13px; color: var(--muted); margin-top: 4px; }

        .kpi-izgara { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 22px; }
        .kpi {
            background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 20px 22px;
            text-decoration: none; color: inherit; display: block; transition: box-shadow .2s, transform .2s;
        }
        a.kpi:hover { box-shadow: 0 8px 24px rgba(201,162,168,.15); transform: translateY(-2px); }
        .kpi-etiket { font-size: 10px; letter-spacing: 2px; text-transform: uppercase; color: var(--muted); display: flex; align-items: center; gap: 8px; }
        .kpi-etiket i { color: var(--rose-dark); font-size: 13px; }
        .kpi-deger { font-size: 26px; font-weight: 600; margin: 10px 0 4px; letter-spacing: -.5px; }
        .kpi-alt { font-size: 11px; color: var(--muted); }
        .kpi-alt.uyari { color: #c27a5a; font-weight: 500; }

        .izgara-2 { display: grid; grid-template-columns: 1.4fr 1fr; gap: 16px; margin-bottom: 16px; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; overflow: hidden; }
        .kart-baslik {
            display: flex; justify-content: space-between; align-items: center; padding: 16px 22px;
            border-bottom: 1px solid var(--border);
        }
        .kart-baslik h3 { font-size: 11px; letter-spacing: 2px; text-transform: uppercase; color: var(--rose-dark); font-weight: 600; }
        .kart-baslik a { font-size: 11px; color: var(--muted); text-decoration: none; }
        .kart-baslik a:hover { color: var(--rose-dark); }

        table { width: 100%; border-collapse: collapse; }
        td { padding: 12px 22px; font-size: 13px; border-bottom: 1px solid var(--border); }
        tr:last-child td { border-bottom: none; }
        td.sag { text-align: right; white-space: nowrap; }
        td small { display: block; font-size: 10px; color: var(--muted); }
        td a { color: inherit; text-decoration: none; }
        td a:hover { color: var(--rose-dark); }

        .rozet { display: inline-block; font-size: 10px; font-weight: 600; padding: 3px 9px; border-radius: 6px; text-transform: uppercase; }
        .rozet.yeni   { background: #fff6e0; color: #a07b10; }
        .rozet.hazir  { background: #eef2ff; color: #5a67b0; }
        .rozet.kargo  { background: #e8f3fb; color: #3d7fa8; }
        .rozet.teslim { background: #e8f5ee; color: #3f8a62; }
        .rozet.iptal  { background: #fef2f2; color: #b54848; }

        .liste-satir { display: flex; align-items: center; gap: 12px; padding: 11px 22px; border-bottom: 1px solid var(--border); font-size: 13px; }
        .liste-satir:last-child { border-bottom: none; }
        .liste-satir img, .liste-satir .yer { width: 38px; height: 38px; border-radius: 9px; object-fit: cover; background: var(--pink); flex-shrink: 0; }
        .liste-satir .ad { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .liste-satir .sira { width: 18px; color: var(--muted); font-size: 11px; }
        .stok-rozet { font-size: 11px; font-weight: 600; padding: 3px 10px; border-radius: 6px; white-space: nowrap; }
        .stok-rozet.sifir { background: #fef2f2; color: #b54848; }
        .stok-rozet.az    { background: #fff6e0; color: #a07b10; }
        .stok-detay { display: block; font-size: 11px; color: var(--muted); margin-top: 2px; white-space: normal; }
        .stok-devam { display: block; text-align: center; font-size: 12px; color: var(--rose-dark); text-decoration: none; padding-top: 12px; }
        .duzenle-link { font-size: 11px; color: var(--rose-dark); text-decoration: none; margin-left: 6px; }

        .bos { padding: 30px 22px; text-align: center; font-size: 13px; color: var(--muted); }

        @media (max-width: 1100px) {
            .kpi-izgara { grid-template-columns: repeat(2, 1fr); }
            .izgara-2 { grid-template-columns: 1fr; }
        }
        @media (max-width: 900px) {
            .sidebar { display: none; }
            .main { margin-left: 0; }
        }
    </style>
</head>
<body>

<?php $aktif_admin = 'ozet'; include 'admin_menu.php'; ?>

<div class="main">
    <div class="topbar">
        <h1 class="topbar-title">Özet</h1>
        <a href="anasayfa.php" class="stat-pill"><i class="fas fa-arrow-left" style="margin-right:6px;font-size:9px"></i>Siteye Dön</a>
    </div>

    <div class="content">
        <div class="karsilama">
            <h2>Hoş geldin<?= $ad !== '' ? ', ' . htmlspecialchars(mb_convert_case($ad, MB_CASE_TITLE)) : '' ?></h2>
            <p>
                Bugün <?= $bugun_siparis ?> sipariş geldi<?= $yeni ? " · <strong>$yeni yeni sipariş</strong> seni bekliyor" : '' ?><?= $okunmamis ? " · $okunmamis okunmamış mesaj" : '' ?>.
            </p>
        </div>

        <div class="kpi-izgara">
            <a class="kpi" href="satis_raporu.php?donem=bu_ay">
                <div class="kpi-etiket"><i class="fas fa-coins"></i> Bu ay satış</div>
                <div class="kpi-deger"><?= fiyat_yaz($ay_satis) ?></div>
                <div class="kpi-alt"><?= $ay_siparis ?> sipariş · ort. sepet <?= fiyat_yaz($ortalama_sepet) ?></div>
            </a>
            <a class="kpi" href="satis_raporu.php?donem=bu_yil">
                <div class="kpi-etiket"><i class="fas fa-chart-line"></i> Toplam satış</div>
                <div class="kpi-deger"><?= fiyat_yaz($toplam_satis) ?></div>
                <div class="kpi-alt">İptal edilenler hariç · rapor için tıklayın</div>
            </a>
            <a class="kpi" href="siparisler.php?durum=Yeni">
                <div class="kpi-etiket"><i class="fas fa-hourglass-half"></i> Bekleyen sipariş</div>
                <div class="kpi-deger"><?= $bekleyen ?></div>
                <div class="kpi-alt <?= $yeni ? 'uyari' : '' ?>"><?= $yeni ?> yeni · <?= $bekleyen - $yeni ?> hazırlanıyor</div>
            </a>
            <a class="kpi" href="urun_listele.php">
                <div class="kpi-etiket"><i class="fas fa-gem"></i> Ürünler</div>
                <div class="kpi-deger"><?= $urun_sayisi ?></div>
                <div class="kpi-alt <?= $tukenen ? 'uyari' : '' ?>"><?= $tukenen ? "$tukenen ürün tükendi" : 'Tükenen ürün yok' ?></div>
            </a>
        </div>

        <div class="izgara-2">
            <div class="kart">
                <div class="kart-baslik">
                    <h3>Son Siparişler</h3>
                    <a href="siparisler.php">Tümü →</a>
                </div>
                <?php if (!$son_siparisler): ?>
                    <div class="bos">Henüz sipariş yok.</div>
                <?php else: ?>
                    <table>
                        <?php foreach ($son_siparisler as $s): ?>
                            <tr>
                                <td><a href="siparisler.php#siparis-<?= (int)$s['siparis_id'] ?>">#<?= (int)$s['siparis_id'] ?></a></td>
                                <td><?= htmlspecialchars($s['ad'] . ' ' . $s['soyad']) ?><small><?= date('d.m.Y H:i', strtotime($s['siparis_tarihi'])) ?></small></td>
                                <td><span class="rozet <?= $durum_sinif[$s['durum']] ?? 'yeni' ?>"><?= htmlspecialchars($s['durum']) ?></span></td>
                                <td class="sag"><?= fiyat_yaz($s['toplam_tutar']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </div>

            <div class="kart">
                <div class="kart-baslik"><h3>En Çok Satanlar</h3></div>
                <?php if (!$cok_satanlar): ?>
                    <div class="bos">Satış oldukça burada görünecek.</div>
                <?php else: ?>
                    <?php foreach ($cok_satanlar as $i => $u): ?>
                        <div class="liste-satir">
                            <span class="sira"><?= $i + 1 ?></span>
                            <?php if ($u['gorsel']): ?><img src="uploads/<?= htmlspecialchars($u['gorsel']) ?>" alt=""><?php else: ?><span class="yer"></span><?php endif; ?>
                            <span class="ad"><?= htmlspecialchars($u['urun_adi']) ?></span>
                            <span style="color:var(--muted);font-size:11px"><?= (int)$u['adet'] ?> adet</span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="kart">
            <div class="kart-baslik">
                <h3>Stok Uyarıları</h3>
                <a href="urun_listele.php?stok=az">Tümünü gör →</a>
            </div>
            <?php if (!$az_stok): ?>
                <div class="bos">Tüm ürünlerin stoğu yeterli (<?= AZ_STOK_SINIRI ?> adetten fazla).</div>
            <?php else: ?>
                <?php foreach ($az_stok as $u): $seviye = stok_uyari_seviyesi($u); ?>
                    <div class="liste-satir">
                        <?php if ($u['gorsel']): ?><img src="uploads/<?= htmlspecialchars($u['gorsel']) ?>" alt=""><?php else: ?><span class="yer"></span><?php endif; ?>
                        <span class="ad"><?= htmlspecialchars($u['urun_adi']) ?>
                            <?php if ($u['eksikler'] && $seviye > 0): ?><small class="stok-detay"><?= htmlspecialchars(stok_uyari_metni($u)) ?></small><?php endif; ?>
                        </span>
                        <span class="stok-rozet <?= $seviye === 2 ? 'az' : 'sifir' ?>">
                            <?= $seviye === 0 ? 'Tükendi' : ($u['eksikler'] ? ($seviye === 1 ? 'Ölçü tükendi' : 'Ölçü azalıyor') : 'Son ' . (int)$u['stok'] . ' adet') ?>
                        </span>
                        <a class="duzenle-link" href="urun_ekle.php?id=<?= (int)$u['urun_id'] ?>">Stok ekle</a>
                    </div>
                <?php endforeach; ?>
                <?php if (count($stok_uyarilari) > count($az_stok)): ?>
                    <a class="stok-devam" href="urun_listele.php?stok=az">ve <?= count($stok_uyarilari) - count($az_stok) ?> ürün daha →</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

</body>
</html>
