<?php
/**
 * Splendora — giriş denemesi sınırı (veritabanında tutulur; çerez silinerek atlatılamaz).
 * Hem e-posta adresi başına hem IP başına sayılır: biri tek hesaba, diğeri çok hesaba yapılan denemeleri durdurur.
 * Anahtarlar özetlenerek (sha256) saklanır; tabloda açık e-posta/IP durmaz.
 * Kullanım türleri: 'admin' (panel girişi), 'uye' (müşteri girişi / şifre değiştirme), 'sifirla' (şifre sıfırlama isteği).
 */

const GIRIS_SINIRLARI = [
    //          [kişi başına, IP başına, süre (sn)]
    'admin'   => [5, 20, 900],
    'uye'     => [8, 30, 900],
    'sifirla' => [3, 10, 3600],
];

function giris_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/** @return array{0:string,1:string} [kişi anahtarı, ip anahtarı] */
function giris_anahtarlari(string $tur, string $kim): array
{
    return [$tur . ':k:' . hash('sha256', mb_strtolower(trim($kim))), $tur . ':i:' . hash('sha256', giris_ip())];
}

/** Şu an yeni deneme yapılamıyorsa true */
function giris_engelli(PDO $db, string $tur, string $kim): bool
{
    [$k_sinir, $ip_sinir, $sure] = GIRIS_SINIRLARI[$tur];
    [$k, $ip] = giris_anahtarlari($tur, $kim);
    try {
        $q = $db->prepare("SELECT anahtar, COUNT(*) FROM giris_denemeleri WHERE anahtar IN (?, ?) AND tarih > ? GROUP BY anahtar");
        $q->execute([$k, $ip, date('Y-m-d H:i:s', time() - $sure)]);
        $say = $q->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) {
        return false;   // tablo yoksa engelleme
    }
    return ($say[$k] ?? 0) >= $k_sinir || ($say[$ip] ?? 0) >= $ip_sinir;
}

/** Hatalı deneme (ya da sıfırlama isteği) kaydı */
function giris_kaydet(PDO $db, string $tur, string $kim): void
{
    [$k, $ip] = giris_anahtarlari($tur, $kim);
    try {
        $e = $db->prepare("INSERT INTO giris_denemeleri (anahtar, tarih) VALUES (?, ?)");
        $simdi = date('Y-m-d H:i:s');
        $e->execute([$k, $simdi]);
        $e->execute([$ip, $simdi]);
        if (random_int(1, 50) === 1) $db->prepare("DELETE FROM giris_denemeleri WHERE tarih < ?")->execute([date('Y-m-d H:i:s', time() - 86400)]);
    } catch (PDOException $e) { /* tablo yoksa sessizce geç */ }
}

/** Başarılı girişte o kişinin hatalı denemeleri silinir (IP sayacı kalır) */
function giris_temizle(PDO $db, string $tur, string $kim): void
{
    [$k] = giris_anahtarlari($tur, $kim);
    try { $db->prepare("DELETE FROM giris_denemeleri WHERE anahtar = ?")->execute([$k]); } catch (PDOException $e) {}
}
