<?php
/**
 * Splendora — Yorum fotoğrafları
 * Müşterinin yüklediği fotoğraf GD ile yeniden çizilir (en fazla 1400 px, WEBP):
 * böylece konum (GPS) gibi EXIF bilgileri silinir, dosyanın içine gömülmüş başka veri de taşınmaz.
 * Tablo: yorum_fotolari (foto_id, yorum_id → yorumlar CASCADE, gorsel, sira)
 */
const YORUM_FOTO_SINIR = 3;                   // yorum başına
const YORUM_FOTO_BOYUT = 8 * 1024 * 1024;     // dosya başına
const YORUM_FOTO_KENAR = 1400;                // uzun kenar (px)
const YORUM_FOTO_PIKSEL = 40000000;           // çok büyük görselleri reddet (bellek)

/** $_FILES['fotolar'] gibi çoklu alanı dosya listesine çevirir (boş seçimler atlanır) */
function yorum_foto_dosyalari($alan): array
{
    $sonuc = [];
    if (!is_array($alan) || !is_array($alan['name'] ?? null)) return $sonuc;
    foreach ($alan['name'] as $i => $ad) {
        if (($alan['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $sonuc[] = ['name' => (string)$ad, 'tmp_name' => (string)($alan['tmp_name'][$i] ?? ''),
                    'error' => (int)($alan['error'][$i] ?? UPLOAD_ERR_NO_FILE), 'size' => (int)($alan['size'][$i] ?? 0)];
    }
    return $sonuc;
}

/** Tek fotoğrafı denetler, küçültüp WEBP olarak uploads/ altına yazar → ['ad' => dosya adı, 'hata' => ''] */
function yorum_foto_kaydet(array $dosya): array
{
    $hata = fn(string $m) => ['ad' => '', 'hata' => $m];
    if (($dosya['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return $hata(in_array($dosya['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'Fotoğraf çok büyük (en fazla 8 MB).' : 'Fotoğraf yüklenemedi, lütfen tekrar deneyin.');
    }
    $tmp = $dosya['tmp_name'] ?? '';
    if (!is_uploaded_file($tmp)) return $hata('Fotoğraf yüklenemedi, lütfen tekrar deneyin.');
    if (($dosya['size'] ?? 0) > YORUM_FOTO_BOYUT) return $hata('Fotoğraf çok büyük (en fazla 8 MB).');

    $bilgi = @getimagesize($tmp);
    $turler = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'];
    if (!$bilgi || !isset($turler[$bilgi[2]])) return $hata('Yalnızca JPG, PNG ve WEBP fotoğraflar yüklenebilir.');
    [$g, $y] = $bilgi;
    if ($g < 200 || $y < 200) return $hata('Fotoğraf çok küçük (en az 200 × 200 piksel).');
    if ($g * $y > YORUM_FOTO_PIKSEL) return $hata('Fotoğrafın çözünürlüğü çok yüksek; lütfen daha küçük bir fotoğraf seçin.');

    $kaynak = @$turler[$bilgi[2]]($tmp);
    if (!$kaynak) return $hata('Fotoğraf okunamadı; dosya bozuk olabilir.');

    // Telefon fotoğraflarının yönü (EXIF Orientation) — yeniden çizerken EXIF kaybolacağı için önce uygulanır
    if ($bilgi[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $yon = (int)(@exif_read_data($tmp)['Orientation'] ?? 1);
        $aci = [3 => 180, 6 => -90, 8 => 90][$yon] ?? 0;
        if ($aci) { $dondu = imagerotate($kaynak, $aci, 0); if ($dondu) { imagedestroy($kaynak); $kaynak = $dondu; } }
    }
    $g = imagesx($kaynak); $y = imagesy($kaynak);
    $oran = min(1, YORUM_FOTO_KENAR / max($g, $y));
    $yg = max(1, (int)round($g * $oran)); $yy = max(1, (int)round($y * $oran));
    $hedef = imagecreatetruecolor($yg, $yy);
    imagefill($hedef, 0, 0, imagecolorallocate($hedef, 255, 255, 255));   // saydam PNG'ler beyaz zemine
    imagecopyresampled($hedef, $kaynak, 0, 0, 0, 0, $yg, $yy, $g, $y);
    imagedestroy($kaynak);

    $klasor = __DIR__ . '/uploads/';
    if (!is_dir($klasor)) mkdir($klasor, 0755, true);
    $ad = 'yorum_' . bin2hex(random_bytes(8)) . '.webp';
    $tamam = imagewebp($hedef, $klasor . $ad, 84);
    imagedestroy($hedef);
    return $tamam ? ['ad' => $ad, 'hata' => ''] : $hata('Fotoğraf kaydedilemedi.');
}

/** yorum_id listesi → [yorum_id => [gorsel, ...]] */
function yorum_fotolari(PDO $db, array $yorum_idler): array
{
    $yorum_idler = array_values(array_unique(array_map('intval', $yorum_idler)));
    if (!$yorum_idler) return [];
    try {
        $q = $db->prepare("SELECT yorum_id, gorsel FROM yorum_fotolari WHERE yorum_id IN (" . implode(',', array_fill(0, count($yorum_idler), '?')) . ") ORDER BY sira, foto_id");
        $q->execute($yorum_idler);
    } catch (PDOException $e) { return []; }
    $sonuc = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $sonuc[(int)$r['yorum_id']][] = $r['gorsel'];
    return $sonuc;
}

/** Bir yorumun (ya da bir ürünün tüm yorumlarının) fotoğraflarını kayıt ve dosyalarıyla siler */
function yorum_foto_sil(PDO $db, int $yorum_id = 0, int $urun_id = 0): void
{
    try {
        if ($yorum_id) {
            $q = $db->prepare("SELECT gorsel FROM yorum_fotolari WHERE yorum_id = ?"); $q->execute([$yorum_id]);
            $dosyalar = $q->fetchAll(PDO::FETCH_COLUMN);
            $db->prepare("DELETE FROM yorum_fotolari WHERE yorum_id = ?")->execute([$yorum_id]);
        } elseif ($urun_id) {
            $q = $db->prepare("SELECT f.gorsel FROM yorum_fotolari f JOIN yorumlar y ON y.yorum_id = f.yorum_id WHERE y.urun_id = ?"); $q->execute([$urun_id]);
            $dosyalar = $q->fetchAll(PDO::FETCH_COLUMN);
            $db->prepare("DELETE FROM yorum_fotolari WHERE yorum_id IN (SELECT yorum_id FROM yorumlar WHERE urun_id = ?)")->execute([$urun_id]);
        } else {
            return;
        }
    } catch (PDOException $e) { return; }
    foreach ($dosyalar as $d) gorsel_sil($d);
}
