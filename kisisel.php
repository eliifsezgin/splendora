<?php
/**
 * Splendora — Kişiye özel yazı (isim, harf, tarih) yardımcıları
 * Ürün bazında açılır (urunler.kisisel_aktif / kisisel_ucret / kisisel_sinir).
 * Sipariş satırında: siparis_detaylari.kisisel_yazi, kisisel_ucret (birim başına; birim_fiyat'a dahildir).
 */
const KISISEL_VARSAYILAN_SINIR = 12;
const KISISEL_EN_COK_SINIR     = 30;
const KISISEL_EN_COK_UCRET     = 5000;
const KISISEL_IZINLI_ACIKLAMA  = 'harf, rakam, boşluk ve . - & ♥';

function kisisel_acik(array $urun): bool
{
    return !empty($urun['kisisel_aktif']);
}

function kisisel_sinir(array $urun): int
{
    $s = (int)($urun['kisisel_sinir'] ?? 0);
    return $s >= 1 && $s <= KISISEL_EN_COK_SINIR ? $s : KISISEL_VARSAYILAN_SINIR;
}

function kisisel_ucret(array $urun): float
{
    return max(0.0, round((float)($urun['kisisel_ucret'] ?? 0), 2));
}

/** Yazıyı temizler ve denetler → [temiz yazı, hata]. Boş yazı geçerlidir (yazı istenmemiş). */
function kisisel_yazi_temizle($ham, int $sinir): array
{
    if (!is_string($ham) && !is_numeric($ham)) return ['', ''];
    $yazi = trim((string)preg_replace('/\s+/u', ' ', (string)$ham));
    if ($yazi === '') return ['', ''];
    if (!mb_check_encoding($yazi, 'UTF-8') || !preg_match('/^[\p{L}\p{N} .&\-♥]+$/u', $yazi)) {
        return ['', 'Kişiye özel yazıda yalnızca ' . KISISEL_IZINLI_ACIKLAMA . ' kullanılabilir.'];
    }
    if (mb_strlen($yazi) > $sinir) {
        return ['', "Kişiye özel yazı en fazla $sinir karakter olabilir."];
    }
    return [$yazi, ''];
}

/** Sepet/JS için ürünün kişiselleştirme bilgisi (kapalıysa null) */
function kisisel_js(array $urun): ?array
{
    return kisisel_acik($urun) ? ['ucret' => kisisel_ucret($urun), 'sinir' => kisisel_sinir($urun)] : null;
}
