<?php
/**
 * Splendora — Ürün seçenekleri (yüzük ölçüsü, zincir uzunluğu ...) yardımcıları.
 * Tablo: urun_secenekleri (guncelleme_5_secenekler.sql). Seçenekli üründe urunler.stok = seçenek stoklarının toplamı.
 */

/** Yönetim panelinde seçilebilen seçenek türleri */
const SECENEK_TURLERI = ['Yüzük ölçüsü', 'Zincir uzunluğu', 'Bileklik uzunluğu', 'Ölçü', 'Renk', 'Taş'];
const SECENEK_SINIRI  = 30;   // bir üründe en fazla seçenek

/** Bir ürünün seçenekleri (sıralı). */
function urun_secenekleri(PDO $db, int $urun_id): array
{
    $s = $db->prepare("SELECT secenek_id, ad, stok, sira FROM urun_secenekleri WHERE urun_id = ? ORDER BY sira, secenek_id");
    $s->execute([$urun_id]);
    return $s->fetchAll(PDO::FETCH_ASSOC);
}

/** Birden çok ürünün seçenekleri: [urun_id => [secenek_id => satır]] */
function secenekler_toplu(PDO $db, array $urun_idler): array
{
    $urun_idler = array_values(array_unique(array_map('intval', $urun_idler)));
    if (!$urun_idler) return [];
    $yer = implode(',', array_fill(0, count($urun_idler), '?'));
    $s = $db->prepare("SELECT secenek_id, urun_id, ad, stok FROM urun_secenekleri WHERE urun_id IN ($yer) ORDER BY sira, secenek_id");
    $s->execute($urun_idler);
    $sonuc = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $sonuc[(int)$r['urun_id']][(int)$r['secenek_id']] = $r;
    }
    return $sonuc;
}


/** Siparişte saklanan seçenek metni: "Yüzük ölçüsü: 52" */
function secenek_etiketi(?string $tur, string $ad): string
{
    return ($tur ? $tur . ': ' : '') . $ad;
}

/** Seçenekli ürünün toplam stoğunu seçeneklerin toplamına eşitler. */
function urun_stogunu_esitle(PDO $db, int $urun_id): void
{
    $db->prepare("UPDATE urunler SET stok = (SELECT COALESCE(SUM(stok), 0) FROM urun_secenekleri WHERE urun_id = ?)
                  WHERE urun_id = ? AND secenek_turu IS NOT NULL")
       ->execute([$urun_id, $urun_id]);
}
