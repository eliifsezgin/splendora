<?php
/**
 * Splendora — sipariş çıktısı ve Excel aktarımı için ortak sorgular
 * (siparis_yazdir.php ve siparis_disa_aktar.php kullanır)
 */
const SIPARIS_DURUMLARI = ['Yeni', 'Hazırlanıyor', 'Kargoda', 'Teslim Edildi', 'İptal'];

/**
 * Seçilen siparişleri müşteri bilgisi ve ürün kalemleriyle döndürür.
 * $idler boş değilse yalnızca o siparişler; değilse $durum filtresi (boşsa hepsi).
 * $baslangic / $bitis: 'Y-m-d' (dahil) ya da ''.
 */
function siparisleri_getir(PDO $db, array $idler = [], string $durum = '', string $baslangic = '', string $bitis = ''): array
{
    $sql = "SELECT s.*, m.ad, m.soyad, m.email, m.telefon, m.adres, m.il, m.ilce
            FROM siparisler s JOIN musteriler m ON s.musteri_id = m.musteri_id";
    $kosul = []; $p = [];
    if ($idler) {
        $kosul[] = 's.siparis_id IN (' . implode(',', array_fill(0, count($idler), '?')) . ')';
        array_push($p, ...$idler);
    } elseif ($durum !== '') {
        $kosul[] = 's.durum = ?'; $p[] = $durum;
    }
    if ($baslangic !== '') { $kosul[] = 's.siparis_tarihi >= ?'; $p[] = $baslangic . ' 00:00:00'; }
    if ($bitis !== '')     { $kosul[] = 's.siparis_tarihi <= ?'; $p[] = $bitis . ' 23:59:59'; }
    if ($kosul) $sql .= ' WHERE ' . implode(' AND ', $kosul);
    $sql .= ' ORDER BY s.siparis_id DESC';
    $q = $db->prepare($sql);
    $q->execute($p);
    $siparisler = $q->fetchAll(PDO::FETCH_ASSOC);

    if ($siparisler) {
        $ids = array_column($siparisler, 'siparis_id');
        $d = $db->prepare("SELECT d.*, u.urun_adi FROM siparis_detaylari d LEFT JOIN urunler u ON u.urun_id = d.urun_id
                           WHERE d.siparis_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY d.detay_id");
        $d->execute($ids);
        $kalemler = [];
        foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $k) $kalemler[$k['siparis_id']][] = $k;
        foreach ($siparisler as &$s) $s['kalemler'] = $kalemler[$s['siparis_id']] ?? [];
        unset($s);
    }
    return $siparisler;
}

/** GET'teki tarih (Y-m-d) geçerliyse döndürür, değilse ''. */
function tarih_param(string $ad): string
{
    $t = $_GET[$ad] ?? '';
    $d = DateTime::createFromFormat('!Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t ? $t : '';
}
