<?php
/**
 * Splendora — Ana sayfa kampanya alanı ayarları (site_ayarlari tablosu, grup 'kampanya').
 * Düzenleme: kampanya.php (admin). Tablo yoksa / değer eksikse varsayılanlar kullanılır.
 */

const KAMPANYA_VARSAYILAN = [
    'aktif'      => '1',
    'ust'        => 'Sezon Sonu',
    'vurgu'      => '%40',
    'baslik'     => 'İndirim',
    'aciklama'   => 'Seçili tasarımlarda sezon sonuna özel.',
    'buton_yazi' => 'Koleksiyonu Keşfet',
    'buton_link' => 'otomatik',
    'gorsel'     => '',
    'bitis'      => '',
];

/** Kampanya kapalıyken (ya da süresi dolunca) gösterilen marka alanı */
const KAMPANYA_KAPALI = [
    'ust'        => 'El Yapımı Takı',
    'vurgu'      => '',
    'baslik'     => 'Splendora',
    'aciklama'   => 'Doğadan ilham alan, özenle tasarlanmış özgün takılar.',
    'buton_yazi' => 'Koleksiyonu Keşfet',
    'buton_link' => 'koleksiyon',
];

const KAMPANYA_VARSAYILAN_GORSEL = 'img/yeni/kampanya-foto.webp';

/** Kayıtlı kampanya ayarları (varsayılanlarla tamamlanmış). */
function kampanya_ayarlari(PDO $db): array
{
    $ayar = KAMPANYA_VARSAYILAN;
    try {
        $s = $db->query("SELECT anahtar, deger FROM site_ayarlari WHERE grup = 'kampanya'");
        foreach ($s->fetchAll(PDO::FETCH_KEY_PAIR) as $anahtar => $deger) {
            $kisa = substr($anahtar, strlen('kampanya_'));
            if (array_key_exists($kisa, $ayar)) $ayar[$kisa] = (string)$deger;
        }
    } catch (PDOException $e) { /* tablo henüz yok: varsayılanlar */ }
    return $ayar;
}

/** Ayarları kaydeder (her anahtar silinip yeniden yazılır: MySQL ve SQLite'ta aynı çalışır). */
function kampanya_kaydet(PDO $db, array $degerler): void
{
    $etiketler = ['aktif' => 'Kampanya yayında', 'ust' => 'Üst yazı', 'vurgu' => 'Vurgulu yazı', 'baslik' => 'Başlık',
                  'aciklama' => 'Açıklama', 'buton_yazi' => 'Buton yazısı', 'buton_link' => 'Buton hedefi',
                  'gorsel' => 'Kampanya fotoğrafı', 'bitis' => 'Bitiş tarihi'];
    $sil = $db->prepare("DELETE FROM site_ayarlari WHERE anahtar = ?");
    $ekle = $db->prepare("INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES (?, ?, ?, 'kampanya')");
    $db->beginTransaction();
    try {
        foreach ($degerler as $kisa => $deger) {
            if (!array_key_exists($kisa, KAMPANYA_VARSAYILAN)) continue;
            $sil->execute(['kampanya_' . $kisa]);
            $ekle->execute(['kampanya_' . $kisa, (string)$deger, $etiketler[$kisa]]);
        }
        $db->commit();
    } catch (PDOException $e) {
        $db->rollBack();
        throw $e;
    }
}

/** Kampanya bugün yayında mı? (açık ve bitiş tarihi geçmemiş) */
function kampanya_yayinda(array $ayar): bool
{
    if ($ayar['aktif'] !== '1') return false;
    return $ayar['bitis'] === '' || $ayar['bitis'] >= date('Y-m-d');
}

/** Buton hedefini adrese çevirir. 'otomatik': indirimli ürün varsa indirimdekiler, yoksa koleksiyon. */
function kampanya_link(string $hedef, bool $indirimde_var): string
{
    if ($hedef === 'otomatik') return $indirimde_var ? 'koleksiyon.php?indirim=1' : 'koleksiyon.php';
    if ($hedef === 'indirim')  return 'koleksiyon.php?indirim=1';
    if (preg_match('/^kat:(\d+)$/', $hedef, $m)) return 'koleksiyon.php?kat=' . (int)$m[1];
    return 'koleksiyon.php';
}

/** Ana sayfada gösterilecek alan: yayındaysa kampanya, değilse marka alanı. */
function kampanya_gosterim(array $ayar, bool $indirimde_var): array
{
    $alan = kampanya_yayinda($ayar) ? $ayar : array_merge($ayar, KAMPANYA_KAPALI);
    $alan['link']   = kampanya_link($alan['buton_link'], $indirimde_var);
    $alan['gorsel_yolu'] = $ayar['gorsel'] !== '' && is_file(__DIR__ . '/uploads/' . basename($ayar['gorsel']))
        ? 'uploads/' . basename($ayar['gorsel'])
        : KAMPANYA_VARSAYILAN_GORSEL;
    return $alan;
}
