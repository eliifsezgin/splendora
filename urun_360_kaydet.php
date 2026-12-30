<?php
/**
 * Splendora — Admin: 360° kareleri kaydetme ucu (urun_360.php sayfası çağırır, JSON döner).
 * islem=basla  → geçici klasörü hazırlar
 * islem=kare   → kare[] dosyaları + sira[] numaraları (her istekte en fazla 20)
 * islem=bitir  → kare_sayisi kadar kare geldiyse eskisinin yerine geçirir
 * islem=sil    → 360° görüntüyü kaldırır
 * Her kare sunucuda yeniden kodlanır (WEBP); dosya adını sunucu belirler.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
require_once 'donen360.php';

header('Content-Type: application/json; charset=utf-8');
function cevap(bool $ok, array $ek = [], int $kod = 200): never
{
    http_response_code($kod);
    echo json_encode(['ok' => $ok] + $ek, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') cevap(false, ['hata' => 'Yalnızca POST.'], 405);
csrf_dogrula();

$id = (int)($_POST['id'] ?? 0);
$var = $db->prepare("SELECT COUNT(*) FROM urunler WHERE urun_id = ?");
$var->execute([$id]);
if ($id <= 0 || !$var->fetchColumn()) cevap(false, ['hata' => 'Ürün bulunamadı.'], 404);

$gecici = DONEN_KLASOR . $id . '_yeni';
$islem = $_POST['islem'] ?? '';

if ($islem === 'basla') {
    donen_klasor_sil($gecici);
    if (!is_dir(DONEN_KLASOR)) mkdir(DONEN_KLASOR, 0755, true);
    mkdir($gecici, 0755, true);
    cevap(true);
}

if ($islem === 'kare') {
    if (!is_dir($gecici)) cevap(false, ['hata' => 'Önce yüklemeyi başlatın.'], 409);
    $dosyalar = $_FILES['kare'] ?? null;
    $siralar = $_POST['sira'] ?? [];
    if (!$dosyalar || !is_array($dosyalar['tmp_name']) || !is_array($siralar) || count($siralar) !== count($dosyalar['tmp_name'])) {
        cevap(false, ['hata' => 'Kare bilgisi eksik.'], 400);
    }
    $kaydedilen = 0;
    foreach ($dosyalar['tmp_name'] as $i => $tmp) {
        $sira = (int)$siralar[$i];
        if ($sira < 0 || $sira >= DONEN_EN_COK) cevap(false, ['hata' => 'Geçersiz kare numarası.'], 400);
        if (($dosyalar['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $dosyalar['size'][$i] > 3 * 1024 * 1024) {
            cevap(false, ['hata' => 'Kare yüklenemedi (' . ($sira + 1) . ').'], 400);
        }
        $bilgi = @getimagesize($tmp);
        if (!$bilgi || !in_array($bilgi['mime'], ['image/webp', 'image/jpeg', 'image/png'], true)
            || $bilgi[0] > DONEN_AZAMI_KENAR || $bilgi[1] > DONEN_AZAMI_KENAR || $bilgi[0] < 64 || $bilgi[1] < 64) {
            cevap(false, ['hata' => 'Geçersiz görüntü (' . ($sira + 1) . ').'], 400);
        }
        $resim = @imagecreatefromstring(file_get_contents($tmp));
        if (!$resim) cevap(false, ['hata' => 'Görüntü okunamadı (' . ($sira + 1) . ').'], 400);
        imagewebp($resim, sprintf('%s/%03d.webp', $gecici, $sira), 82);
        imagedestroy($resim);
        $kaydedilen++;
    }
    cevap(true, ['kaydedilen' => $kaydedilen]);
}

if ($islem === 'bitir') {
    $sayi = (int)($_POST['kare_sayisi'] ?? 0);
    if ($sayi < DONEN_EN_AZ || $sayi > DONEN_EN_COK) cevap(false, ['hata' => 'Kare sayısı ' . DONEN_EN_AZ . '–' . DONEN_EN_COK . ' arasında olmalı.'], 400);
    for ($i = 0; $i < $sayi; $i++) {
        if (!is_file(sprintf('%s/%03d.webp', $gecici, $i))) cevap(false, ['hata' => 'Eksik kare: ' . ($i + 1) . '. Yeniden deneyin.'], 409);
    }
    // fazladan kalan kareleri at
    foreach (glob($gecici . '/*.webp') as $f) { if ((int)basename($f, '.webp') >= $sayi) unlink($f); }
    [$en, $boy] = getimagesize($gecici . '/000.webp');

    $hedef = DONEN_KLASOR . $id;
    $eski = DONEN_KLASOR . $id . '_eski';
    donen_klasor_sil($eski);
    if (is_dir($hedef)) rename($hedef, $eski);
    rename($gecici, $hedef);
    donen_klasor_sil($eski);

    $db->beginTransaction();
    $db->prepare("DELETE FROM urun_360 WHERE urun_id = ?")->execute([$id]);
    $db->prepare("INSERT INTO urun_360 (urun_id, kare_sayisi, en, boy, surum, guncelleme) VALUES (?, ?, ?, ?, ?, ?)")
       ->execute([$id, $sayi, $en, $boy, time(), date('Y-m-d H:i:s')]);
    $db->commit();
    cevap(true, ['kare_sayisi' => $sayi]);
}

if ($islem === 'sil') {
    donen_sil($db, $id);
    cevap(true);
}

cevap(false, ['hata' => 'Bilinmeyen işlem.'], 400);
