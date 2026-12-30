<?php
/**
 * Splendora — indirim kuponu kuralları (siparis.php, kupon_kontrol.php ve kuponlar.php kullanır)
 * İndirimi her zaman sunucu hesaplar; tarayıcıdan gelen tutara güvenilmez.
 */

/** Kullanıcının yazdığı kodu standart biçime getirir (büyük harf, boşluksuz). */
function kupon_kodu_temizle(string $kod): string
{
    return strtoupper(preg_replace('/\s+/', '', $kod));
}

function kupon_bul(PDO $db, string $kod): ?array
{
    $kod = kupon_kodu_temizle($kod);
    if (!preg_match('/^[A-Z0-9_-]{3,30}$/', $kod)) return null;
    $q = $db->prepare("SELECT * FROM kuponlar WHERE kod = ?");
    $q->execute([$kod]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Kuponu sepet ara toplamına uygular.
 * @return array{indirim: float, hata: string}  hata boşsa kupon geçerlidir
 */
function kupon_hesapla(?array $k, float $ara_toplam): array
{
    $tl = fn($t) => number_format((float)$t, 2, ',', '.') . ' ₺';
    if (!$k || !$k['aktif'])                                    return ['indirim' => 0.0, 'hata' => 'Bu indirim kodu geçerli değil.'];
    if ($k['bitis_tarihi'] && $k['bitis_tarihi'] < date('Y-m-d')) return ['indirim' => 0.0, 'hata' => 'Bu indirim kodunun süresi dolmuş.'];
    if ($k['kullanim_limiti'] !== null && (int)$k['kullanim_sayisi'] >= (int)$k['kullanim_limiti']) {
        return ['indirim' => 0.0, 'hata' => 'Bu indirim kodunun kullanım hakkı dolmuş.'];
    }
    if ($ara_toplam < (float)$k['min_tutar']) {
        return ['indirim' => 0.0, 'hata' => 'Bu kod en az ' . $tl($k['min_tutar']) . ' tutarındaki siparişlerde geçerli.'];
    }
    $indirim = $k['tur'] === 'yuzde'
        ? $ara_toplam * min(100, (float)$k['deger']) / 100
        : (float)$k['deger'];
    $indirim = round(min($indirim, $ara_toplam), 2);
    return ['indirim' => $indirim, 'hata' => ''];
}

/** Kuponun kısa açıklaması: "%10 indirim", "150,00 ₺ indirim" */
function kupon_aciklama(array $k): string
{
    $s = $k['tur'] === 'yuzde'
        ? '%' . rtrim(rtrim(number_format((float)$k['deger'], 2, ',', ''), '0'), ',') . ' indirim'
        : number_format((float)$k['deger'], 2, ',', '.') . ' ₺ indirim';
    if ((float)$k['min_tutar'] > 0) $s .= ' (en az ' . number_format((float)$k['min_tutar'], 2, ',', '.') . ' ₺)';
    return $s;
}
