<?php
/**
 * Splendora — set indirimi: aynı seriden farklı parçalar birlikte alınınca indirim.
 * Kural: bir seriden 2 farklı ürün → iki_yuzde, 3 ya da daha fazla farklı ürün → uc_yuzde (o serinin ürünlerine uygulanır).
 * Ayarlar site_ayarlari tablosunda (grup 'set'). Hesap hem ödeme sayfasında (JS) hem sunucuda aynıdır; geçerli olan sunucununkidir.
 */
const SET_VARSAYILAN = ['aktif' => '1', 'iki_yuzde' => '10', 'uc_yuzde' => '15'];

function set_ayarlari(PDO $db): array
{
    $ayar = SET_VARSAYILAN;
    try {
        $s = $db->query("SELECT anahtar, deger FROM site_ayarlari WHERE grup = 'set'");
        foreach ($s->fetchAll(PDO::FETCH_KEY_PAIR) as $anahtar => $deger) {
            $kisa = substr($anahtar, strlen('set_'));
            if (array_key_exists($kisa, $ayar)) $ayar[$kisa] = (string)$deger;
        }
    } catch (PDOException $e) { /* tablo yok: varsayılanlar */ }
    return $ayar;
}

function set_kaydet(PDO $db, array $degerler): void
{
    $etiketler = ['aktif' => 'Set indirimi açık', 'iki_yuzde' => '2 parça indirimi (%)', 'uc_yuzde' => '3+ parça indirimi (%)'];
    $sil = $db->prepare("DELETE FROM site_ayarlari WHERE anahtar = ?");
    $ekle = $db->prepare("INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES (?, ?, ?, 'set')");
    $db->beginTransaction();
    try {
        foreach ($degerler as $kisa => $deger) {
            if (!array_key_exists($kisa, SET_VARSAYILAN)) continue;
            $sil->execute(['set_' . $kisa]);
            $ekle->execute(['set_' . $kisa, (string)$deger, $etiketler[$kisa]]);
        }
        $db->commit();
    } catch (PDOException $e) {
        $db->rollBack();
        throw $e;
    }
}

function set_acik(array $ayar): bool
{
    return $ayar['aktif'] === '1' && ((float)$ayar['iki_yuzde'] > 0 || (float)$ayar['uc_yuzde'] > 0);
}

/**
 * $kalemler: [['urun_id'=>, 'seri'=>, 'fiyat'=>, 'adet'=>], ...]
 * Döner: ['indirim' => float, 'seriler' => [seri => ['parca' => n, 'yuzde' => p, 'tutar' => t]]]
 */
function set_indirimi_hesapla(array $kalemler, array $ayar): array
{
    $sonuc = ['indirim' => 0.0, 'seriler' => []];
    if (!set_acik($ayar)) return $sonuc;
    $gruplar = [];
    foreach ($kalemler as $k) {
        $seri = trim((string)($k['seri'] ?? ''));
        if ($seri === '') continue;
        $gruplar[$seri]['urunler'][(int)$k['urun_id']] = true;
        $gruplar[$seri]['tutar'] = ($gruplar[$seri]['tutar'] ?? 0) + (float)$k['fiyat'] * (int)$k['adet'];
    }
    foreach ($gruplar as $seri => $g) {
        $parca = count($g['urunler']);
        if ($parca < 2) continue;
        $yuzde = (float)($parca >= 3 ? $ayar['uc_yuzde'] : $ayar['iki_yuzde']);
        if ($yuzde <= 0) continue;
        $tutar = round($g['tutar'] * $yuzde / 100, 2);
        $sonuc['seriler'][$seri] = ['parca' => $parca, 'yuzde' => $yuzde, 'tutar' => $tutar];
        $sonuc['indirim'] += $tutar;
    }
    $sonuc['indirim'] = round($sonuc['indirim'], 2);
    return $sonuc;
}

/** "Sakura serisi · 3 parça %15" gibi kısa açıklama. */
function set_aciklama(array $sonuc): string
{
    $p = [];
    foreach ($sonuc['seriler'] as $seri => $s) $p[] = $seri . ' serisi · ' . $s['parca'] . ' parça %' . rtrim(rtrim(number_format($s['yuzde'], 2, ',', ''), '0'), ',');
    return implode(', ', $p);
}

/** Yüzdeyi yazıya çevirir: 10 → "%10", 7.5 → "%7,5" */
function set_yuzde_yaz($y): string
{
    return '%' . rtrim(rtrim(number_format((float)$y, 2, ',', ''), '0'), ',');
}
