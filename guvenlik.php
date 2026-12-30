<?php
/**
 * Splendora — Ortak güvenlik yardımcıları (admin sayfaları için)
 *
 * - admin_kontrol(): giriş yapılmamışsa login.php'ye yönlendirir
 * - csrf_input():    formlara eklenecek gizli güvenlik anahtarı alanı
 * - csrf_dogrula():  POST ile gelen anahtarı kontrol eder
 * - urun_sil():      ürünü ve uploads/ içindeki görselini birlikte siler
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function admin_kontrol(): void
{
    header('X-Robots-Tag: noindex, nofollow');   // admin sayfaları arama motorlarında çıkmasın
    if (empty($_SESSION['admin_giris'])) {
        header("Location: login.php");
        exit;
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_input(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

/** Anahtar yoksa veya yanlışsa isteği durdurur. */
function csrf_dogrula(): void
{
    $gelen = $_POST['csrf_token'] ?? '';
    if (!is_string($gelen) || !hash_equals(csrf_token(), $gelen)) {
        http_response_code(403);
        exit('Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.');
    }
}

/**
 * Ürün görselini doğrulayıp uploads/ klasörüne kaydeder.
 * Dosya uzantısı yüklenen dosyanın adından değil, gerçek içeriğinden belirlenir;
 * böylece resim gibi görünen bir .php dosyası sunucuya yerleştirilemez.
 *
 * @return array{ad: string, hata: string}  ad: kaydedilen dosya adı, hata: boşsa başarılı
 */
function gorsel_yukle(array $dosya): array
{
    $izinli = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    if (($dosya['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ad' => '', 'hata' => 'Görsel yüklenirken bir hata oluştu. (Hata kodu: ' . ($dosya['error'] ?? '?') . ')'];
    }
    if ($dosya['size'] > 5 * 1024 * 1024) {
        return ['ad' => '', 'hata' => 'Görsel dosyası 5 MB\'dan büyük olamaz.'];
    }

    $mime = mime_content_type($dosya['tmp_name']);
    if (!isset($izinli[$mime]) || @getimagesize($dosya['tmp_name']) === false) {
        return ['ad' => '', 'hata' => 'Geçersiz dosya türü! Yalnızca JPG, PNG ve WEBP görseller yüklenebilir.'];
    }

    $klasor = __DIR__ . '/uploads/';
    if (!is_dir($klasor)) {
        mkdir($klasor, 0755, true);
    }

    $ad = 'urun_' . uniqid() . '.' . $izinli[$mime];
    if (!move_uploaded_file($dosya['tmp_name'], $klasor . $ad)) {
        return ['ad' => '', 'hata' => 'Görsel kaydedilemedi. Klasör izinlerini kontrol edin.'];
    }
    return ['ad' => $ad, 'hata' => ''];
}

/** uploads/ içindeki bir görseli siler (yalnızca o klasörde). */
function gorsel_sil(?string $ad): void
{
    if ($ad) {
        $yol = __DIR__ . '/uploads/' . basename($ad);
        if (is_file($yol)) {
            unlink($yol);
        }
    }
}

/**
 * Siparişlerde geçen bir ürün silinemez (sipariş geçmişi bozulmasın diye);
 * bu durumda false döner. Böyle ürünler "Stokta Yok" yapılarak satıştan kaldırılır.
 */
function urun_sil(PDO $db, int $urun_id): bool
{
    $siparisli = $db->prepare("SELECT COUNT(*) FROM siparis_detaylari WHERE urun_id = ?");
    $siparisli->execute([$urun_id]);
    if ($siparisli->fetchColumn() > 0) {
        return false;
    }

    $sorgu = $db->prepare("SELECT gorsel FROM urunler WHERE urun_id = ?");
    $sorgu->execute([$urun_id]);
    $gorsel = $sorgu->fetchColumn();

    // Ek fotoğraflar (tablo henüz kurulmadıysa atlanır)
    $ek_gorseller = [];
    try {
        $ek = $db->prepare("SELECT gorsel FROM urun_gorselleri WHERE urun_id = ?");
        $ek->execute([$urun_id]);
        $ek_gorseller = $ek->fetchAll(PDO::FETCH_COLUMN);
        $db->prepare("DELETE FROM urun_gorselleri WHERE urun_id = ?")->execute([$urun_id]);
    } catch (PDOException $e) { /* tablo yok */ }
    try {
        $db->prepare("DELETE FROM urun_secenekleri WHERE urun_id = ?")->execute([$urun_id]);
    } catch (PDOException $e) { /* tablo yok */ }
    require_once __DIR__ . '/donen360.php';
    donen_sil($db, $urun_id);   // 360° kareleri ve kaydı
    require_once __DIR__ . '/yorum_foto.php';
    yorum_foto_sil($db, 0, $urun_id);   // yorum fotoğrafları (yorumlar CASCADE ile silinir)

    $db->prepare("DELETE FROM urunler WHERE urun_id = ?")->execute([$urun_id]);

    gorsel_sil($gorsel);
    foreach ($ek_gorseller as $g) gorsel_sil($g);
    return true;
}
