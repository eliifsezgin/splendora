<?php
/**
 * Splendora — vitrin sayfalarının küçük yardımcı fonksiyonları
 */

/** Fiyatı Türk lirası biçiminde yazar: 1.250,50 ₺ */
function fiyat_yaz($tutar): string
{
    return number_format((float)$tutar, 2, ',', '.') . ' ₺';
}

/**
 * Ürünün indirimi geçerli mi? (indirimli fiyat dolu, sıfırdan büyük ve normal fiyattan düşük)
 */
function indirimde(array $u): bool
{
    $i = (float)($u['indirimli_fiyat'] ?? 0);
    return $i > 0 && $i < (float)$u['fiyat'];
}

/** Ürünün satıldığı fiyat (indirim varsa indirimli fiyat) */
function satis_fiyati(array $u): float
{
    return indirimde($u) ? (float)$u['indirimli_fiyat'] : (float)$u['fiyat'];
}

/** İndirim yüzdesi, indirim yoksa 0 (ör. 40) */
function indirim_yuzde(array $u): int
{
    return indirimde($u) ? (int)round(100 - satis_fiyati($u) * 100 / (float)$u['fiyat']) : 0;
}

/**
 * Fiyat etiketi: indirimdeyse üstü çizili eski fiyat + yeni fiyat, değilse yalnızca fiyat.
 * Stiller assets/magaza.css içinde (.fiyat-eski, .fiyat-yeni).
 */
function fiyat_html(array $u): string
{
    if (!indirimde($u)) return '<span class="fiyat-yeni">' . fiyat_yaz($u['fiyat']) . '</span>';
    return '<del class="fiyat-eski">' . fiyat_yaz($u['fiyat']) . '</del> '
         . '<span class="fiyat-yeni indirimli">' . fiyat_yaz(satis_fiyati($u)) . '</span>';
}

/**
 * SQL'de satış fiyatı ifadesi (MySQL ve SQLite'ta çalışır). Takma ad: u
 */
const SATIS_FIYATI_SQL = "CASE WHEN u.indirimli_fiyat > 0 AND u.indirimli_fiyat < u.fiyat THEN u.indirimli_fiyat ELSE u.fiyat END";

/** Ürün seçenekli mi (yüzük ölçüsü vb.)? Seçenekli ürün, ürün sayfasında seçim yapılarak sepete eklenir. */
function secenekli_mi(array $u): bool
{
    return !empty($u['secenek_turu']);
}

/** Seçenek türüne uygun ölçü rehberi bölümü (yoksa '') */
function olcu_rehberi_linki(?string $tur): string
{
    return ['Yüzük ölçüsü' => 'olcu_rehberi.php#yuzuk', 'Zincir uzunluğu' => 'olcu_rehberi.php#kolye',
            'Bileklik uzunluğu' => 'olcu_rehberi.php#bileklik'][$tur ?? ''] ?? '';
}

/**
 * Bir ürünü sepete eklemek için addToCart(...)'a verilecek JSON.
 * HTML özniteliği içine güvenle yazılabilir: onclick='addToCart(<?= urun_sepet_json($u) ?>)'
 */
function urun_sepet_json(array $u): string
{
    return json_encode([
        'id'     => (int)$u['urun_id'],
        'adi'    => $u['urun_adi'],
        'fiyat'  => satis_fiyati($u),
        'gorsel' => $u['gorsel'] ?? '',
        'kat'    => $u['kategori_adi'] ?? '',
        'stok'   => (int)$u['stok'],
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

/**
 * 5 üzerinden puanı yıldız olarak yazar (yarım yıldız dahil). Ekran okuyucu için metin içerir.
 */
function yildiz_html(float $puan): string
{
    $puan = max(0, min(5, $puan));
    $html = '<span class="yildizlar" role="img" aria-label="5 üzerinden ' . number_format($puan, 1, ',', '') . ' puan">';
    for ($i = 1; $i <= 5; $i++) {
        $sinif = $puan >= $i ? 'fas fa-star' : ($puan >= $i - 0.5 ? 'fas fa-star-half-alt' : 'far fa-star');
        $html .= '<i class="' . $sinif . '" aria-hidden="true"></i>';
    }
    return $html . '</span>';
}
