<?php
/**
 * Splendora — Admin: Sipariş Yönetimi
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'secenek.php';
require_once 'kargo.php';
require_once 'siparis_islem.php';   // siparis_durumu_degistir()
require_once 'odeme_ayar.php';
require_once 'adres_fatura.php';
odeme_suresi_dolanlari_iptal($db);

const DURUMLAR = ['Yeni', 'Hazırlanıyor', 'Kargoda', 'Teslim Edildi', 'İptal'];

$filtre = in_array($_GET['durum'] ?? '', DURUMLAR, true) ? $_GET['durum'] : '';
$eposta_filtre = filter_var($_GET['eposta'] ?? '', FILTER_VALIDATE_EMAIL) ? mb_strtolower($_GET['eposta']) : '';   // Müşteriler sayfasından

// Durum güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $id    = (int)($_POST['id'] ?? 0);
    $durum = $_POST['durum'] ?? '';
    $sonuc = '';
    if ($id > 0 && ($_POST['islem'] ?? '') === 'ic_not') {
        // Yalnızca yöneticinin gördüğü not (müşteriye, fişe ve e-postalara yansımaz)
        $not = trim(str_replace("\r\n", "\n", mb_substr((string)($_POST['ic_not'] ?? ''), 0, 2000)));
        $db->prepare("UPDATE siparisler SET ic_not = ? WHERE siparis_id = ?")->execute([$not !== '' ? $not : null, $id]);
        $sonuc = $not !== '' ? 'not_kaydedildi' : 'not_silindi';
    } elseif ($id > 0 && ($_POST['islem'] ?? '') === 'kargo') {
        // Kargo bilgisi: firma + takip no (boş bırakılırsa bilgi silinir); istenirse durum "Kargoda" yapılır
        $firma = (string)($_POST['kargo_firmasi'] ?? '');
        $ham_no = trim((string)($_POST['kargo_takip_no'] ?? ''));
        $no = $ham_no === '' ? '' : kargo_no_temizle($ham_no);
        $link = kargo_link_temizle((string)($_POST['kargo_link'] ?? ''));
        if ($no === '') {
            $db->prepare("UPDATE siparisler SET kargo_firmasi = NULL, kargo_takip_no = NULL, kargo_link = NULL, kargo_tarihi = NULL WHERE siparis_id = ?")->execute([$id]);
            $sonuc = 'kargo_silindi';
        } elseif ($no === null || !array_key_exists($firma, KARGO_FIRMALARI) || $link === null) {
            $sonuc = $no === null ? 'kargo_no_hata' : ($link === null ? 'kargo_link_hata' : 'kargo_firma_hata');
        } else {
            $db->prepare("UPDATE siparisler SET kargo_firmasi = ?, kargo_takip_no = ?, kargo_link = ?, kargo_tarihi = COALESCE(kargo_tarihi, ?) WHERE siparis_id = ?")
               ->execute([$firma, $no, $link !== '' ? $link : null, date('Y-m-d H:i:s'), $id]);
            $sonuc = 'kargo_kaydedildi';
            if (($_POST['kargoda_yap'] ?? '') === '1') {
                $d = $db->prepare("SELECT durum FROM siparisler WHERE siparis_id = ?");
                $d->execute([$id]);
                if (in_array($d->fetchColumn(), ['Yeni', 'Hazırlanıyor'], true)) {
                    $sonuc = siparis_durumu_degistir($db, $id, 'Kargoda') ?: 'kargo_kargoda';
                }
            }
        }
    } elseif ($id > 0 && in_array($durum, DURUMLAR, true)) {
        $sonuc = siparis_durumu_degistir($db, $id, $durum);
        if ($sonuc === '' && $durum === 'Kargoda') {
            $k = $db->prepare("SELECT kargo_takip_no FROM siparisler WHERE siparis_id = ?");
            $k->execute([$id]);
            if (!$k->fetchColumn()) $sonuc = 'kargo_no_yok';
        }
    }
    $geri_filtre = in_array($_POST['filtre'] ?? '', DURUMLAR, true) ? $_POST['filtre'] : '';
    $parametre = array_filter(['durum' => $geri_filtre, 'sonuc' => $sonuc]);
    header('Location: siparisler.php' . ($parametre ? '?' . http_build_query($parametre) : '') . "#siparis-$id");
    exit;
}


// Durumlara göre sipariş sayıları
$sayilar = array_fill_keys(DURUMLAR, 0);
foreach ($db->query("SELECT durum, COUNT(*) AS adet FROM siparisler GROUP BY durum") as $r) {
    $sayilar[$r['durum']] = (int)$r['adet'];
}
$toplam_siparis = array_sum($sayilar);

// Siparişler
$sql = "SELECT s.*, m.ad, m.soyad, m.email, m.telefon, m.adres, m.il, m.ilce
        FROM siparisler s
        JOIN musteriler m ON s.musteri_id = m.musteri_id";
$parametreler = [];
$kosullar = [];
if ($filtre !== '') {
    $kosullar[] = "s.durum = ?";
    $parametreler[] = $filtre;
}
if ($eposta_filtre !== '') {
    $kosullar[] = "LOWER(m.email) = ?";
    $parametreler[] = $eposta_filtre;
}
if ($kosullar) $sql .= ' WHERE ' . implode(' AND ', $kosullar);
$sql .= " ORDER BY s.siparis_id DESC";
$sorgu = $db->prepare($sql);
$sorgu->execute($parametreler);
$siparisler = $sorgu->fetchAll(PDO::FETCH_ASSOC);

// Siparişlerin ürünleri — tek sorguda
$kalemler = [];
if ($siparisler) {
    $idler = array_column($siparisler, 'siparis_id');
    $yer   = implode(',', array_fill(0, count($idler), '?'));
    $d = $db->prepare("SELECT d.*, u.urun_adi, u.gorsel
                       FROM siparis_detaylari d
                       LEFT JOIN urunler u ON d.urun_id = u.urun_id
                       WHERE d.siparis_id IN ($yer)");
    $d->execute($idler);
    foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $k) {
        $kalemler[$k['siparis_id']][] = $k;
    }
}

function tl($tutar): string
{
    return number_format((float)$tutar, 2, ',', '.') . ' ₺';
}

function durum_sinifi(string $durum): string
{
    return [
        'Yeni'          => 'yeni',
        'Hazırlanıyor'  => 'hazir',
        'Kargoda'       => 'kargo',
        'Teslim Edildi' => 'teslim',
        'İptal'         => 'iptal',
    ][$durum] ?? 'yeni';
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Siparişler</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,600;1,400&family=Poppins:wght@300;400;500;600&display=swap');

        :root {
            --pink:      #fdf1f3;
            --rose:      #e8c4c7;
            --rose-dark: #c9a2a8;
            --border:    #ecdede;
            --text:      #2e2222;
            --muted:     #999;
            --bg:        #faf8f8;
            --white:     #ffffff;
            --danger:    #e07070;
            --success:   #7abf9a;
            --warn:      #d4a840;
            --sidebar-w: 220px;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body { font-family: 'Poppins', sans-serif; background: var(--bg); color: var(--text); display: flex; min-height: 100vh; }

        /* ── SIDEBAR ── */
        .sidebar {
            width: var(--sidebar-w); background: var(--white); border-right: 1px solid var(--border);
            display: flex; flex-direction: column; position: fixed; top: 0; left: 0; bottom: 0; z-index: 100;
        }
        .sidebar-logo { padding: 28px 24px 22px; border-bottom: 1px solid var(--border); }
        .sidebar-logo span {
            font-family: 'Playfair Display', serif; font-size: 20px; letter-spacing: 5px;
            color: var(--rose-dark); text-transform: uppercase;
        }
        .sidebar-logo small { display: block; font-size: 10px; letter-spacing: 2px; color: var(--muted); margin-top: 3px; text-transform: uppercase; }
        .sidebar-nav { flex: 1; padding: 20px 0; }
        .nav-item {
            display: flex; align-items: center; gap: 12px; padding: 13px 24px; font-size: 12px; font-weight: 500;
            letter-spacing: 1px; text-transform: uppercase; color: var(--muted); text-decoration: none;
            border-left: 3px solid transparent; transition: all .2s;
        }
        .nav-item i { font-size: 15px; width: 18px; }
        .nav-item.active { color: var(--rose-dark); background: var(--pink); border-left-color: var(--rose-dark); font-weight: 600; }
        .nav-item:hover:not(.active) { color: var(--rose-dark); background: var(--pink); }
        .sidebar-footer { padding: 20px 24px; border-top: 1px solid var(--border); }
        .logout-btn { display: flex; align-items: center; gap: 10px; font-size: 11px; letter-spacing: 1px; color: var(--muted); text-decoration: none; text-transform: uppercase; }
        .logout-btn:hover { color: var(--danger); }

        /* ── MAIN ── */
        .main { margin-left: var(--sidebar-w); flex: 1; min-width: 0; }
        .topbar {
            background: var(--white); border-bottom: 1px solid var(--border); padding: 0 32px; height: 70px;
            display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 50;
        }
        .topbar-title { font-family: 'Playfair Display', serif; font-size: 20px; font-weight: 400; }
        .stat-pill {
            background: var(--pink); color: var(--rose-dark); font-size: 11px; font-weight: 600; letter-spacing: 1px;
            padding: 6px 14px; border-radius: 20px; border: 1px solid var(--border); text-decoration: none;
        }
        .content { padding: 28px 32px; }

        .bildirim { padding: 12px 16px; border-radius: 12px; font-size: 13px; margin-bottom: 16px; }
        .bildirim.ok   { background: #e8f5ee; color: #3f8a62; border: 1px solid #c3dece; }
        .bildirim.hata { background: #fef2f2; color: #b54848; border: 1px solid #f5c5c5; }
        .filtreler { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 22px; }
        .filtre {
            font-size: 11px; font-weight: 500; letter-spacing: 1px; text-transform: uppercase; padding: 7px 14px;
            border-radius: 20px; border: 1px solid var(--border); background: var(--white); color: var(--muted); text-decoration: none;
        }
        .filtre.active, .filtre:hover { background: var(--pink); color: var(--rose-dark); border-color: var(--rose); }
        .filtre b { margin-left: 4px; }

        .aktar {
            display: flex; flex-wrap: wrap; align-items: center; gap: 10px; background: var(--white); border: 1px solid var(--border);
            border-radius: 14px; padding: 12px 16px; margin-bottom: 20px; font-size: 12px;
        }
        .aktar-baslik { font-weight: 500; margin-right: auto; color: var(--text); }
        .aktar-baslik i { color: var(--rose-dark); margin-right: 4px; }
        .aktar label { display: flex; align-items: center; gap: 6px; color: var(--muted); font-size: 11px; }
        .aktar input[type=date] { font-family: inherit; font-size: 12px; padding: 6px 8px; border: 1px solid var(--border); border-radius: 8px; color: var(--text); }
        .aktar button {
            font-family: inherit; font-size: 11px; font-weight: 500; padding: 8px 14px; border-radius: 9px; cursor: pointer;
            border: 1px solid #1f7a4d; background: #1f7a4d; color: #fff; display: inline-flex; gap: 6px; align-items: center;
        }
        .aktar button:hover { filter: brightness(1.08); }
        .aktar button.ikincil { background: var(--white); color: var(--text); border-color: var(--border); }
        .aktar button.ikincil:hover { border-color: var(--rose-dark); color: var(--rose-dark); }
        .yazdir-btn {
            display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 9px;
            border: 1px solid var(--border); color: var(--muted); text-decoration: none; font-size: 12px;
        }
        .yazdir-btn:hover { border-color: var(--rose-dark); color: var(--rose-dark); background: var(--pink); }

        .siparis { background: var(--white); border: 1px solid var(--border); border-radius: 18px; margin-bottom: 14px; overflow: hidden; scroll-margin-top: 90px; }
        .not-form textarea { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 13px; background: #fffdf6; resize: vertical; }
        .not-form button { margin-top: 6px; padding: 7px 12px; border-radius: 8px; border: 1px solid var(--border); background: var(--white); font-family: inherit; font-size: 11px; font-weight: 600; cursor: pointer; color: #4a2f2c; }
        .uye-etiket.not-etiket { background: #fdf3d8; color: #8a6a14; }
        .siparis-ust { display: grid; grid-template-columns: 90px 1.4fr 1fr 110px 220px; gap: 16px; align-items: center; padding: 18px 22px; }
        .siparis-no { font-family: 'Playfair Display', serif; font-size: 18px; color: var(--rose-dark); }
        .siparis-no small { display: block; font-family: 'Poppins', sans-serif; font-size: 10px; color: var(--muted); }
        .musteri strong { font-size: 14px; font-weight: 500; display: block; }
        .musteri span, .odeme-bilgi { font-size: 11px; color: var(--muted); }
        .tutar { font-weight: 600; font-size: 14px; text-align: right; }

        .kargo-ozet { font-size: 11px; color: #2f7a55; }
        .odeme-rozet { font-size: 11px; font-weight: 500; }
        .odeme-rozet.ok { color: #2f7a55; }
        .odeme-rozet.bekliyor { color: #a07b10; }
        .kargo-ozet.eksik { color: #a07b10; }
        .kargo-form { display: grid; gap: 6px; margin-bottom: 4px; }
        .kargo-form select, .kargo-form input[type=text], .kargo-form input[type=url] { font-family: inherit; font-size: 12px; padding: 8px 10px; border-radius: 10px; border: 1px solid var(--border); background: #fff; }
        .kargo-form label { font-size: 12px; display: flex; gap: 6px; align-items: center; }
        .kargo-form button { justify-self: start; font-family: inherit; font-size: 11px; padding: 8px 14px; border-radius: 10px; border: none; background: #4a2f2c; color: #fff; cursor: pointer; font-weight: 600; }
        .kargo-form small { font-size: 11px; color: var(--muted); }
        .bildirim.uyari { background: #fff6e0; color: #8a6a14; }
        .durum-form { display: flex; gap: 6px; align-items: center; justify-content: flex-end; }
        .durum-form select {
            font-family: inherit; font-size: 12px; padding: 7px 10px; border-radius: 10px;
            border: 1px solid var(--border); background: var(--bg); color: var(--text);
        }
        .durum-form button {
            font-family: inherit; font-size: 11px; padding: 7px 12px; border-radius: 10px; border: none;
            background: var(--rose); color: #555; cursor: pointer; font-weight: 600;
        }
        .durum-form button:hover { background: #ddb0b4; }

        .rozet { display: inline-block; font-size: 10px; font-weight: 600; letter-spacing: .5px; padding: 3px 9px; border-radius: 6px; text-transform: uppercase; }
        .rozet.yeni   { background: #fff6e0; color: #a07b10; }
        .rozet.hazir  { background: #eef2ff; color: #5a67b0; }
        .rozet.kargo  { background: #e8f3fb; color: #3d7fa8; }
        .rozet.teslim { background: #e8f5ee; color: #3f8a62; }
        .rozet.iptal  { background: #fef2f2; color: #b54848; }

        details { border-top: 1px solid var(--border); }
        summary { padding: 12px 22px; font-size: 12px; color: var(--muted); cursor: pointer; list-style: none; }
        summary::-webkit-details-marker { display: none; }
        summary::before { content: '\25B8'; margin-right: 8px; display: inline-block; transition: transform .2s; }
        details[open] summary::before { transform: rotate(90deg); }
        .detay { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; padding: 4px 22px 20px; }
        .detay h4 { font-size: 10px; letter-spacing: 2px; text-transform: uppercase; color: var(--rose-dark); margin-bottom: 8px; }
        .detay p { font-size: 13px; line-height: 1.6; white-space: pre-line; }
        .kalem { display: flex; align-items: center; gap: 10px; font-size: 13px; padding: 6px 0; border-bottom: 1px dashed var(--border); }
        .kalem img, .kalem .yer { width: 36px; height: 36px; border-radius: 8px; object-fit: cover; background: var(--pink); flex-shrink: 0; }
        .kalem span:last-child { margin-left: auto; white-space: nowrap; }
        .yazi-etiket { font-family: 'Playfair Display', serif; font-style: italic; font-size: 11.5px; background: #f6efe6; color: #7a5a3a; }
        .yazi-etiket i { font-size: 9px; margin-right: 2px; }
        .secenek-etiket { background: #fdf1f3; color: #a0646c; border-radius: 6px; padding: 1px 7px; font-size: 11px; white-space: nowrap; }

        .bos { text-align: center; padding: 60px 20px; color: var(--muted); background: var(--white); border: 1px solid var(--border); border-radius: 18px; }
        .bos i { font-size: 32px; color: var(--rose); margin-bottom: 12px; display: block; }

        @media (max-width: 1100px) {
            .siparis-ust { grid-template-columns: 80px 1fr 110px; }
            .odeme-bilgi { display: none; }
            .durum-form { grid-column: 1 / -1; justify-content: flex-start; }
        }
        @media (max-width: 900px) {
            .sidebar { display: none; }
            .main { margin-left: 0; }
            .detay { grid-template-columns: 1fr; }
        }
        .hediye-etiket { background: #fbecee !important; color: #b0606c !important; }
        .uye-etiket { display: inline-flex; align-items: center; gap: 4px; margin-left: 6px; padding: 2px 8px; border-radius: 10px; background: #e8f5ee; color: #2f7a55; font-size: 9px; font-weight: 600; letter-spacing: 1px; text-transform: uppercase; vertical-align: middle; }
    </style>
</head>
<body>

<?php $aktif_admin = 'siparisler'; include 'admin_menu.php'; ?>

<div class="main">
    <div class="topbar">
        <h1 class="topbar-title">Siparişler</h1>
        <a href="anasayfa.php" class="stat-pill"><i class="fas fa-arrow-left" style="margin-right:6px;font-size:9px"></i>Siteye Dön</a>
    </div>

    <div class="content">
        <?php
        $sonuc_mesajlari = [
            'stok_iade'     => ['ok',   'Sipariş iptal edildi; ürünler stoğa geri eklendi.'],
            'stok_dusuldu'  => ['ok',   'İptal geri alındı; ürünler stoktan yeniden düşüldü.'],
            'stok_yetersiz' => ['hata', 'İptal geri alınamadı: siparişteki bazı ürünler için stok yetersiz. Önce stok ekleyin.'],
            'kart_iade'     => ['hata', 'Sipariş iptal edildi ve ürünler stoğa geri eklendi. Bu sipariş kartla ödenmişti: para iadesini iyzico panelinden (İşlemler → İade) yapmayı unutmayın.'],
            'cek_yetersiz'  => ['hata', 'İptal geri alınamadı: siparişte kullanılan hediye çekinin bakiyesi artık yetmiyor.'],
            'hata'          => ['hata', 'Durum değiştirilemedi. Lütfen tekrar deneyin.'],
            'kargo_kaydedildi' => ['ok', 'Kargo bilgisi kaydedildi; müşteri sipariş takibinde görebilir.'],
            'not_kaydedildi'   => ['ok', 'İç not kaydedildi (müşteri görmez).'],
            'not_silindi'      => ['ok', 'İç not silindi.'],
            'kargo_kargoda'    => ['ok', 'Kargo bilgisi kaydedildi ve sipariş “Kargoda” olarak işaretlendi.'],
            'kargo_silindi'    => ['ok', 'Kargo bilgisi kaldırıldı.'],
            'kargo_no_hata'    => ['hata', 'Takip numarası geçersiz: yalnızca harf, rakam ve tire (4–60 karakter).'],
            'kargo_link_hata'  => ['hata', 'Takip bağlantısı https:// ile başlayan geçerli bir adres olmalı.'],
            'kargo_firma_hata' => ['hata', 'Bir kargo firması seçin.'],
            'kargo_no_yok'     => ['uyari', 'Sipariş “Kargoda” yapıldı. Müşterinin takip edebilmesi için ayrıntılardan kargo takip numarasını ekleyin.'],
        ];
        if (isset($sonuc_mesajlari[$_GET['sonuc'] ?? ''])):
            [$tip, $metin] = $sonuc_mesajlari[$_GET['sonuc']];
        ?>
            <div class="bildirim <?= $tip ?>"><?= htmlspecialchars($metin) ?></div>
        <?php endif; ?>

        <?php if ($eposta_filtre !== ''): ?><p style="margin:0 0 14px;font-size:13px"><i class="fas fa-user"></i> Yalnızca <strong><?= htmlspecialchars($eposta_filtre) ?></strong> adresinin siparişleri gösteriliyor · <a href="siparisler.php" style="color:var(--rose-dark)">Tümünü göster</a></p><?php endif; ?>
        <div class="filtreler">
            <a href="siparisler.php" class="filtre <?= $filtre === '' ? 'active' : '' ?>">Hepsi <b><?= $toplam_siparis ?></b></a>
            <?php foreach (DURUMLAR as $d): ?>
                <a href="siparisler.php?durum=<?= urlencode($d) ?>" class="filtre <?= $filtre === $d ? 'active' : '' ?>">
                    <?= htmlspecialchars($d) ?> <b><?= $sayilar[$d] ?></b>
                </a>
            <?php endforeach; ?>
        </div>

        <form class="aktar" method="GET" action="siparis_disa_aktar.php" target="_blank">
            <?php if ($filtre !== ''): ?><input type="hidden" name="durum" value="<?= htmlspecialchars($filtre) ?>"><?php endif; ?>
            <span class="aktar-baslik"><i class="fas fa-file-export"></i> <?= $filtre === '' ? 'Tüm siparişler' : htmlspecialchars($filtre) . ' siparişler' ?></span>
            <label>Başlangıç <input type="date" name="baslangic"></label>
            <label>Bitiş <input type="date" name="bitis"></label>
            <button type="submit"><i class="fas fa-file-excel"></i> Excel'e aktar</button>
            <button type="submit" formaction="siparis_yazdir.php" class="ikincil"><i class="fas fa-print"></i> Toplu yazdır</button>
        </form>

        <?php if (!$siparisler): ?>
            <div class="bos">
                <i class="fas fa-receipt"></i>
                <?= $filtre === '' ? 'Henüz sipariş yok.' : 'Bu durumda sipariş yok.' ?>
            </div>
        <?php endif; ?>

        <?php foreach ($siparisler as $s): ?>
            <div class="siparis" id="siparis-<?= (int)$s['siparis_id'] ?>">
                <div class="siparis-ust">
                    <div class="siparis-no">
                        #<?= (int)$s['siparis_id'] ?>
                        <small><?= date('d.m.Y H:i', strtotime($s['siparis_tarihi'])) ?></small>
                    </div>
                    <div class="musteri">
                        <strong><?= htmlspecialchars($s['ad'] . ' ' . $s['soyad']) ?></strong><?php if (!empty($s['uye_id'])): ?> <span class="uye-etiket" title="Üye hesabıyla verildi"><i class="fas fa-user-check"></i> Üye</span><?php endif; ?><?php if (!empty($s['hediye_paketi'])): ?> <span class="uye-etiket hediye-etiket" title="Hediye paketi istendi"><i class="fas fa-gift"></i> Hediye</span><?php endif; ?><?php if (!empty($s['ic_not'])): ?> <span class="uye-etiket not-etiket" title="<?= htmlspecialchars(mb_strimwidth($s['ic_not'], 0, 160, '…')) ?>"><i class="fas fa-sticky-note"></i> Not</span><?php endif; ?>
                        <span><?= htmlspecialchars($s['telefon']) ?> · <?= htmlspecialchars($s['email']) ?></span>
                    </div>
                    <div class="odeme-bilgi">
                        <span class="rozet <?= durum_sinifi($s['durum']) ?>"><?= htmlspecialchars($s['durum']) ?></span><br>
                        <?= htmlspecialchars($s['odeme_yontemi']) ?>
                        <?php if (($s['odeme_durumu'] ?? 'Yok') === 'Ödendi'): ?><br><small class="odeme-rozet ok"><i class="fas fa-check-circle"></i> Kartla ödendi</small>
                        <?php elseif (($s['odeme_durumu'] ?? 'Yok') === 'Bekliyor' && $s['durum'] !== 'İptal'): ?><br><small class="odeme-rozet bekliyor"><i class="fas fa-hourglass-half"></i> Ödeme bekleniyor — hazırlamayın</small><?php endif; ?>
                        <?php if (!empty($s['kargo_takip_no'])): ?><br><small class="kargo-ozet"><i class="fas fa-truck"></i> <?= htmlspecialchars($s['kargo_firmasi']) ?> · <?= htmlspecialchars($s['kargo_takip_no']) ?></small>
                        <?php elseif ($s['durum'] === 'Kargoda'): ?><br><small class="kargo-ozet eksik"><i class="fas fa-exclamation-circle"></i> Takip no eksik</small><?php endif; ?>
                    </div>
                    <div class="tutar"><?= tl($s['toplam_tutar']) ?></div>
                    <form method="POST" class="durum-form">
                        <?= csrf_input() ?>
                        <input type="hidden" name="id" value="<?= (int)$s['siparis_id'] ?>">
                        <input type="hidden" name="filtre" value="<?= htmlspecialchars($filtre) ?>">
                        <select name="durum" aria-label="Sipariş durumu">
                            <?php foreach (DURUMLAR as $d): ?>
                                <option value="<?= htmlspecialchars($d) ?>" <?= $s['durum'] === $d ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit">Kaydet</button>
                        <a href="siparis_yazdir.php?id=<?= (int)$s['siparis_id'] ?>" target="_blank" class="yazdir-btn" title="Sipariş fişini yazdır" aria-label="Sipariş #<?= (int)$s['siparis_id'] ?> fişini yazdır"><i class="fas fa-print"></i></a>
                    </form>
                </div>

                <details>
                    <summary><?= count($kalemler[$s['siparis_id']] ?? []) ?> ürün · Detayları göster</summary>
                    <div class="detay">
                        <div>
                            <h4>Ürünler</h4>
                            <?php foreach ($kalemler[$s['siparis_id']] ?? [] as $k): ?>
                                <div class="kalem">
                                    <?php if (!empty($k['gorsel'])): ?>
                                        <img src="uploads/<?= htmlspecialchars($k['gorsel']) ?>" alt="">
                                    <?php else: ?>
                                        <span class="yer"></span>
                                    <?php endif; ?>
                                    <span><?= htmlspecialchars($k['urun_adi'] ?? 'Silinmiş ürün') ?><?php if (!empty($k['secenek_adi'])): ?> <small class="secenek-etiket"><?= htmlspecialchars($k['secenek_adi']) ?></small><?php endif; ?><?php if (!empty($k['kisisel_yazi'])): ?> <small class="secenek-etiket yazi-etiket" title="Kişiye özel yazı"><i class="fas fa-pen-nib"></i> “<?= htmlspecialchars($k['kisisel_yazi']) ?>”</small><?php endif; ?> × <?= (int)$k['adet'] ?></span>
                                    <span><?= tl($k['adet'] * $k['birim_fiyat']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div>
                            <h4>İç not <small style="text-transform:none;letter-spacing:0;font-weight:400">· yalnızca siz görürsünüz</small></h4>
                            <form method="POST" class="not-form">
                                <?= csrf_input() ?>
                                <input type="hidden" name="id" value="<?= (int)$s['siparis_id'] ?>">
                                <input type="hidden" name="islem" value="ic_not">
                                <input type="hidden" name="filtre" value="<?= htmlspecialchars($filtre) ?>">
                                <textarea name="ic_not" maxlength="2000" rows="3" placeholder="Ör. Müşteriyi aradım, cuma teslim istiyor." aria-label="Sipariş #<?= (int)$s['siparis_id'] ?> iç notu"><?= htmlspecialchars((string)($s['ic_not'] ?? '')) ?></textarea>
                                <button type="submit"><i class="fas fa-save"></i> Notu kaydet</button>
                            </form>
                            <h4 style="margin-top:14px">Kargo</h4>
                            <form method="POST" class="kargo-form">
                                <?= csrf_input() ?>
                                <input type="hidden" name="islem" value="kargo">
                                <input type="hidden" name="id" value="<?= (int)$s['siparis_id'] ?>">
                                <input type="hidden" name="filtre" value="<?= htmlspecialchars($filtre) ?>">
                                <select name="kargo_firmasi" aria-label="Kargo firması">
                                    <?php foreach (array_keys(KARGO_FIRMALARI) as $kf): ?><option <?= ($s['kargo_firmasi'] ?? 'Yurtiçi Kargo') === $kf ? 'selected' : '' ?>><?= htmlspecialchars($kf) ?></option><?php endforeach; ?>
                                </select>
                                <input type="text" name="kargo_takip_no" maxlength="70" placeholder="Takip numarası" aria-label="Takip numarası" value="<?= htmlspecialchars((string)($s['kargo_takip_no'] ?? '')) ?>">
                                <input type="url" name="kargo_link" maxlength="255" placeholder="Takip bağlantısı (isteğe bağlı, https://…)" aria-label="Takip bağlantısı" value="<?= htmlspecialchars((string)($s['kargo_link'] ?? '')) ?>">
                                <?php if (in_array($s['durum'], ['Yeni', 'Hazırlanıyor'], true)): ?>
                                    <label><input type="checkbox" name="kargoda_yap" value="1" checked> Durumu “Kargoda” yap</label>
                                <?php endif; ?>
                                <button type="submit"><i class="fas fa-truck"></i> Kaydet</button>
                                <?php if (!empty($s['kargo_tarihi'])): ?><small>Kargoya verildi: <?= date('d.m.Y H:i', strtotime($s['kargo_tarihi'])) ?> · numarayı silip kaydederseniz bilgi kaldırılır.</small><?php endif; ?>
                            </form>
                            <h4 style="margin-top:14px">Teslimat Adresi</h4>
                            <p><?= nl2br(htmlspecialchars($s['adres'])) ?></p>
                            <h4 style="margin-top:14px">Fatura</h4>
                            <p><?= fatura_ozet_html($s) ?></p>
                            <?php require_once 'iade.php'; if ($iade_t = iade_son_talep($db, (int)$s['siparis_id'])): ?>
                                <h4 style="margin-top:14px">İade / Değişim</h4>
                                <p><a href="iade_talepleri.php?id=<?= (int)$iade_t['talep_id'] ?>#talep-<?= (int)$iade_t['talep_id'] ?>" style="color:var(--rose-dark)"><?= htmlspecialchars($iade_t['tur'] . ' talebi: ' . $iade_t['durum']) ?></a></p>
                            <?php endif; ?>
                            <h4 style="margin-top:14px">Ödeme Yöntemi</h4>
                            <p><?= htmlspecialchars($s['odeme_yontemi']) ?></p>
                            <?php if (!empty($s['odeme_ref'])): ?><p style="font-size:12px;color:var(--muted)">iyzico ödeme no: <?= htmlspecialchars($s['odeme_ref']) ?> · <?= date('d.m.Y H:i', strtotime($s['odeme_tarihi'])) ?></p><?php endif; ?>
                            <?php if (!empty($s['odeme_hata'])): ?><p style="font-size:12px;color:var(--danger)"><?= htmlspecialchars($s['odeme_hata']) ?></p><?php endif; ?>
                            <?php if ((float)($s['hediye_ceki_tutari'] ?? 0) > 0): ?>
                                <h4 style="margin-top:14px">Hediye Çeki</h4>
                                <p><?= htmlspecialchars($s['hediye_ceki_kodu']) ?> · −<?= tl($s['hediye_ceki_tutari']) ?><?= $s['durum'] === 'İptal' ? ' (çeke iade edildi)' : '' ?></p>
                            <?php endif; ?>
                            <h4 style="margin-top:14px">Kargo Ücreti</h4>
                            <p><?= (float)($s['kargo_ucreti'] ?? 0) > 0 ? '+' . tl($s['kargo_ucreti']) : 'Ücretsiz' ?></p>
                            <?php if ((float)($s['set_indirimi'] ?? 0) > 0): ?>
                                <h4 style="margin-top:14px">Set İndirimi</h4>
                                <p>−<?= tl($s['set_indirimi']) ?></p>
                            <?php endif; ?>
                            <?php if ((float)($s['indirim_tutari'] ?? 0) > 0): ?>
                                <h4 style="margin-top:14px">İndirim Kodu</h4>
                                <p><?= htmlspecialchars($s['kupon_kodu']) ?> · −<?= tl($s['indirim_tutari']) ?> (ara toplam <?= tl($s['toplam_tutar'] + $s['indirim_tutari']) ?>)</p>
                            <?php endif; ?>
                            <?php if (!empty($s['hediye_paketi'])): ?>
                                <h4 style="margin-top:14px">Hediye Paketi</h4>
                                <p><?= (float)$s['hediye_ucreti'] > 0 ? '+' . tl($s['hediye_ucreti']) : 'Ücretsiz' ?><?= !empty($s['fiyatsiz']) ? ' · <strong>pakete fiyat konmayacak</strong>' : '' ?></p>
                                <?php if (!empty($s['hediye_notu'])): ?><p style="font-style:italic">“<?= nl2br(htmlspecialchars($s['hediye_notu'])) ?>”</p><?php endif; ?>
                            <?php endif; ?>
                            <?php if (!empty($s['siparis_notu'])): ?>
                                <h4 style="margin-top:14px">Sipariş Notu</h4>
                                <p><?= htmlspecialchars($s['siparis_notu']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </details>
            </div>
        <?php endforeach; ?>
    </div>
</div>

</body>
</html>
