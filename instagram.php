<?php
/**
 * Splendora — Instagram galerisi yardımcıları (tablo: instagram_galeri, yönetim: instagram_galeri.php).
 * Instagram'dan otomatik çekim yoktur (hesap anahtarı gerektirir); fotoğraflar panelden yüklenir.
 */
const INSTAGRAM_ANASAYFA_SAYI = 8;   // ana sayfada en fazla
const INSTAGRAM_MAKS = 40;           // galeride en fazla kayıt

/** Ana sayfada gösterilecek fotoğraflar (ürün silinmişse ürün bağlantısı düşer) */
function instagram_vitrin(PDO $db, int $sayi = INSTAGRAM_ANASAYFA_SAYI): array
{
    try {
        $s = $db->prepare("SELECT g.galeri_id, g.gorsel, g.link, g.aciklama, u.urun_id, u.urun_adi
                           FROM instagram_galeri g LEFT JOIN urunler u ON u.urun_id = g.urun_id
                           WHERE g.aktif = 1 ORDER BY g.sira, g.galeri_id DESC LIMIT " . max(1, $sayi));
        $s->execute();
        return $s->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];   // tablo henüz yok: bölüm gösterilmez
    }
}

/** Gönderi adresi yalnızca instagram.com olabilir; boş → '', geçersiz → null */
function instagram_gonderi_link(string $girdi): ?string
{
    $girdi = trim($girdi);
    if ($girdi === '') return '';
    if (!preg_match('#^https?://#i', $girdi)) $girdi = 'https://' . $girdi;
    $p = parse_url($girdi);
    $host = strtolower($p['host'] ?? '');
    if (!in_array($host, ['instagram.com', 'www.instagram.com'], true) || preg_match('/[\s"\'<>]/', $girdi) || mb_strlen($girdi) > 255) return null;
    return 'https://www.instagram.com' . ($p['path'] ?? '/');
}

/** Profil adresinden kullanıcı adı: https://www.instagram.com/splendora.taki/ → splendora.taki */
function instagram_kullanici(string $profil): string
{
    return preg_match('#instagram\.com/([A-Za-z0-9._]{1,30})#', $profil, $m) ? $m[1] : '';
}
