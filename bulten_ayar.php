<?php
/**
 * Splendora — e-bülten ortak tanımları (alt bilgi formu, bulten.php, admin listesi).
 */
const BULTEN_RIZA_METNI = 'Yeni koleksiyon, kampanya ve indirimlerden e-posta ile haberdar olmak için ticari elektronik ileti almayı kabul ediyorum.';
const BULTEN_SINIR = 5;   // oturum başına saatte en fazla 5 kayıt denemesi

/** Abonelikten çıkma bağlantısı (her e-postanın altına konur) */
function bulten_cikis_linki(string $anahtar): string
{
    $kok = isset($_SERVER['HTTP_HOST']) ? 'http://' . $_SERVER['HTTP_HOST'] . '/' : '';
    return $kok . 'bulten.php?cikis=' . rawurlencode($anahtar);
}

/** Abone ekler / ayrılmış aboneyi yeniden etkinleştirir. Dönüş: 'yeni' | 'zaten' | 'geri' */
function bulten_abone_ekle(PDO $db, string $email, string $kaynak = 'alt_bilgi'): string
{
    $q = $db->prepare("SELECT abone_id, durum FROM bulten_aboneleri WHERE email = ?");
    $q->execute([$email]);
    $var = $q->fetch(PDO::FETCH_ASSOC);
    $simdi = date('Y-m-d H:i:s');
    if ($var && $var['durum'] === 'Aktif') return 'zaten';
    if ($var) {
        $db->prepare("UPDATE bulten_aboneleri SET durum = 'Aktif', ayrilma = NULL, kayit = ?, kaynak = ?, riza_metni = ? WHERE abone_id = ?")
           ->execute([$simdi, $kaynak, BULTEN_RIZA_METNI, $var['abone_id']]);
        return 'geri';
    }
    $db->prepare("INSERT INTO bulten_aboneleri (email, durum, cikis_anahtari, kaynak, riza_metni, kayit) VALUES (?, 'Aktif', ?, ?, ?, ?)")
       ->execute([$email, bin2hex(random_bytes(16)), $kaynak, BULTEN_RIZA_METNI, $simdi]);
    return 'yeni';
}
