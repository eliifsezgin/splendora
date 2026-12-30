<?php
/**
 * Splendora — 360° ürün görüntüsü yardımcıları.
 * Kareler: uploads/360/<urun_id>/000.webp ... (videodan tarayıcıda çıkarılır, sunucuda yeniden kodlanır).
 */

const DONEN_KLASOR    = __DIR__ . '/uploads/360/';
const DONEN_EN_AZ     = 12;
const DONEN_EN_COK    = 120;
const DONEN_AZAMI_KENAR = 1600;

/** Ürünün 360° bilgisi ya da null. */
function donen_bilgi(PDO $db, int $urun_id): ?array
{
    try {
        $s = $db->prepare("SELECT * FROM urun_360 WHERE urun_id = ?");
        $s->execute([$urun_id]);
        $r = $s->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { return null; }   // tablo henüz yok
    if (!$r || !is_file(DONEN_KLASOR . $urun_id . '/000.webp')) return null;
    return $r;
}

/** Görüntüleyiciye verilecek ayarlar (JSON'a çevrilir). */
function donen_ayar(array $b): array
{
    return [
        'kok'   => 'uploads/360/' . (int)$b['urun_id'] . '/',
        'sayi'  => (int)$b['kare_sayisi'],
        'en'    => (int)$b['en'],
        'boy'   => (int)$b['boy'],
        'surum' => (int)$b['surum'],
    ];
}

/** Ana sayfa için: 360° görüntüsü olan, stokta, en son güncellenen ürün. */
function donen_one_cikan(PDO $db): ?array
{
    try {
        $r = $db->query("SELECT u.urun_id, u.urun_adi, u.fiyat, u.indirimli_fiyat, u.kategori_id, d.kare_sayisi, d.en, d.boy, d.surum
                         FROM urun_360 d JOIN urunler u ON u.urun_id = d.urun_id
                         WHERE u.stok > 0 ORDER BY d.guncelleme DESC, d.urun_id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { return null; }
    return ($r && is_file(DONEN_KLASOR . $r['urun_id'] . '/000.webp')) ? $r : null;
}

/** Bir klasörü içindekilerle siler (yalnızca uploads/360 altında). */
function donen_klasor_sil(string $yol): void
{
    $gercek = realpath($yol);
    $kok = realpath(DONEN_KLASOR);
    if (!$gercek || !$kok || !str_starts_with($gercek, $kok . DIRECTORY_SEPARATOR)) return;
    foreach (glob($gercek . '/*') ?: [] as $f) { is_dir($f) ? donen_klasor_sil($f) : @unlink($f); }
    @rmdir($gercek);
}

/** Ürünün 360° görüntüsünü tamamen kaldırır. */
function donen_sil(PDO $db, int $urun_id): void
{
    try { $db->prepare("DELETE FROM urun_360 WHERE urun_id = ?")->execute([$urun_id]); } catch (PDOException $e) {}
    donen_klasor_sil(DONEN_KLASOR . $urun_id);
    donen_klasor_sil(DONEN_KLASOR . $urun_id . '_yeni');
}
