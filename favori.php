<?php
/**
 * Splendora — üyenin favorileri (hesapta saklanır; tarayıcıdaki liste bununla eşitlenir).
 *   GET                                   → {"giris":true,"favoriler":[3,9,...]}
 *   POST islem=ekle|cikar  id=…           → güncel liste
 *   POST islem=birlestir   ids=[…] (JSON) → tarayıcıdaki liste hesaba eklenir, birleşik liste döner (ilk eşitleme)
 * Giriş yoksa {"giris":false}. POST'lar güvenlik anahtarı ister.
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'uye.php';

const FAVORI_SINIR = 200;
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$uye = aktif_uye($db);
if (!$uye) { echo json_encode(['giris' => false]); exit; }
$uid = (int)$uye['uye_id'];

/** Satışta olan (silinmemiş) ürünlerden geçerli id'ler */
function gecerli_idler(PDO $db, array $idler): array
{
    $idler = array_values(array_unique(array_filter(array_map('intval', $idler), fn($i) => $i > 0)));
    if (!$idler) return [];
    $q = $db->prepare("SELECT urun_id FROM urunler WHERE urun_id IN (" . implode(',', array_fill(0, count($idler), '?')) . ")");
    $q->execute($idler);
    return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
}
function favori_listesi(PDO $db, int $uid): array
{
    $q = $db->prepare("SELECT f.urun_id FROM uye_favoriler f JOIN urunler u ON u.urun_id = f.urun_id WHERE f.uye_id = ? ORDER BY f.eklenme, f.urun_id");
    $q->execute([$uid]);
    return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
}
function favori_ekle(PDO $db, int $uid, array $idler): void
{
    $var = favori_listesi($db, $uid);
    $yer = FAVORI_SINIR - count($var);
    $e = $db->prepare("INSERT INTO uye_favoriler (uye_id, urun_id, eklenme) VALUES (?, ?, ?)");
    foreach (array_diff(gecerli_idler($db, $idler), $var) as $id) {
        if ($yer-- <= 0) break;
        try { $e->execute([$uid, $id, date('Y-m-d H:i:s')]); } catch (PDOException $x) { /* aynı anda eklendiyse */ }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(csrf_token(), (string)($_POST['csrf_token'] ?? ''))) { http_response_code(403); echo json_encode(['hata' => 'Sayfayı yenileyip tekrar deneyin.']); exit; }
    $islem = $_POST['islem'] ?? '';
    if ($islem === 'ekle') favori_ekle($db, $uid, [(int)($_POST['id'] ?? 0)]);
    elseif ($islem === 'cikar') $db->prepare("DELETE FROM uye_favoriler WHERE uye_id = ? AND urun_id = ?")->execute([$uid, (int)($_POST['id'] ?? 0)]);
    elseif ($islem === 'birlestir') {
        $ids = json_decode((string)($_POST['ids'] ?? '[]'), true);
        favori_ekle($db, $uid, is_array($ids) ? array_slice($ids, 0, FAVORI_SINIR) : []);
    } else { http_response_code(400); echo json_encode(['hata' => 'Geçersiz işlem']); exit; }
}
echo json_encode(['giris' => true, 'favoriler' => favori_listesi($db, $uid)]);
