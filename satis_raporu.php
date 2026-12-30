<?php
/**
 * Splendora — Admin: satış raporu.
 * Dönem seçimi (hazır aralıklar ya da özel tarih), önceki eşit dönemle karşılaştırma, günlük/haftalık/aylık ciro grafiği,
 * en çok satan ürünler, kategori, ödeme yöntemi, indirim kodu ve durum dağılımı. ?csv=1 dönemin tablosunu indirir.
 * İptal edilen siparişler satışa sayılmaz (ayrıca gösterilir). Hesaplar PHP'de yapılır (MySQL ve SQLite aynı sonucu verir).
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';

const RAPOR_DONEMLER = ['bugun' => 'Bugün', '7' => 'Son 7 gün', '30' => 'Son 30 gün', 'bu_ay' => 'Bu ay', 'gecen_ay' => 'Geçen ay', 'bu_yil' => 'Bu yıl', 'ozel' => 'Özel'];
const AYLAR = ['', 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];

// ── Dönem ──
$donem = array_key_exists($_GET['donem'] ?? '', RAPOR_DONEMLER) ? $_GET['donem'] : '30';
$bugun = new DateTimeImmutable('today');
$tarih_oku = function (string $ad) {
    $t = (string)($_GET[$ad] ?? '');
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t ? $d : null;
};
switch ($donem) {
    case 'bugun':    $bas = $bugun; $bit = $bugun; break;
    case '7':        $bas = $bugun->modify('-6 days'); $bit = $bugun; break;
    case 'bu_ay':    $bas = $bugun->modify('first day of this month'); $bit = $bugun; break;
    case 'gecen_ay': $bas = $bugun->modify('first day of last month'); $bit = $bugun->modify('last day of last month'); break;
    case 'bu_yil':   $bas = $bugun->setDate((int)$bugun->format('Y'), 1, 1); $bit = $bugun; break;
    case 'ozel':
        $bas = $tarih_oku('baslangic') ?? $bugun->modify('-29 days');
        $bit = $tarih_oku('bitis') ?? $bugun;
        if ($bas > $bit) [$bas, $bit] = [$bit, $bas];
        if ($bas->diff($bit)->days > 366 * 3) $bas = $bit->modify('-3 years');   // en çok 3 yıl
        break;
    default:         $bas = $bugun->modify('-29 days'); $bit = $bugun;
}
$gun_sayisi = $bas->diff($bit)->days + 1;
$onceki_bit = $bas->modify('-1 day');
$onceki_bas = $onceki_bit->modify('-' . ($gun_sayisi - 1) . ' days');

// ── Veriler ──
$sip_q = $db->prepare("SELECT siparis_id, siparis_tarihi, toplam_tutar, durum, odeme_yontemi, kupon_kodu, indirim_tutari, set_indirimi,
                              hediye_paketi, uye_id
                       FROM siparisler WHERE siparis_tarihi >= ? AND siparis_tarihi < ?");
$siparisler_getir = function (DateTimeImmutable $b, DateTimeImmutable $s) use ($sip_q) {
    $sip_q->execute([$b->format('Y-m-d 00:00:00'), $s->modify('+1 day')->format('Y-m-d 00:00:00')]);
    return $sip_q->fetchAll(PDO::FETCH_ASSOC);
};
$tum = $siparisler_getir($bas, $bit);
$gecerli = array_values(array_filter($tum, fn($s) => $s['durum'] !== 'İptal'));
$iptal = array_values(array_filter($tum, fn($s) => $s['durum'] === 'İptal'));
$onceki = array_values(array_filter($siparisler_getir($onceki_bas, $onceki_bit), fn($s) => $s['durum'] !== 'İptal'));

$kalemler = [];
if ($gecerli) {
    $idler = array_map(fn($s) => (int)$s['siparis_id'], $gecerli);
    $kalemler = $db->query("SELECT d.siparis_id, d.urun_id, d.adet, d.birim_fiyat, u.urun_adi, u.gorsel, k.kategori_adi
                            FROM siparis_detaylari d
                            LEFT JOIN urunler u ON u.urun_id = d.urun_id
                            LEFT JOIN kategoriler k ON k.kategori_id = u.kategori_id
                            WHERE d.siparis_id IN (" . implode(',', $idler) . ")")->fetchAll(PDO::FETCH_ASSOC);
}

// ── Özet rakamlar ──
$topla = fn(array $l, string $a) => array_sum(array_map(fn($s) => (float)$s[$a], $l));
$ciro = $topla($gecerli, 'toplam_tutar');
$adet = (int)array_sum(array_column($kalemler, 'adet'));
$sip = count($gecerli);
$ort = $sip ? $ciro / $sip : 0;
$o_ciro = $topla($onceki, 'toplam_tutar');
$o_sip = count($onceki);
$o_ort = $o_sip ? $o_ciro / $o_sip : 0;
$o_adet = 0;
if ($onceki) {
    $o_adet = (int)$db->query("SELECT COALESCE(SUM(adet), 0) FROM siparis_detaylari WHERE siparis_id IN (" . implode(',', array_map(fn($s) => (int)$s['siparis_id'], $onceki)) . ")")->fetchColumn();
}
$kupon_ind = $topla($gecerli, 'indirim_tutari');
$set_ind = $topla($gecerli, 'set_indirimi');
$hediye_sayi = count(array_filter($gecerli, fn($s) => !empty($s['hediye_paketi'])));
$uye_sayi = count(array_filter($gecerli, fn($s) => !empty($s['uye_id'])));

/** Değişim yüzdesi: önceki 0 ise null */
$degisim = fn(float $simdi, float $once) => $once > 0 ? ($simdi - $once) / $once * 100 : null;

// ── Grafik: gün / hafta / ay ──
$aralik = $gun_sayisi > 400 ? 'ay' : ($gun_sayisi > 92 ? 'hafta' : 'gun');
$anahtar = function (string $tarih) use ($aralik) {
    $d = new DateTimeImmutable(substr($tarih, 0, 10));
    return match ($aralik) { 'ay' => $d->format('Y-m'), 'hafta' => $d->modify('monday this week')->format('Y-m-d'), default => $d->format('Y-m-d') };
};
$seri = [];
for ($d = $bas; $d <= $bit; $d = $d->modify('+1 day')) {
    $k = $anahtar($d->format('Y-m-d'));
    $seri[$k] ??= ['ciro' => 0.0, 'siparis' => 0, 'etiket' => match ($aralik) {
        'ay' => AYLAR[(int)$d->format('n')] . ' ' . $d->format('Y'),
        'hafta' => $d->modify('monday this week')->format('j') . ' ' . AYLAR[(int)$d->modify('monday this week')->format('n')] . ' haftası',
        default => $d->format('j') . ' ' . AYLAR[(int)$d->format('n')],
    }];
}
foreach ($gecerli as $s) {
    $k = $anahtar($s['siparis_tarihi']);
    if (isset($seri[$k])) { $seri[$k]['ciro'] += (float)$s['toplam_tutar']; $seri[$k]['siparis']++; }
}
$en_yuksek = max(1, max(array_column($seri, 'ciro') ?: [0]));

// ── Dağılımlar ──
$urunler = [];
foreach ($kalemler as $k) {
    $id = (int)$k['urun_id'];
    $urunler[$id] ??= ['ad' => $k['urun_adi'] ?? 'Silinmiş ürün', 'gorsel' => $k['gorsel'], 'adet' => 0, 'ciro' => 0.0, 'var' => $k['urun_adi'] !== null];
    $urunler[$id]['adet'] += (int)$k['adet'];
    $urunler[$id]['ciro'] += $k['adet'] * $k['birim_fiyat'];
}
uasort($urunler, fn($a, $b) => [$b['ciro'], $b['adet']] <=> [$a['ciro'], $a['adet']]);
$urun_ciro_toplam = max(0.01, array_sum(array_column($urunler, 'ciro')));

$kategoriler = [];
foreach ($kalemler as $k) {
    $ad = $k['kategori_adi'] ?? 'Diğer';
    $kategoriler[$ad] = ($kategoriler[$ad] ?? 0) + $k['adet'] * $k['birim_fiyat'];
}
arsort($kategoriler);

$odemeler = [];
foreach ($gecerli as $s) { $odemeler[$s['odeme_yontemi']] ??= ['sayi' => 0, 'ciro' => 0.0]; $odemeler[$s['odeme_yontemi']]['sayi']++; $odemeler[$s['odeme_yontemi']]['ciro'] += (float)$s['toplam_tutar']; }
$kuponlar = [];
foreach ($gecerli as $s) if (!empty($s['kupon_kodu'])) { $kuponlar[$s['kupon_kodu']] ??= ['sayi' => 0, 'indirim' => 0.0]; $kuponlar[$s['kupon_kodu']]['sayi']++; $kuponlar[$s['kupon_kodu']]['indirim'] += (float)$s['indirim_tutari']; }
uasort($kuponlar, fn($a, $b) => $b['sayi'] <=> $a['sayi']);
$durumlar = array_count_values(array_column($tum, 'durum'));

$tl = fn($t) => number_format((float)$t, 2, ',', '.') . ' ₺';
$tl0 = fn($t) => number_format((float)$t, 0, ',', '.') . ' ₺';
$yuzde = fn($p) => '%' . number_format($p, 0, ',', '.');
$tarih_yaz = fn(DateTimeImmutable $d) => $d->format('j') . ' ' . AYLAR[(int)$d->format('n')] . ' ' . $d->format('Y');

// ── CSV ──
if (($_GET['csv'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="splendora_satis_' . $bas->format('Y-m-d') . '_' . $bit->format('Y-m-d') . '.csv"');
    $c = fopen('php://output', 'w');
    fwrite($c, "\xEF\xBB\xBF");
    $para = fn($t) => number_format((float)$t, 2, ',', '');
    fputcsv($c, ['Dönem', $bas->format('d.m.Y') . ' – ' . $bit->format('d.m.Y')], ';');
    fputcsv($c, ['Ciro (TL)', $para($ciro)], ';');
    fputcsv($c, ['Sipariş', $sip], ';');
    fputcsv($c, ['Ortalama sepet (TL)', $para($ort)], ';');
    fputcsv($c, ['Satılan adet', $adet], ';');
    fputcsv($c, [], ';');
    fputcsv($c, [$aralik === 'gun' ? 'Gün' : ($aralik === 'hafta' ? 'Hafta' : 'Ay'), 'Sipariş', 'Ciro (TL)'], ';');
    foreach ($seri as $s) fputcsv($c, [$s['etiket'], $s['siparis'], $para($s['ciro'])], ';');
    fputcsv($c, [], ';');
    fputcsv($c, ['Ürün', 'Adet', 'Ciro (TL)'], ';');
    foreach ($urunler as $u) fputcsv($c, [$u['ad'], $u['adet'], $para($u['ciro'])], ';');
    fclose($c);
    exit;
}

$sorgu = fn(array $ek = []) => http_build_query(array_filter(['donem' => $donem, 'baslangic' => $donem === 'ozel' ? $bas->format('Y-m-d') : null, 'bitis' => $donem === 'ozel' ? $bit->format('Y-m-d') : null] + $ek, fn($v) => $v !== null));
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Satış Raporu</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .donem { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 20px; }
        .donem a { padding: 8px 15px; border-radius: 20px; text-decoration: none; font-size: 11px; font-weight: 600; letter-spacing: .5px; color: var(--muted); background: var(--white); border: 1px solid var(--border); }
        .donem a.aktif { background: #4a2f2c; color: #fff; border-color: #4a2f2c; }
        .donem form { display: flex; align-items: center; gap: 6px; margin-left: auto; font-size: 12px; color: var(--muted); }
        .donem input[type=date] { padding: 7px 10px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 12px; }
        .donem button, .indir { padding: 8px 14px; border-radius: 10px; border: 1px solid var(--border); background: var(--white); color: #4a2f2c; font-family: inherit; font-size: 11px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; gap: 6px; align-items: center; }
        .baslik-satir { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; flex-wrap: wrap; margin: 0 0 14px; }
        .baslik-satir h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 20px; margin: 0; }
        .baslik-satir small { font-size: 12px; color: var(--muted); }
        .kpiler { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 14px; }
        .kpi { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 18px 20px; }
        .kpi > span:first-child { font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); }
        .kpi strong { display: block; font-family: 'Playfair Display', serif; font-weight: 400; font-size: 28px; color: #2e2222; margin: 6px 0 4px; }
        .fark { font-size: 11px; font-weight: 600; }
        .fark.art { color: #2f7a55; } .fark.az { color: #b54848; } .fark.yok { color: var(--muted); font-weight: 400; }
        .mini { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 22px; }
        .mini div { background: var(--white); border: 1px solid var(--border); border-radius: 12px; padding: 9px 14px; font-size: 12px; color: var(--muted); }
        .mini b { color: #2e2222; font-weight: 600; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 20px 22px; margin-bottom: 18px; }
        .kart h3 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 17px; margin: 0 0 14px; }
        .grafik { display: flex; align-items: flex-end; gap: 3px; height: 220px; padding-top: 10px; border-bottom: 1px solid var(--border); }
        .cubuk { flex: 1; min-width: 3px; position: relative; height: 100%; display: flex; align-items: flex-end; }
        .cubuk i { display: block; width: 100%; background: linear-gradient(180deg, #d9a9b0, #c9a2a8); border-radius: 5px 5px 0 0; min-height: 2px; transition: background .2s; }
        .cubuk i.sifir { background: #f1e7e5; }
        .cubuk:hover i { background: #4a2f2c; }
        .cubuk .ipucu { display: none; position: absolute; bottom: calc(100% + 6px); left: 50%; transform: translateX(-50%); background: #2e2222; color: #fff; font-size: 11px; padding: 6px 10px; border-radius: 8px; white-space: nowrap; z-index: 2; pointer-events: none; }
        .cubuk:hover .ipucu { display: block; }
        .grafik-alt { display: flex; justify-content: space-between; font-size: 10px; color: var(--muted); margin-top: 6px; }
        .iki { display: grid; grid-template-columns: 1.4fr 1fr; gap: 18px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); text-align: left; padding: 0 8px 8px; font-weight: 600; }
        td { padding: 9px 8px; border-top: 1px solid var(--border); vertical-align: middle; }
        td.sag, th.sag { text-align: right; white-space: nowrap; }
        .urun-hucre { display: flex; align-items: center; gap: 10px; }
        .urun-hucre img, .urun-hucre .yer { width: 36px; height: 36px; border-radius: 9px; object-fit: cover; background: #f5eeec; flex-shrink: 0; }
        .urun-hucre a { color: inherit; text-decoration: none; }
        .sira { color: var(--muted); font-size: 11px; width: 18px; }
        .bar-satir { margin-bottom: 12px; font-size: 13px; }
        .bar-satir div:first-child { display: flex; justify-content: space-between; margin-bottom: 5px; }
        .bar-satir small { color: var(--muted); }
        .bar { height: 8px; border-radius: 6px; background: #f5eeec; overflow: hidden; }
        .bar i { display: block; height: 100%; background: #c9a2a8; border-radius: 6px; }
        .bos { text-align: center; color: var(--muted); font-size: 13px; padding: 26px 10px; }
        @media (max-width: 1100px) { .kpiler { grid-template-columns: repeat(2, 1fr); } .iki { grid-template-columns: 1fr; } .donem form { margin-left: 0; } }
        @media print { .donem, .indir, .admin-menu-btn, .sidebar { display: none !important; } .main { margin: 0 !important; } }
    </style>
</head>
<body>
<?php $aktif_admin = 'rapor'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">Satış Raporu</h1></div>
    <div class="content">
        <nav class="donem" aria-label="Dönem">
            <?php foreach (RAPOR_DONEMLER as $k => $ad): if ($k === 'ozel') continue; ?>
                <a href="satis_raporu.php?donem=<?= $k ?>" class="<?= $donem === $k ? 'aktif' : '' ?>"><?= $ad ?></a>
            <?php endforeach; ?>
            <form method="GET">
                <input type="hidden" name="donem" value="ozel">
                <input type="date" name="baslangic" value="<?= $bas->format('Y-m-d') ?>" max="<?= $bugun->format('Y-m-d') ?>" aria-label="Başlangıç">
                –
                <input type="date" name="bitis" value="<?= $bit->format('Y-m-d') ?>" max="<?= $bugun->format('Y-m-d') ?>" aria-label="Bitiş">
                <button type="submit" class="<?= $donem === 'ozel' ? 'aktif' : '' ?>">Göster</button>
            </form>
        </nav>

        <div class="baslik-satir">
            <h2><?= $tarih_yaz($bas) ?><?= $gun_sayisi > 1 ? ' – ' . $tarih_yaz($bit) : '' ?></h2>
            <small>Karşılaştırma: <?= $tarih_yaz($onceki_bas) ?><?= $gun_sayisi > 1 ? ' – ' . $tarih_yaz($onceki_bit) : '' ?> · İptal edilen siparişler hariç
                · <a class="indir" href="satis_raporu.php?<?= $sorgu(['csv' => '1']) ?>"><i class="fas fa-file-csv"></i> CSV indir</a>
                <button type="button" class="indir" onclick="window.print()"><i class="fas fa-print"></i> Yazdır</button></small>
        </div>

        <div class="kpiler">
            <?php foreach ([['Ciro', $tl($ciro), $ciro, $o_ciro], ['Sipariş', $sip, $sip, $o_sip], ['Ortalama sepet', $tl($ort), $ort, $o_ort], ['Satılan adet', $adet, $adet, $o_adet]] as [$ad, $deger, $s, $o]):
                $f = $degisim((float)$s, (float)$o); ?>
                <div class="kpi">
                    <span><?= $ad ?></span>
                    <strong><?= $deger ?></strong>
                    <?php if ($f === null): ?><span class="fark yok"><?= $s > 0 ? 'Önceki dönemde satış yok' : '—' ?></span>
                    <?php else: ?><span class="fark <?= $f >= 0 ? 'art' : 'az' ?>"><i class="fas fa-arrow-<?= $f >= 0 ? 'up' : 'down' ?>"></i> <?= $yuzde(abs($f)) ?> önceki döneme göre</span><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="mini">
            <div>Kupon indirimi <b><?= $tl($kupon_ind) ?></b></div>
            <div>Set indirimi <b><?= $tl($set_ind) ?></b></div>
            <div>Hediye paketli <b><?= $hediye_sayi ?></b> sipariş</div>
            <div>Üye siparişi <b><?= $sip ? $yuzde($uye_sayi / $sip * 100) : '—' ?></b></div>
            <div>İptal <b><?= count($iptal) ?></b> sipariş<?= $iptal ? ' · ' . $tl($topla($iptal, 'toplam_tutar')) : '' ?></div>
        </div>

        <div class="kart">
            <h3><?= ['gun' => 'Günlük', 'hafta' => 'Haftalık', 'ay' => 'Aylık'][$aralik] ?> ciro</h3>
            <?php if (!$sip): ?>
                <div class="bos"><i class="fas fa-chart-bar" style="font-size:26px;color:var(--rose-dark);display:block;margin-bottom:8px"></i>Bu dönemde satış yok.</div>
            <?php else: ?>
                <div class="grafik" role="img" aria-label="<?= ['gun' => 'Günlük', 'hafta' => 'Haftalık', 'ay' => 'Aylık'][$aralik] ?> ciro grafiği">
                    <?php foreach ($seri as $s): ?>
                        <div class="cubuk"><i class="<?= $s['ciro'] > 0 ? '' : 'sifir' ?>" style="height:<?= $s['ciro'] > 0 ? max(2, round($s['ciro'] / $en_yuksek * 100, 1)) : 1 ?>%"></i>
                            <span class="ipucu"><?= htmlspecialchars($s['etiket']) ?> · <?= $tl0($s['ciro']) ?> · <?= $s['siparis'] ?> sipariş</span></div>
                    <?php endforeach; ?>
                </div>
                <div class="grafik-alt"><span><?= htmlspecialchars(reset($seri)['etiket']) ?></span><span>En yüksek: <?= $tl0($en_yuksek) ?></span><span><?= htmlspecialchars(end($seri)['etiket']) ?></span></div>
            <?php endif; ?>
        </div>

        <div class="iki">
            <div class="kart">
                <h3>En çok satan ürünler</h3>
                <?php if (!$urunler): ?><div class="bos">Satış yok.</div><?php else: ?>
                <table>
                    <tr><th></th><th>Ürün</th><th class="sag">Adet</th><th class="sag">Ciro</th><th class="sag">Pay</th></tr>
                    <?php $i = 0; foreach (array_slice($urunler, 0, 10, true) as $id => $u): ?>
                        <tr>
                            <td class="sira"><?= ++$i ?></td>
                            <td><div class="urun-hucre">
                                <?php if ($u['gorsel']): ?><img src="uploads/<?= htmlspecialchars($u['gorsel']) ?>" alt=""><?php else: ?><span class="yer"></span><?php endif; ?>
                                <?php if ($u['var']): ?><a href="urun_ekle.php?id=<?= (int)$id ?>"><?= htmlspecialchars($u['ad']) ?></a><?php else: ?><span style="color:var(--muted)"><?= htmlspecialchars($u['ad']) ?></span><?php endif; ?>
                            </div></td>
                            <td class="sag"><?= $u['adet'] ?></td>
                            <td class="sag"><?= $tl($u['ciro']) ?></td>
                            <td class="sag"><?= $yuzde($u['ciro'] / $urun_ciro_toplam * 100) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                <?php endif; ?>
            </div>
            <div>
                <div class="kart">
                    <h3>Kategoriler</h3>
                    <?php if (!$kategoriler): ?><div class="bos">Satış yok.</div><?php endif; ?>
                    <?php $kmax = max(0.01, max($kategoriler ?: [0])); foreach ($kategoriler as $ad => $c): ?>
                        <div class="bar-satir"><div><span><?= htmlspecialchars($ad) ?></span><small><?= $tl($c) ?> · <?= $yuzde($c / $urun_ciro_toplam * 100) ?></small></div>
                            <div class="bar"><i style="width:<?= round($c / $kmax * 100, 1) ?>%"></i></div></div>
                    <?php endforeach; ?>
                </div>
                <div class="kart">
                    <h3>Ödeme yöntemi</h3>
                    <?php if (!$odemeler): ?><div class="bos">Satış yok.</div><?php endif; ?>
                    <?php foreach ($odemeler as $ad => $o): ?>
                        <div class="bar-satir"><div><span><?= htmlspecialchars($ad) ?></span><small><?= $o['sayi'] ?> sipariş · <?= $tl($o['ciro']) ?></small></div>
                            <div class="bar"><i style="width:<?= round($o['sayi'] / max(1, $sip) * 100, 1) ?>%"></i></div></div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="iki">
            <div class="kart">
                <h3>İndirim kodları</h3>
                <?php if (!$kuponlar): ?><div class="bos">Bu dönemde indirim kodu kullanılmadı.</div><?php else: ?>
                <table>
                    <tr><th>Kod</th><th class="sag">Kullanım</th><th class="sag">Toplam indirim</th></tr>
                    <?php foreach ($kuponlar as $kod => $k): ?>
                        <tr><td><strong><?= htmlspecialchars($kod) ?></strong></td><td class="sag"><?= $k['sayi'] ?></td><td class="sag">−<?= $tl($k['indirim']) ?></td></tr>
                    <?php endforeach; ?>
                </table>
                <?php endif; ?>
            </div>
            <div class="kart">
                <h3>Sipariş durumları</h3>
                <?php if (!$tum): ?><div class="bos">Sipariş yok.</div><?php endif; ?>
                <?php foreach (['Yeni', 'Hazırlanıyor', 'Kargoda', 'Teslim Edildi', 'İptal'] as $d): if (empty($durumlar[$d])) continue; ?>
                    <div class="bar-satir"><div><a href="siparisler.php?durum=<?= urlencode($d) ?>" style="color:inherit;text-decoration:none"><?= $d ?></a><small><?= $durumlar[$d] ?> sipariş</small></div>
                        <div class="bar"><i style="width:<?= round($durumlar[$d] / count($tum) * 100, 1) ?>%;<?= $d === 'İptal' ? 'background:#e3a0a8' : '' ?>"></i></div></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>
