<?php
/**
 * Splendora — ödeme sayfasındaki hediye çeki "Uygula" düğmesi: kodu ve kalan bakiyeyi önceden gösterir.
 * POST: csrf_token, kod → JSON {ok, kod, bakiye, son_kullanma, mesaj}. Asıl düşüm siparis.php'de yapılır.
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'hediye_ceki_ayar.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['ok' => false, 'mesaj' => 'Geçersiz istek.']));
}
csrf_dogrula();
$cevap = fn(bool $ok, string $mesaj, array $ek = []) => exit(json_encode(['ok' => $ok, 'mesaj' => $mesaj] + $ek, JSON_UNESCAPED_UNICODE));

// Kod tahminine karşı: hatalı denemeleri say
$_SESSION['hcek_hatalari'] = array_filter($_SESSION['hcek_hatalari'] ?? [], fn($t) => $t > time() - 600);
if (count($_SESSION['hcek_hatalari']) >= HCEK_DENEME_SINIRI) {
    $cevap(false, 'Çok fazla deneme yaptınız. Lütfen birkaç dakika sonra tekrar deneyin.');
}
$kod = hcek_kod_temizle((string)($_POST['kod'] ?? ''));
if ($kod === '') $cevap(false, 'Hediye çeki kodunu yazın.');
$cek = hcek_bul($db, $kod);
$hata = hcek_kullanim_hatasi($cek);
if ($hata !== '') {
    if (!$cek) $_SESSION['hcek_hatalari'][] = time();
    $cevap(false, $hata);
}
$cevap(true, 'Hediye çeki uygulandı.', [
    'kod'          => $cek['kod'],
    'kod_yazi'     => hcek_kod_yaz($cek['kod']),
    'bakiye'       => (float)$cek['bakiye'],
    'son_kullanma' => date('d.m.Y', strtotime($cek['son_kullanma'])),
]);
