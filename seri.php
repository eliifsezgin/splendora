<?php
/**
 * Splendora — ürün serileri ("Sakura" gibi) ve ürün sayfası önerileri.
 */
const SERI_ONERI_SAYISI = 4;

/** Seri adını sadeleştirir: baş/son boşluk, çoklu boşluk; en fazla 50 karakter. Boşsa null. */
function seri_temizle(?string $s): ?string
{
    $s = trim(preg_replace('/\s+/u', ' ', (string)$s));
    return $s === '' ? null : mb_substr($s, 0, 50);
}

/** Panelde öneri listesi için kullanılan seri adları. */
function seri_listesi(PDO $db): array
{
    try {
        return $db->query("SELECT DISTINCT seri FROM urunler WHERE seri IS NOT NULL AND seri <> '' ORDER BY seri")->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) { return []; }
}

/**
 * Ürün sayfasındaki öneriler: [baslik, aciklama, urunler, seri_mi]
 * Serisi varsa aynı serinin stoktaki diğer parçaları; yoksa (ya da seride başka parça yoksa)
 * başka kategorilerden stoktaki en yeni ürünler.
 */
function urun_onerileri(PDO $db, array $urun): array
{
    $alanlar = "u.*, k.kategori_adi";
    $seri = seri_temizle($urun['seri'] ?? null);
    if ($seri !== null) {
        $s = $db->prepare("SELECT $alanlar FROM urunler u LEFT JOIN kategoriler k ON k.kategori_id = u.kategori_id
                           WHERE u.seri = ? AND u.urun_id <> ? AND u.stok > 0 ORDER BY u.kategori_id, u.urun_id DESC LIMIT " . SERI_ONERI_SAYISI);
        $s->execute([$seri, $urun['urun_id']]);
        $liste = $s->fetchAll(PDO::FETCH_ASSOC);
        if ($liste) {
            return ['Setini Tamamla', $seri . ' serisinin diğer parçalarıyla birlikte daha da güzel.', $liste, true];
        }
    }
    $s = $db->prepare("SELECT $alanlar FROM urunler u LEFT JOIN kategoriler k ON k.kategori_id = u.kategori_id
                       WHERE u.urun_id <> ? AND u.stok > 0 ORDER BY (u.kategori_id = ?) ASC, u.urun_id DESC LIMIT " . SERI_ONERI_SAYISI);
    $s->execute([$urun['urun_id'], (int)$urun['kategori_id']]);
    return ['Bununla İyi Gider', 'Birlikte tamamlayabileceğiniz tasarımlar.', $s->fetchAll(PDO::FETCH_ASSOC), false];
}
