<?php
/**
 * Splendora — Düşük stok uyarıları (admin özeti, yan menü rozeti, ürün listesi filtresi).
 * Seçenekli ürünlerde (ör. yüzük ölçüsü) her ölçü ayrı değerlendirilir: toplam stok yeterli
 * olsa bile tükenen ya da azalan bir ölçü uyarı verir.
 */

const AZ_STOK_SINIRI = 3;   // bu adet ve altı "azalıyor" sayılır

/**
 * Uyarı veren ürünler: en kritik olan önce (tükenenler, sonra en az stoklu).
 * Her satır: urun_id, urun_adi, gorsel, stok, secenek_turu, eksikler (ölçü => stok; seçeneksiz üründe boş)
 */
function stok_uyarilari(PDO $db): array
{
    $sinir = AZ_STOK_SINIRI;
    $urunler = [];
    try {
        $satirlar = $db->query("
            SELECT u.urun_id, u.urun_adi, u.gorsel, u.stok, u.secenek_turu, s.ad AS secenek_adi, s.stok AS secenek_stok
            FROM urunler u
            LEFT JOIN urun_secenekleri s ON s.urun_id = u.urun_id AND u.secenek_turu IS NOT NULL AND s.stok <= $sinir
            WHERE u.stok <= $sinir OR s.secenek_id IS NOT NULL
            ORDER BY u.urun_id, s.sira, s.secenek_id
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // seçenek tablosu henüz yoksa yalnızca ürün stoğuna bakılır
        $satirlar = $db->query("SELECT urun_id, urun_adi, gorsel, stok, NULL AS secenek_turu, NULL AS secenek_adi, NULL AS secenek_stok
                                FROM urunler WHERE stok <= $sinir")->fetchAll(PDO::FETCH_ASSOC);
    }
    foreach ($satirlar as $r) {
        $id = (int)$r['urun_id'];
        $urunler[$id] ??= [
            'urun_id' => $id, 'urun_adi' => $r['urun_adi'], 'gorsel' => $r['gorsel'], 'stok' => (int)$r['stok'],
            'secenek_turu' => $r['secenek_turu'] ?: null, 'eksikler' => [],
        ];
        if ($r['secenek_adi'] !== null && $r['secenek_turu']) {
            $urunler[$id]['eksikler'][$r['secenek_adi']] = (int)$r['secenek_stok'];
        }
    }
    $liste = array_values($urunler);
    usort($liste, fn($a, $b) => [stok_uyari_seviyesi($a), $a['stok'], $a['urun_adi']] <=> [stok_uyari_seviyesi($b), $b['stok'], $b['urun_adi']]);
    return $liste;
}

/** 0: ürün tamamen tükendi, 1: bir ölçüsü tükendi, 2: azalıyor */
function stok_uyari_seviyesi(array $u): int
{
    if ($u['stok'] <= 0) return 0;
    return in_array(0, $u['eksikler'], true) ? 1 : 2;
}

/** Uyarı veren ürün sayısı (yan menü rozeti). */
function stok_uyari_sayisi(PDO $db): int
{
    return count(stok_uyarilari($db));
}

/** Kısa açıklama: "Tükendi", "Son 2 adet", "Yüzük ölçüsü 54 tükendi, 56 son 1" */
function stok_uyari_metni(array $u): string
{
    if ($u['stok'] <= 0) return 'Tükendi';
    if (!$u['eksikler']) return 'Son ' . $u['stok'] . ' adet';
    $parcalar = [];
    foreach ($u['eksikler'] as $ad => $adet) {
        $parcalar[] = $ad . ($adet <= 0 ? ' tükendi' : ' son ' . $adet);
    }
    $fazla = count($parcalar) > 4 ? ' ve ' . (count($parcalar) - 4) . ' ölçü daha' : '';
    return $u['secenek_turu'] . ': ' . implode(', ', array_slice($parcalar, 0, 4)) . $fazla;
}
