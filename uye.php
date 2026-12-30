<?php
/**
 * Splendora — Müşteri hesabı (üyelik) yardımcıları.
 * guvenlik.php'den sonra dahil edilir (oturum açık olmalı).
 *
 * - aktif_uye($db):        giriş yapmış üyenin satırı ya da null
 * - uye_oturum_ac($uye):   girişi oturuma yazar (oturum kimliği yenilenir)
 * - uye_kontrol($db):      giriş yoksa uye_giris.php'ye yönlendirir
 * - guvenli_donus($yol):   girişten sonra gidilecek sayfa (yalnızca site içi)
 */

const UYE_SIFRE_EN_AZ   = 8;
require_once __DIR__ . '/giris_siniri.php';   // hatalı giriş sınırı (8 deneme / 15 dk, veritabanında)

/** Oturumu şifreye bağlayan kısa özet: şifre değişince diğer cihazlardaki oturumlar kapanır */
function uye_sifre_surumu(string $sifre_hash): string
{
    return substr(hash('sha256', $sifre_hash), 0, 16);
}

function aktif_uye(PDO $db): ?array
{
    static $onbellek = [];
    $id = (int)($_SESSION['uye_id'] ?? 0);
    if ($id <= 0) return null;
    if (!array_key_exists($id, $onbellek)) {
        try {
            $s = $db->prepare("SELECT uye_id, ad, soyad, email, telefon, adres, il, ilce, kayit_tarihi, sifre FROM uyeler WHERE uye_id = ?");
            $s->execute([$id]);
            $satir = $s->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($satir) {
                $surum = uye_sifre_surumu($satir['sifre']);
                unset($satir['sifre']);
                if (!isset($_SESSION['uye_surum'])) $_SESSION['uye_surum'] = $surum;
                elseif (!hash_equals($_SESSION['uye_surum'], $surum)) $satir = null;   // şifre başka yerden değiştirildi
            }
            $onbellek[$id] = $satir;
        } catch (PDOException $e) {
            $onbellek[$id] = null;   // tablo henüz kurulmadı
        }
        if (!$onbellek[$id]) unset($_SESSION['uye_id'], $_SESSION['uye_surum']);   // hesap silinmiş ya da şifre değişmiş
    }
    return $onbellek[$id];
}

function uye_oturum_ac(array $uye): void
{
    session_regenerate_id(true);
    $_SESSION['uye_id'] = (int)$uye['uye_id'];
    if (!empty($uye['sifre'])) $_SESSION['uye_surum'] = uye_sifre_surumu($uye['sifre']);
    else unset($_SESSION['uye_surum']);
}

function uye_oturum_kapat(): void
{
    unset($_SESSION['uye_id'], $_SESSION['uye_surum']);
    session_regenerate_id(true);
}

/** Yalnızca site içindeki bir .php sayfasına dönüşe izin verir (açık yönlendirme olmasın). */
function guvenli_donus(?string $yol, string $varsayilan = 'hesap.php'): string
{
    $yol = (string)$yol;
    return preg_match('#^[a-z0-9_]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$#', $yol) ? $yol : $varsayilan;
}

function uye_kontrol(PDO $db): array
{
    $uye = aktif_uye($db);
    if (!$uye) {
        $su_an = basename($_SERVER['SCRIPT_NAME'] ?? 'hesap.php') . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
        header('Location: uye_giris.php?git=' . urlencode(guvenli_donus($su_an)));
        exit;
    }
    return $uye;
}

/**
 * Üyeliği siler (KVKK silme hakkı). Siparişler yasal saklama için kalır, yalnızca hesapla bağı kopar.
 * Favoriler ve şifre sıfırlama kayıtları üyeyle birlikte silinir; bekleyen stok bildirimleri silinir, bülten aboneliği sonlandırılır.
 */
function uye_hesabini_sil(PDO $db, int $uye_id, string $email): void
{
    $db->beginTransaction();
    try {
        $db->prepare("UPDATE siparisler SET uye_id = NULL WHERE uye_id = ?")->execute([$uye_id]);
        foreach (["DELETE FROM uye_favoriler WHERE uye_id = ?", "DELETE FROM uye_sifre_sifirlama WHERE uye_id = ?"] as $sql) $db->prepare($sql)->execute([$uye_id]);
        $db->prepare("DELETE FROM stok_talepleri WHERE uye_id = ? OR (LOWER(email) = LOWER(?) AND bildirildi IS NULL)")->execute([$uye_id, $email]);
        $db->prepare("UPDATE bulten_aboneleri SET durum = 'Ayrıldı', ayrilma = ? WHERE LOWER(email) = LOWER(?) AND durum = 'Aktif'")->execute([date('Y-m-d H:i:s'), $email]);
        $db->prepare("DELETE FROM uyeler WHERE uye_id = ?")->execute([$uye_id]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** Hatalı giriş sınırı: true → şu an yeni deneme yapılamaz. */
function uye_deneme_asildi(PDO $db, string $email): bool
{
    return giris_engelli($db, 'uye', $email);
}

function uye_hatali_deneme(PDO $db, string $email): void
{
    giris_kaydet($db, 'uye', $email);
}

/** Telefonu yalnızca rakam olarak döndürür; geçersizse ''. Boş bırakılabilir. */
function telefon_temizle(string $t): string
{
    $r = preg_replace('/\D/', '', $t);
    return (strlen($r) >= 10 && strlen($r) <= 13) ? $r : '';
}
