<?php
/**
 * Splendora — "Stok gelince haber ver" kaydı (ürün sayfasındaki form, JSON döner).
 * POST: csrf_token, urun_id, secenek_id (0 = ürünün kendisi), email
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'uye.php';

const TALEP_SINIRI = 10;   // oturum başına saatte en fazla 10 kayıt

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
$cevap = function (bool $ok, string $mesaj, int $kod = 200) {
    http_response_code($kod);
    exit(json_encode(['ok' => $ok, 'mesaj' => $mesaj], JSON_UNESCAPED_UNICODE));
};
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $cevap(false, 'Geçersiz istek.', 405);
csrf_dogrula();

$_SESSION['stok_talepleri'] = array_filter($_SESSION['stok_talepleri'] ?? [], fn($t) => $t > time() - 3600);
if (count($_SESSION['stok_talepleri']) >= TALEP_SINIRI) $cevap(false, 'Çok fazla talep gönderdiniz. Lütfen daha sonra tekrar deneyin.', 429);

$urun_id = (int)($_POST['urun_id'] ?? 0);
$secenek_id = max(0, (int)($_POST['secenek_id'] ?? 0));
$email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) $cevap(false, 'Geçerli bir e-posta adresi girin.', 400);

$u = $db->prepare("SELECT urun_id, stok FROM urunler WHERE urun_id = ?");
$u->execute([$urun_id]);
$urun = $u->fetch(PDO::FETCH_ASSOC);
if (!$urun) $cevap(false, 'Ürün bulunamadı.', 404);

if ($secenek_id) {
    $s = $db->prepare("SELECT stok FROM urun_secenekleri WHERE secenek_id = ? AND urun_id = ?");
    $s->execute([$secenek_id, $urun_id]);
    $stok = $s->fetchColumn();
    if ($stok === false) $cevap(false, 'Seçtiğiniz ölçü bulunamadı.', 400);
    if ((int)$stok > 0) $cevap(false, 'Bu ölçü şu an stokta; hemen sepetinize ekleyebilirsiniz.', 409);
} elseif ((int)$urun['stok'] > 0) {
    $cevap(false, 'Bu ürün şu an stokta; hemen sepetinize ekleyebilirsiniz.', 409);
}

$_SESSION['stok_talepleri'][] = time();
$var = $db->prepare("SELECT talep_id, bildirildi FROM stok_talepleri WHERE urun_id = ? AND secenek_id = ? AND email = ?");
$var->execute([$urun_id, $secenek_id, $email]);
$onceki = $var->fetch(PDO::FETCH_ASSOC);
$uye = aktif_uye($db);
if ($onceki) {
    // Daha önce haber verildiyse talep yeniden açılır
    if ($onceki['bildirildi'] !== null) {
        $db->prepare("UPDATE stok_talepleri SET bildirildi = NULL, tarih = ? WHERE talep_id = ?")->execute([date('Y-m-d H:i:s'), $onceki['talep_id']]);
    }
} else {
    $db->prepare("INSERT INTO stok_talepleri (urun_id, secenek_id, email, uye_id, tarih) VALUES (?, ?, ?, ?, ?)")
       ->execute([$urun_id, $secenek_id, $email, $uye ? (int)$uye['uye_id'] : null, date('Y-m-d H:i:s')]);
}
$cevap(true, 'Tamam! Stoğa girdiğinde ' . $email . ' adresine haber vereceğiz.');
