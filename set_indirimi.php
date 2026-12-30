<?php
/**
 * Splendora — Admin: set indirimi ayarları (aynı seriden birden fazla parça alana indirim).
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'set_ayar.php';
require_once 'seri.php';

$ayar = set_ayarlari($db);
$hata = '';
$mesaj = isset($_GET['kaydedildi']) ? 'Set indirimi ayarları kaydedildi.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $yeni = [
        'aktif'     => ($_POST['aktif'] ?? '') === '1' ? '1' : '0',
        'iki_yuzde' => str_replace(',', '.', trim((string)($_POST['iki_yuzde'] ?? ''))),
        'uc_yuzde'  => str_replace(',', '.', trim((string)($_POST['uc_yuzde'] ?? ''))),
    ];
    foreach (['iki_yuzde' => '2 parça', 'uc_yuzde' => '3+ parça'] as $k => $ad) {
        if (!is_numeric($yeni[$k]) || (float)$yeni[$k] < 0 || (float)$yeni[$k] > 50) {
            $hata = "$ad indirimi 0 ile 50 arasında bir yüzde olmalı.";
        }
    }
    if (!$hata && (float)$yeni['uc_yuzde'] < (float)$yeni['iki_yuzde']) {
        $hata = '3+ parça indirimi, 2 parça indiriminden küçük olamaz.';
    }
    if (!$hata) {
        $yeni['iki_yuzde'] = (string)round((float)$yeni['iki_yuzde'], 2);
        $yeni['uc_yuzde']  = (string)round((float)$yeni['uc_yuzde'], 2);
        set_kaydet($db, $yeni);
        header('Location: set_indirimi.php?kaydedildi=1');
        exit;
    }
    $ayar = $yeni;
}

// Serilerin özeti: kaç ürün var, kaçı stokta
$seriler = [];
try {
    $seriler = $db->query("SELECT seri, COUNT(*) AS adet, SUM(CASE WHEN stok > 0 THEN 1 ELSE 0 END) AS stokta
                           FROM urunler WHERE seri IS NOT NULL AND seri <> '' GROUP BY seri ORDER BY seri")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Set İndirimi</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .izgara { display: grid; grid-template-columns: minmax(320px, 1.1fr) minmax(280px, 1fr); gap: 22px; align-items: start; }
        .kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 24px; }
        .kart h2 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 18px; margin: 0 0 6px; }
        .kart .alt { font-size: 12px; color: var(--muted); margin: 0 0 18px; line-height: 1.6; }
        .anahtar { display: flex; align-items: center; gap: 10px; font-size: 13px; margin-bottom: 18px; cursor: pointer; }
        .anahtar input { width: 18px; height: 18px; accent-color: var(--rose-dark); }
        .iki { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .alan label { display: block; font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
        .yuzde { position: relative; }
        .yuzde input { width: 100%; padding: 11px 34px 11px 14px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 15px; box-sizing: border-box; }
        .yuzde::after { content: '%'; position: absolute; right: 14px; top: 50%; transform: translateY(-50%); color: var(--muted); }
        .btn { margin-top: 18px; padding: 12px 26px; border: none; border-radius: 12px; background: var(--rose); color: #555; cursor: pointer; font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 2px; text-transform: uppercase; }
        .btn:hover { background: var(--rose-dark); color: #fff; }
        .uyari { border-radius: 12px; padding: 12px 16px; font-size: 13px; margin-bottom: 18px; }
        .uyari.hata { background: #fef2f2; color: var(--danger); }
        .uyari.ok { background: #f0f8f3; color: #2f7a55; }
        .ornek { background: #fbf3f1; border-radius: 14px; padding: 16px 18px; font-size: 13px; line-height: 1.8; color: #6b5052; }
        .ornek strong { color: #4a2f2c; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { text-align: left; font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); padding: 8px 0; border-bottom: 1px solid var(--border); }
        td { padding: 10px 0; border-bottom: 1px solid var(--border); }
        .bos { font-size: 13px; color: var(--muted); line-height: 1.6; }
        @media (max-width: 1000px) { .izgara { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php $aktif_admin = 'set'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">Set İndirimi</h1></div>
    <div class="content">
        <?php if ($hata): ?><div class="uyari hata"><?= htmlspecialchars($hata) ?></div><?php endif; ?>
        <?php if ($mesaj): ?><div class="uyari ok"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($mesaj) ?></div><?php endif; ?>
        <div class="izgara">
            <form method="POST" class="kart">
                <?= csrf_input() ?>
                <h2>Aynı seriden birlikte alana indirim</h2>
                <p class="alt">Müşteri aynı seriden farklı parçaları sepete eklediğinde, o serinin ürünlerine otomatik indirim uygulanır. İndirim kodu ile birlikte kullanılabilir (kod, set indirimi düşüldükten sonraki tutara uygulanır).</p>
                <label class="anahtar"><input type="checkbox" name="aktif" value="1" <?= $ayar['aktif'] === '1' ? 'checked' : '' ?>> Set indirimi açık</label>
                <div class="iki">
                    <div class="alan"><label for="iki">2 farklı parça</label><div class="yuzde"><input id="iki" name="iki_yuzde" inputmode="decimal" value="<?= htmlspecialchars($ayar['iki_yuzde']) ?>"></div></div>
                    <div class="alan"><label for="uc">3 ya da daha fazla parça</label><div class="yuzde"><input id="uc" name="uc_yuzde" inputmode="decimal" value="<?= htmlspecialchars($ayar['uc_yuzde']) ?>"></div></div>
                </div>
                <button type="submit" class="btn"><i class="fas fa-save"></i> Kaydet</button>
            </form>

            <div class="kart">
                <h2>Örnek</h2>
                <p class="alt">Şu anki ayarlarla:</p>
                <div class="ornek">
                    Kolye (2.450 ₺) + Küpe (1.950 ₺) → <strong><?= set_yuzde_yaz($ayar['iki_yuzde']) ?></strong> indirim: −<?= number_format(4400 * (float)$ayar['iki_yuzde'] / 100, 2, ',', '.') ?> ₺<br>
                    Kolye + Küpe + Yüzük (6.250 ₺) → <strong><?= set_yuzde_yaz($ayar['uc_yuzde']) ?></strong> indirim: −<?= number_format(6250 * (float)$ayar['uc_yuzde'] / 100, 2, ',', '.') ?> ₺<br>
                    Aynı üründen 2 adet almak set sayılmaz; farklı parçalar gerekir.
                </div>
                <h2 style="margin-top:22px">Seriler</h2>
                <?php if ($seriler): ?>
                    <table>
                        <tr><th>Seri</th><th>Ürün</th><th>Stokta</th></tr>
                        <?php foreach ($seriler as $s): ?>
                            <tr><td><?= htmlspecialchars($s['seri']) ?></td><td><?= (int)$s['adet'] ?></td><td><?= (int)$s['stokta'] ?></td></tr>
                        <?php endforeach; ?>
                    </table>
                <?php else: ?>
                    <p class="bos">Henüz seri tanımlı ürün yok. Ürün düzenleme sayfasındaki "Seri" alanını doldurun.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>
