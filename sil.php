<?php
/**
 * Splendora — Ürün silme
 * Yalnızca giriş yapmış admin, POST isteği ve geçerli güvenlik anahtarı ile çalışır.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';

// Silme işleminden sonra dönülecek sayfa (yalnızca izin verilen sayfalar)
$izinli_sayfalar = ['index.php', 'urun_listele.php'];
$geri = in_array($_POST['geri'] ?? '', $izinli_sayfalar, true) ? $_POST['geri'] : 'index.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $geri");
    exit;
}

csrf_dogrula();

$silinecek_id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if (!$silinecek_id) {
    header("Location: $geri");
    exit;
}

try {
    $silindi = urun_sil($db, $silinecek_id);
    header("Location: $geri?mesaj=" . ($silindi ? 'silindi' : 'siparisli'));
    exit;
} catch (PDOException $e) {
    error_log('Ürün silme hatası: ' . $e->getMessage());
    http_response_code(500);
    echo "Ürün silinirken bir hata oluştu.";
}
