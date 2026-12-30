<?php
/**
 * Splendora — Admin: yedek indirme.
 *   Veritabanı: tüm tablolar tek bir .sql dosyası (phpMyAdmin / mysql ile geri yüklenebilir).
 *   Görseller:  uploads klasörü .zip olarak.
 * Güvenlik: yalnızca POST, güvenlik anahtarı ve yönetici şifresinin yeniden girilmesiyle (oturum açık bırakılmış bir
 * bilgisayardan müşteri verisi indirilemesin). Hatalı şifre giriş deneme sınırına sayılır.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'giris_siniri.php';

$hata = '';

/** Bir değeri SQL'e yazılacak hâle getirir */
function sql_deger(PDO $db, $v): string
{
    if ($v === null) return 'NULL';
    if (is_int($v) || is_float($v)) return (string)$v;
    return $db->quote((string)$v);
}

/** Veritabanını SQL olarak çıktıya yazar (MySQL/MariaDB; test ortamında SQLite) */
function veritabani_yedekle(PDO $db, $cikti): void
{
    $surucu = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
    fwrite($cikti, "-- Splendora veritabanı yedeği\n-- Tarih: " . date('d.m.Y H:i:s') . "\n-- Geri yükleme: phpMyAdmin > İçe aktar, ya da: mysql -u root splendora_db < bu_dosya.sql\n\n");
    if ($surucu === 'mysql') {
        fwrite($cikti, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");
        $tablolar = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $tablolar = $db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    }
    foreach ($tablolar as $t) {
        $q = $surucu === 'mysql' ? '`' . str_replace('`', '``', $t) . '`' : '"' . str_replace('"', '""', $t) . '"';
        if ($surucu === 'mysql') {
            $olustur = $db->query("SHOW CREATE TABLE $q")->fetch(PDO::FETCH_NUM)[1];
        } else {
            $s = $db->prepare("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?");
            $s->execute([$t]);
            $olustur = $s->fetchColumn();
        }
        fwrite($cikti, "-- ----------------------------------------\n-- Tablo: $t\n-- ----------------------------------------\nDROP TABLE IF EXISTS $q;\n$olustur;\n\n");
        $satirlar = $db->query("SELECT * FROM $q");
        $grup = [];
        $sutunlar = null;
        while ($r = $satirlar->fetch(PDO::FETCH_ASSOC)) {
            if ($sutunlar === null) $sutunlar = implode(', ', array_map(fn($c) => $surucu === 'mysql' ? "`$c`" : "\"$c\"", array_keys($r)));
            $grup[] = '(' . implode(', ', array_map(fn($v) => sql_deger($db, $v), array_values($r))) . ')';
            if (count($grup) >= 100) { fwrite($cikti, "INSERT INTO $q ($sutunlar) VALUES\n" . implode(",\n", $grup) . ";\n"); $grup = []; }
        }
        if ($grup) fwrite($cikti, "INSERT INTO $q ($sutunlar) VALUES\n" . implode(",\n", $grup) . ";\n");
        fwrite($cikti, "\n");
    }
    if ($surucu === 'mysql') fwrite($cikti, "SET FOREIGN_KEY_CHECKS = 1;\n");
    fwrite($cikti, "-- Yedek sonu\n");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $tur = ($_POST['tur'] ?? '') === 'gorseller' ? 'gorseller' : 'veritabani';
    $email = (string)($_SESSION['admin_email'] ?? '');
    $sifre = (string)($_POST['sifre'] ?? '');
    if (giris_engelli($db, 'admin', $email)) {
        $hata = 'Çok fazla hatalı şifre denemesi. 15 dakika sonra tekrar deneyin.';
    } else {
        $s = $db->prepare("SELECT sifre FROM yoneticiler WHERE email = ?");
        $s->execute([$email]);
        if (!password_verify($sifre, (string)$s->fetchColumn())) {
            giris_kaydet($db, 'admin', $email);
            $hata = 'Şifre hatalı.';
        }
    }
    if ($hata === '') {
        @set_time_limit(300);
        $tarih = date('Y-m-d_H-i');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        if ($tur === 'veritabani') {
            header('Content-Type: application/sql; charset=utf-8');
            header("Content-Disposition: attachment; filename=\"splendora-veritabani-$tarih.sql\"");
            veritabani_yedekle($db, fopen('php://output', 'w'));
            exit;
        }
        if (!class_exists('ZipArchive')) {
            $hata = 'Sunucuda zip desteği yok; görselleri FTP / dosya yöneticisiyle indirin.';
        } else {
            $gecici = tempnam(sys_get_temp_dir(), 'spl');
            $zip = new ZipArchive();
            $zip->open($gecici, ZipArchive::OVERWRITE);
            $kok = realpath(__DIR__ . '/uploads');
            if ($kok) {
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($kok, FilesystemIterator::SKIP_DOTS));
                foreach ($it as $dosya) {
                    if ($dosya->isFile()) $zip->addFile($dosya->getPathname(), 'uploads/' . str_replace('\\', '/', substr($dosya->getPathname(), strlen($kok) + 1)));
                }
            }
            if ($zip->numFiles === 0) $zip->addFromString('uploads/BOS.txt', 'uploads klasöründe dosya yok.');
            $zip->close();
            header('Content-Type: application/zip');
            header("Content-Disposition: attachment; filename=\"splendora-gorseller-$tarih.zip\"");
            header('Content-Length: ' . filesize($gecici));
            readfile($gecici);
            unlink($gecici);
            exit;
        }
    }
}

// Özet bilgiler
$surucu = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
$tablo_sayisi = $surucu === 'mysql'
    ? count($db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll())
    : (int)$db->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchColumn();
$gorsel_boyut = 0; $gorsel_sayi = 0;
if (is_dir(__DIR__ . '/uploads')) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/uploads', FilesystemIterator::SKIP_DOTS)) as $d) {
        if ($d->isFile()) { $gorsel_boyut += $d->getSize(); $gorsel_sayi++; }
    }
}
$siparis_sayi = (int)$db->query("SELECT COUNT(*) FROM siparisler")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Yedek</title>
    <meta name="robots" content="noindex, nofollow">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .uyari { border-radius: 12px; padding: 12px 16px; font-size: 13px; margin-bottom: 18px; background: #fef2f2; color: var(--danger); }
        .bilgi { font-size: 12px; color: var(--muted); margin: 0 0 18px; line-height: 1.7; background: var(--white); border: 1px solid var(--border); border-radius: 14px; padding: 14px 18px; }
        .bilgi strong { color: #4a2f2c; }
        .yedek-izgara { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; max-width: 900px; }
        .yedek-kart { background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 22px; }
        .yedek-kart h3 { font-family: 'Playfair Display', serif; font-weight: 400; font-size: 18px; margin: 0 0 6px; color: #4a2f2c; }
        .yedek-kart p { font-size: 12px; color: var(--muted); margin: 0 0 14px; line-height: 1.6; }
        .yedek-kart .ikon { font-size: 26px; color: var(--rose-dark); margin-bottom: 10px; }
        .yedek-kart input[type=password] { width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; font-family: inherit; font-size: 13px; margin-bottom: 10px; box-sizing: border-box; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 10px 16px; border-radius: 10px; border: 1px solid #4a2f2c; background: #4a2f2c; color: #fff; font-family: inherit; font-size: 11px; font-weight: 600; letter-spacing: 1px; cursor: pointer; }
        @media (max-width: 760px) { .yedek-izgara { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php $aktif_admin = 'yedek'; include 'admin_menu.php'; ?>
<div class="main">
    <div class="topbar"><h1 class="topbar-title">Yedek İndir</h1></div>
    <div class="content">
        <?php if ($hata): ?><div class="uyari"><?= htmlspecialchars($hata) ?></div><?php endif; ?>
        <p class="bilgi"><i class="fas fa-shield-alt"></i> Düzenli yedek almanızı öneririz (örneğin haftada bir ve her büyük değişiklikten önce).
            Yedek dosyası <strong>müşteri adları, adresleri ve siparişleri</strong> içerir: bilgisayarınızda ya da şifreli bir bulut klasöründe saklayın, kimseyle paylaşmayın.
            Tam yedek için ikisini de indirin: veritabanı ürünleri ve siparişleri, görseller ise ürün fotoğraflarını içerir.</p>
        <div class="yedek-izgara">
            <?php foreach (['veritabani' => ['fa-database', 'Veritabanı (.sql)', "$tablo_sayisi tablo · $siparis_sayi sipariş. phpMyAdmin'de “İçe aktar” ile geri yüklenir."],
                            'gorseller' => ['fa-images', 'Ürün görselleri (.zip)', $gorsel_sayi . ' dosya · ' . number_format($gorsel_boyut / 1048576, 1, ',', '.') . ' MB. Geri yüklemek için zipi açıp uploads klasörünü sitenin içine koyun.']] as $tur => [$ikon, $baslik, $acik]): ?>
                <form method="POST" class="yedek-kart">
                    <?= csrf_input() ?>
                    <input type="hidden" name="tur" value="<?= $tur ?>">
                    <div class="ikon"><i class="fas <?= $ikon ?>"></i></div>
                    <h3><?= $baslik ?></h3>
                    <p><?= htmlspecialchars($acik) ?></p>
                    <input type="password" name="sifre" required placeholder="Yönetici şifreniz" autocomplete="current-password" aria-label="Yönetici şifresi">
                    <button type="submit" class="btn"><i class="fas fa-download"></i> İndir</button>
                </form>
            <?php endforeach; ?>
        </div>
    </div>
</div>
</body>
</html>
