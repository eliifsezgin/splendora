<?php
/**
 * Splendora — Admin: yazdırılabilir sipariş fişi (paketin içine konur / kargo hazırlığı)
 *   siparis_yazdir.php?id=12          → tek sipariş
 *   siparis_yazdir.php?durum=Yeni     → o durumdaki tüm siparişler (her biri ayrı sayfa)
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
include 'siparis_yardimci.php';

$id    = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$durum = in_array($_GET['durum'] ?? '', SIPARIS_DURUMLARI, true) ? $_GET['durum'] : '';
$siparisler = siparisleri_getir($db, $id ? [$id] : [], $durum, tarih_param('baslangic'), tarih_param('bitis'));

$tl = fn($t) => number_format((float)$t, 2, ',', '.') . ' ₺';
$e  = fn($v) => htmlspecialchars((string)$v);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title><?= $id ? 'Sipariş #' . $id : 'Siparişler' ?> — Yazdır | Splendora</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Poppins', sans-serif; color: #2e2222; background: #efe9e7; font-size: 13px; }
        .arac { position: sticky; top: 0; background: #2e2222; color: #fff; padding: 12px 24px; display: flex; gap: 12px; align-items: center; z-index: 5; }
        .arac span { flex: 1; font-size: 12px; opacity: .8; }
        .arac button, .arac a {
            font-family: inherit; font-size: 12px; font-weight: 500; padding: 9px 18px; border-radius: 9px; border: none; cursor: pointer;
            background: #f4c2c2; color: #2e2222; text-decoration: none;
        }
        .arac a { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,.35); }
        .fis { width: 210mm; min-height: 148mm; margin: 24px auto; background: #fff; padding: 16mm 16mm 12mm; box-shadow: 0 6px 30px rgba(0,0,0,.08); }
        .fis + .fis { page-break-before: always; break-before: page; }
        .ust { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1.5px solid #cfae78; padding-bottom: 14px; }
        .marka { display: flex; align-items: center; gap: 10px; font-family: 'Playfair Display', serif; font-size: 24px; letter-spacing: 5px; color: #b5546a; }
        .marka img { width: 44px; height: 44px; }
        .no { text-align: right; }
        .no b { font-family: 'Playfair Display', serif; font-size: 20px; font-weight: 500; display: block; }
        .no small { color: #888; }
        .bilgi { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin: 18px 0; }
        h3 { font-size: 9px; letter-spacing: 2px; text-transform: uppercase; color: #b5546a; margin: 0 0 6px; }
        .bilgi p { margin: 0; line-height: 1.6; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th { text-align: left; font-size: 9px; letter-spacing: 1.5px; text-transform: uppercase; color: #888; font-weight: 600; border-bottom: 1px solid #e8dede; padding: 8px 6px; }
        td { padding: 10px 6px; border-bottom: 1px solid #f2ecec; vertical-align: top; }
        .sag { text-align: right; white-space: nowrap; }
        .toplam td { border: none; font-size: 15px; font-weight: 600; padding-top: 14px; }
        .yazdirma-gizli { font-size: 12px; color: #a07b10; background: #fff6e0; border-radius: 8px; padding: 8px 10px; margin: 6px 0 0; }
        .hediye-kart { margin-top: 16px; border: 1.5px dashed #c9a2a8; border-radius: 10px; padding: 12px 16px; }
        .hediye-kart h3 span { font-size: 14px; }
        .hediye-not { font-family: 'Playfair Display', serif; font-style: italic; font-size: 18px; line-height: 1.5; padding: 14px 6px; text-align: center; color: #4a2f2c; }
        .hediye-kart small { display: block; text-align: right; color: #aaa; font-size: 10px; }
        .not { margin-top: 16px; background: #fbf6f4; border-radius: 8px; padding: 10px 12px; }
        .alt { margin-top: 26px; padding-top: 12px; border-top: 1px dashed #e0d4d4; text-align: center; color: #999; font-size: 11px; }
        .alt em { font-family: 'Playfair Display', serif; font-size: 14px; color: #b5546a; font-style: italic; display: block; margin-bottom: 4px; }
        .kutu { display: inline-block; width: 12px; height: 12px; border: 1px solid #aaa; border-radius: 3px; vertical-align: -2px; }
        .yazi-kutu { display: inline-block; margin-top: 4px; padding: 2px 8px; border: 1px dashed #b5546a; border-radius: 4px; font-size: 12px; }
        .yazi-kutu strong { font-size: 13px; letter-spacing: .5px; }
        .bos { text-align: center; padding: 80px 20px; color: #888; }
        @page { size: A4; margin: 0; }
        @media print {
            body { background: #fff; }
            .arac, .yazdirma-gizli { display: none; }
            .fis { margin: 0; box-shadow: none; width: auto; min-height: auto; }
        }
    </style>
</head>
<body>
<div class="arac">
    <span><?= count($siparisler) ?> sipariş yazdırılacak<?= $durum ? ' · ' . $e($durum) : '' ?></span>
    <a href="siparisler.php<?= $durum ? '?durum=' . urlencode($durum) : '' ?>">← Siparişlere dön</a>
    <button type="button" onclick="window.print()">Yazdır</button>
</div>

<?php if (!$siparisler): ?>
    <div class="fis bos">Yazdırılacak sipariş bulunamadı.</div>
<?php endif; ?>

<?php foreach ($siparisler as $s): $fiyatsiz = !empty($s['fiyatsiz']); ?>
    <section class="fis">
        <div class="ust">
            <div class="marka"><img src="img/yeni/logo-hilal.png?v=5" alt="">SPLENDORA</div>
            <div class="no">
                <b>Sipariş #<?= (int)$s['siparis_id'] ?></b>
                <small><?= date('d.m.Y H:i', strtotime($s['siparis_tarihi'])) ?> · <?= $e($s['durum']) ?></small>
            </div>
        </div>

        <div class="bilgi">
            <div>
                <h3>Teslimat</h3>
                <p><strong><?= $e($s['ad'] . ' ' . $s['soyad']) ?></strong><br><?= nl2br($e($s['adres'])) ?><br>Tel: <?= $e($s['telefon']) ?></p>
            </div>
            <div>
                <h3>Fatura</h3>
                <p><?php require_once 'adres_fatura.php'; echo fatura_ozet_html($s); ?></p>
            </div>
            <div>
                <h3>Ödeme</h3>
                <p><?= $e($s['odeme_yontemi']) ?><?php if ($s['odeme_yontemi'] === 'Kapıda Ödeme' && !$fiyatsiz): ?><br><strong>Tahsil edilecek: <?= $tl($s['toplam_tutar']) ?></strong><?php endif; ?></p>
                <?php if (!empty($s['kargo_takip_no'])): ?><h3 style="margin-top:12px">Kargo</h3><p><?= $e($s['kargo_firmasi']) ?> · <?= $e($s['kargo_takip_no']) ?></p><?php endif; ?>
                <h3 style="margin-top:12px">E-posta</h3>
                <p><?= $e($s['email']) ?></p>
            </div>
        </div>

        <table>
            <thead><tr><th style="width:24px"></th><th>Ürün</th><th class="sag">Adet</th><?php if (!$fiyatsiz): ?><th class="sag">Birim</th><th class="sag">Tutar</th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($s['kalemler'] as $k): ?>
                <tr>
                    <td><span class="kutu" title="Pakete konduğunda işaretleyin"></span></td>
                    <td><?= $e($k['urun_adi'] ?? 'Silinmiş ürün') ?> <small style="color:#aaa">#<?= (int)$k['urun_id'] ?></small>
                        <?php if (!empty($k['secenek_adi'])): ?><br><strong style="font-size:12px"><?= $e($k['secenek_adi']) ?></strong><?php endif; ?><?php if (!empty($k['kisisel_yazi'])): ?><br><span class="yazi-kutu">Yazılacak: <strong><?= $e($k['kisisel_yazi']) ?></strong></span><?php endif; ?></td>
                    <td class="sag"><?= (int)$k['adet'] ?></td>
                    <?php if (!$fiyatsiz): ?>
                    <td class="sag"><?= $tl($k['birim_fiyat']) ?></td>
                    <td class="sag"><?= $tl($k['adet'] * $k['birim_fiyat']) ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$fiyatsiz): ?>
                <?php $y_set = (float)($s['set_indirimi'] ?? 0); $y_kod = (float)($s['indirim_tutari'] ?? 0); $y_hed = (float)($s['hediye_ucreti'] ?? 0); $y_kar = (float)($s['kargo_ucreti'] ?? 0); $y_hc = (float)($s['hediye_ceki_tutari'] ?? 0); ?>
                <?php if ($y_set > 0 || $y_kod > 0 || $y_hed > 0 || $y_kar > 0 || $y_hc > 0): ?>
                    <tr><td></td><td colspan="3" class="sag" style="border:none">Ara toplam</td><td class="sag" style="border:none"><?= $tl($s['toplam_tutar'] + $y_kod + $y_set - $y_hed - $y_kar + $y_hc) ?></td></tr>
                    <?php if ($y_set > 0): ?><tr><td></td><td colspan="3" class="sag" style="border:none">Set indirimi</td><td class="sag" style="border:none">−<?= $tl($y_set) ?></td></tr><?php endif; ?>
                    <?php if ($y_kod > 0): ?><tr><td></td><td colspan="3" class="sag" style="border:none">İndirim (<?= $e($s['kupon_kodu']) ?>)</td><td class="sag" style="border:none">−<?= $tl($y_kod) ?></td></tr><?php endif; ?>
                    <?php if ($y_hed > 0): ?><tr><td></td><td colspan="3" class="sag" style="border:none">Hediye paketi</td><td class="sag" style="border:none">+<?= $tl($y_hed) ?></td></tr><?php endif; ?>
                    <?php if ($y_kar > 0): ?><tr><td></td><td colspan="3" class="sag" style="border:none">Kargo</td><td class="sag" style="border:none">+<?= $tl($y_kar) ?></td></tr><?php endif; ?>
                    <?php if ($y_hc > 0): ?><tr><td></td><td colspan="3" class="sag" style="border:none">Hediye çeki</td><td class="sag" style="border:none">−<?= $tl($y_hc) ?></td></tr><?php endif; ?>
                <?php endif; ?>
                <tr class="toplam"><td></td><td colspan="3" class="sag">Toplam</td><td class="sag"><?= $tl($s['toplam_tutar']) ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>

        <?php if (!empty($s['hediye_paketi'])): ?>
            <div class="hediye-kart">
                <h3><span>🎁</span> Hediye paketi<?= $fiyatsiz ? ' · fiyatsız gönderim' : '' ?></h3>
                <?php if ($fiyatsiz && $s['odeme_yontemi'] === 'Kapıda Ödeme'): ?><p class="yazdirma-gizli">Kapıda ödeme: kargoda <strong><?= $tl($s['toplam_tutar']) ?></strong> tahsil edilecek. Bu bilgi fişe basılmaz; kargo etiketine yazın.</p><?php endif; ?>
                <?php if (!empty($s['hediye_notu'])): ?><div class="hediye-not"><?= nl2br($e($s['hediye_notu'])) ?></div>
                <small>Bu kartı kesip hediyenin içine koyabilirsiniz ✂</small><?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($s['siparis_notu'])): ?>
            <div class="not"><h3>Sipariş notu</h3><?= nl2br($e($s['siparis_notu'])) ?></div>
        <?php endif; ?>

        <div class="alt">
            <em>Bizi tercih ettiğiniz için teşekkür ederiz</em>
            Siparişinizi sitemizdeki “Sipariş Takibi” sayfasından sipariş numaranız ve telefonunuzla takip edebilirsiniz.
        </div>
    </section>
<?php endforeach; ?>

<?php if ($id && $siparisler): ?>
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
<?php endif; ?>
</body>
</html>
