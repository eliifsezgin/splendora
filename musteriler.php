<?php
/**
 * Splendora — Admin: müşteriler.
 * Siparişlerdeki alıcılar e-posta adresine göre tek kişide toplanır (üye olsun olmasın); siparişi olmayan üyeler de listelenir.
 *   musteriler.php?ara=ayşe&sirala=harcama&sayfa=2      ?csv=1 → Excel'e aktar
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'yardimci.php';

const MUSTERI_SAYFA = 50;
$ara = trim(mb_substr((string)($_GET['ara'] ?? ''), 0, 80));
$sirala = in_array($_GET['sirala'] ?? '', ['son', 'harcama', 'siparis', 'ad'], true) ? $_GET['sirala'] : 'son';

// Sipariş veren kişiler (e-postaya göre)
$kisiler = [];
$ozet = $db->query("SELECT LOWER(m.email) AS e, MAX(s.siparis_id) AS son_id, COUNT(*) AS siparis,
        SUM(CASE WHEN s.durum <> 'İptal' THEN 1 ELSE 0 END) AS gecerli,
        SUM(CASE WHEN s.durum <> 'İptal' THEN s.toplam_tutar ELSE 0 END) AS harcama,
        MIN(s.siparis_tarihi) AS ilk, MAX(s.siparis_tarihi) AS son
    FROM siparisler s JOIN musteriler m ON m.musteri_id = s.musteri_id GROUP BY LOWER(m.email)")->fetchAll(PDO::FETCH_ASSOC);
if ($ozet) {
    // Ad, telefon ve şehir: kişinin en son siparişindeki bilgiler
    $son_idler = array_map('intval', array_column($ozet, 'son_id'));
    $q = $db->prepare("SELECT s.siparis_id, m.ad, m.soyad, m.telefon, m.il FROM siparisler s JOIN musteriler m ON m.musteri_id = s.musteri_id
                       WHERE s.siparis_id IN (" . implode(',', array_fill(0, count($son_idler), '?')) . ")");
    $q->execute($son_idler);
    $son_bilgi = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $son_bilgi[(int)$r['siparis_id']] = $r;
    foreach ($ozet as $o) {
        $b = $son_bilgi[(int)$o['son_id']] ?? [];
        $kisiler[$o['e']] = ['email' => $o['e'], 'ad' => trim(($b['ad'] ?? '') . ' ' . ($b['soyad'] ?? '')), 'telefon' => $b['telefon'] ?? '', 'il' => $b['il'] ?? '',
            'siparis' => (int)$o['siparis'], 'gecerli' => (int)$o['gecerli'], 'harcama' => (float)$o['harcama'], 'ilk' => $o['ilk'], 'son' => $o['son'], 'uye' => null];
    }
}
// Üyeler (siparişi olmayanlar da)
foreach ($db->query("SELECT uye_id, ad, soyad, email, telefon, il, kayit_tarihi FROM uyeler")->fetchAll(PDO::FETCH_ASSOC) as $u) {
    $e = mb_strtolower($u['email']);
    $kisiler[$e] ??= ['email' => $e, 'ad' => trim($u['ad'] . ' ' . $u['soyad']), 'telefon' => $u['telefon'], 'il' => (string)$u['il'],
        'siparis' => 0, 'gecerli' => 0, 'harcama' => 0.0, 'ilk' => null, 'son' => null, 'uye' => null];
    $kisiler[$e]['uye'] = $u['kayit_tarihi'];
}

$toplam_kisi = count($kisiler);
$uye_sayisi = count(array_filter($kisiler, fn($k) => $k['uye'] !== null));
$alici = array_filter($kisiler, fn($k) => $k['gecerli'] > 0);
$tekrar = count(array_filter($alici, fn($k) => $k['gecerli'] > 1));
$ortalama = $alici ? array_sum(array_column($alici, 'harcama')) / count($alici) : 0;

if ($ara !== '') {
    $a = mb_strtolower($ara);
    $rakam = preg_replace('/\D/', '', $ara);
    $kisiler = array_filter($kisiler, fn($k) => str_contains(mb_strtolower($k['ad']), $a) || str_contains($k['email'], $a)
        || ($rakam !== '' && strlen($rakam) >= 3 && str_contains(preg_replace('/\D/', '', $k['telefon']), $rakam)));
}
$kisiler = array_values($kisiler);
usort($kisiler, match ($sirala) {
    'harcama' => fn($x, $y) => [$y['harcama'], $y['son']] <=> [$x['harcama'], $x['son']],
    'siparis' => fn($x, $y) => [$y['gecerli'], $y['son']] <=> [$x['gecerli'], $x['son']],
    'ad'      => fn($x, $y) => strcoll(mb_strtolower($x['ad']), mb_strtolower($y['ad'])),
    default   => fn($x, $y) => [$y['son'] ?? $y['uye'], $y['email']] <=> [$x['son'] ?? $x['uye'], $x['email']],
});

if (isset($_GET['csv'])) {
    $h = fn($v) => ($v = str_replace(["\r", "\n"], ' ', (string)$v)) !== '' && strpbrk($v[0], "=+-@\t") !== false ? "'" . $v : $v;
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="splendora-musteriler-' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');
    $c = fopen('php://output', 'w');
    fwrite($c, "\xEF\xBB\xBF");
    fputcsv($c, ['Ad Soyad', 'E-posta', 'Telefon', 'İl', 'Üye', 'Sipariş', 'Geçerli Sipariş', 'Toplam Harcama (TL)', 'İlk Sipariş', 'Son Sipariş'], ';');
    foreach ($kisiler as $k) {
        fputcsv($c, array_map($h, [$k['ad'], $k['email'], $k['telefon'], $k['il'], $k['uye'] ? 'Evet' : '', $k['siparis'], $k['gecerli'],
            number_format($k['harcama'], 2, ',', ''), $k['ilk'] ? date('d.m.Y', strtotime($k['ilk'])) : '', $k['son'] ? date('d.m.Y', strtotime($k['son'])) : '']), ';');
    }
    exit;
}

$sayfa_sayisi = max(1, (int)ceil(count($kisiler) / MUSTERI_SAYFA));
$sayfa = min($sayfa_sayisi, max(1, (int)($_GET['sayfa'] ?? 1)));
$gosterilen = array_slice($kisiler, ($sayfa - 1) * MUSTERI_SAYFA, MUSTERI_SAYFA);
$link = fn(array $ek) => 'musteriler.php?' . http_build_query(array_filter(['ara' => $ara, 'sirala' => $sirala !== 'son' ? $sirala : ''] + $ek + [], fn($v) => $v !== '' && $v !== null));
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Müşteriler</title>
    <meta name="robots" content="noindex, nofollow">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .kartlar { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 18px; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 18px 20px; }
        .kart strong { display: block; font-family: 'Playfair Display', serif; font-size: 26px; font-weight: 400; color: #4a2f2c; }
        .kart small { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); }
        .arac { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 14px; }
        .arac input, .arac select { padding: 9px 14px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 12px; background: var(--white); }
        .arac input { min-width: 240px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 14px; border-radius: 10px; border: 1px solid var(--border); background: var(--white); color: #4a2f2c; font-family: inherit; font-size: 11px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn.ana { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .sag { margin-left: auto; }
        table { width: 100%; border-collapse: collapse; background: var(--white); border-radius: 18px; overflow: hidden; font-size: 13px; }
        th, td { padding: 11px 14px; text-align: left; border-bottom: 1px solid var(--border); }
        th { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); font-weight: 600; }
        td small { display: block; color: var(--muted); font-size: 11px; }
        td.sayi { text-align: right; white-space: nowrap; }
        .uye { font-size: 9px; font-weight: 700; letter-spacing: 1px; padding: 3px 7px; border-radius: 8px; background: #f3e6e7; color: #8a5a60; margin-left: 6px; vertical-align: middle; }
        .sadik { font-size: 9px; font-weight: 700; letter-spacing: 1px; padding: 3px 7px; border-radius: 8px; background: #f3e2b8; color: #8a6a14; margin-left: 4px; vertical-align: middle; }
        .bos { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 40px; text-align: center; color: var(--muted); font-size: 13px; }
        .sayfalar { display: flex; gap: 6px; justify-content: center; margin-top: 16px; }
        .sayfalar a { padding: 7px 12px; border-radius: 8px; border: 1px solid var(--border); background: var(--white); text-decoration: none; color: #4a2f2c; font-size: 12px; }
        .sayfalar a.aktif { background: #4a2f2c; color: #fff; }
        @media (max-width: 900px) { .kartlar { grid-template-columns: 1fr 1fr; } .gizle-mobil { display: none; } }
    </style>
</head>
<body>
<?php $aktif_admin = 'musteriler'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">Müşteriler</h1></div>
    <div class="content">
        <div class="kartlar">
            <div class="kart"><strong><?= $toplam_kisi ?></strong><small>Müşteri</small></div>
            <div class="kart"><strong><?= $uye_sayisi ?></strong><small>Üye</small></div>
            <div class="kart"><strong><?= $alici ? round($tekrar * 100 / count($alici)) : 0 ?>%</strong><small>Tekrar alışveriş yapan</small></div>
            <div class="kart"><strong><?= fiyat_yaz($ortalama) ?></strong><small>Kişi başı harcama</small></div>
        </div>

        <form class="arac" method="GET">
            <input type="search" name="ara" value="<?= htmlspecialchars($ara) ?>" placeholder="Ad, e-posta ya da telefon" aria-label="Müşteri ara">
            <select name="sirala" aria-label="Sıralama" onchange="this.form.submit()">
                <?php foreach (['son' => 'Son alışveriş', 'harcama' => 'En çok harcayan', 'siparis' => 'En çok sipariş', 'ad' => 'Ada göre'] as $k => $v): ?>
                    <option value="<?= $k ?>" <?= $sirala === $k ? 'selected' : '' ?>><?= $v ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn ana" type="submit"><i class="fas fa-search"></i> Ara</button>
            <?php if ($ara !== ''): ?><a class="btn" href="musteriler.php">Temizle</a><?php endif; ?>
            <a class="btn sag" href="<?= htmlspecialchars($link(['csv' => 1])) ?>"><i class="fas fa-file-excel"></i> Excel'e aktar</a>
        </form>

        <?php if (!$gosterilen): ?>
            <div class="bos"><i class="fas fa-users" style="font-size:28px;color:var(--rose-dark);display:block;margin-bottom:10px"></i><?= $ara !== '' ? 'Aramaya uyan müşteri yok.' : 'Henüz müşteri yok. İlk sipariş geldiğinde burada görünecek.' ?></div>
        <?php else: ?>
            <table>
                <thead><tr><th>Müşteri</th><th class="gizle-mobil">Telefon / İl</th><th style="text-align:right">Sipariş</th><th style="text-align:right">Harcama</th><th class="gizle-mobil">Son sipariş</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($gosterilen as $k): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($k['ad'] ?: '—') ?></strong><?php if ($k['uye']): ?><span class="uye" title="Üyelik: <?= date('d.m.Y', strtotime($k['uye'])) ?>">ÜYE</span><?php endif; ?><?php if ($k['gecerli'] >= 3): ?><span class="sadik">SADIK</span><?php endif; ?>
                            <small><?= htmlspecialchars($k['email']) ?></small></td>
                        <td class="gizle-mobil"><?= htmlspecialchars($k['telefon'] ?: '—') ?><small><?= htmlspecialchars($k['il']) ?></small></td>
                        <td class="sayi"><?= $k['gecerli'] ?><?= $k['siparis'] > $k['gecerli'] ? '<small>+' . ($k['siparis'] - $k['gecerli']) . ' iptal</small>' : '' ?></td>
                        <td class="sayi"><?= fiyat_yaz($k['harcama']) ?></td>
                        <td class="gizle-mobil"><?= $k['son'] ? date('d.m.Y', strtotime($k['son'])) : '<span style="color:var(--muted)">Sipariş yok</span>' ?><?= $k['ilk'] && $k['siparis'] > 1 ? '<small>İlk: ' . date('d.m.Y', strtotime($k['ilk'])) . '</small>' : '' ?></td>
                        <td style="white-space:nowrap">
                            <?php if ($k['siparis']): ?><a class="btn" href="siparisler.php?eposta=<?= urlencode($k['email']) ?>" title="Siparişleri"><i class="fas fa-receipt"></i></a><?php endif; ?>
                            <a class="btn" href="mailto:<?= htmlspecialchars(rawurlencode($k['email'])) ?>" title="E-posta yaz"><i class="far fa-envelope"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($sayfa_sayisi > 1): ?>
                <nav class="sayfalar"><?php for ($i = 1; $i <= $sayfa_sayisi; $i++): ?><a href="<?= htmlspecialchars($link(['sayfa' => $i])) ?>" class="<?= $i === $sayfa ? 'aktif' : '' ?>"><?= $i ?></a><?php endfor; ?></nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
