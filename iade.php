<?php
/**
 * Splendora — iade / değişim talepleri: kurallar ve ortak yardımcılar.
 * Müşteri: iade_talep.php (Hesabım ya da Sipariş Takibi'nden). Yönetici: iade_talepleri.php.
 */

const IADE_SURE_GUN = 14;   // teslimden sonra cayma süresi (yasal/iade.php ile aynı)
const IADE_TURLERI = ['İade', 'Değişim'];
const IADE_NEDENLERI = ['Fikrimi değiştirdim', 'Ölçü uymadı', 'Beklediğimden farklı', 'Hasarlı / hatalı ürün', 'Yanlış ürün gönderildi', 'Diğer'];
const IADE_DURUMLARI = ['Bekliyor', 'Onaylandı', 'Reddedildi', 'Tamamlandı'];
const IADE_ACIK_DURUMLAR = ['Bekliyor', 'Onaylandı'];

/** Teslim tarihi bilinmiyorsa kargo, o da yoksa sipariş tarihi esas alınır (müşteri lehine en geç tarih) */
function iade_baslangic(array $s): string
{
    return $s['teslim_tarihi'] ?: ($s['kargo_tarihi'] ?: $s['siparis_tarihi']);
}

function iade_son_gun(array $s): int
{
    return strtotime(date('Y-m-d', strtotime(iade_baslangic($s)))) + (IADE_SURE_GUN + 1) * 86400 - 1;
}

/**
 * Sipariş için talep açılabilir mi? Dönüş: '' (uygun) ya da müşteriye gösterilecek neden.
 * Hasarlı/hatalı ürün bildirimi için süre aşılsa da iletişim önerilir.
 */
function iade_uygunluk(PDO $db, array $s): string
{
    if (($s['durum'] ?? '') !== 'Teslim Edildi') return 'İade / değişim talebi sipariş teslim edildikten sonra açılabilir.';
    if (time() > iade_son_gun($s)) return 'Teslimden itibaren ' . IADE_SURE_GUN . ' günlük iade süresi doldu. Hasarlı ya da hatalı ürün için lütfen bize yazın.';
    if (iade_acik_talep($db, (int)$s['siparis_id'])) return 'Bu sipariş için açık bir talebiniz var.';
    return '';
}

function iade_acik_talep(PDO $db, int $siparis_id): ?array
{
    try {
        $q = $db->prepare("SELECT * FROM iade_talepleri WHERE siparis_id = ? ORDER BY talep_id DESC LIMIT 1");
        $q->execute([$siparis_id]);
        $t = $q->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { return null; }
    return $t && in_array($t['durum'], IADE_ACIK_DURUMLAR, true) ? $t : null;
}

/** Siparişin son talebi (durumu ne olursa olsun) */
function iade_son_talep(PDO $db, int $siparis_id): ?array
{
    try {
        $q = $db->prepare("SELECT * FROM iade_talepleri WHERE siparis_id = ? ORDER BY talep_id DESC LIMIT 1");
        $q->execute([$siparis_id]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) { return null; }
}

/** Talebin kalemleri: ürün adı, ölçü, adet, birim fiyat */
function iade_kalemleri(PDO $db, int $talep_id): array
{
    $q = $db->prepare("SELECT k.detay_id, k.adet, d.urun_id, d.secenek_id, d.secenek_adi, d.birim_fiyat, d.kisisel_yazi, u.urun_adi, u.gorsel
                       FROM iade_talep_kalemleri k JOIN siparis_detaylari d ON d.detay_id = k.detay_id
                       LEFT JOIN urunler u ON u.urun_id = d.urun_id WHERE k.talep_id = ? ORDER BY k.detay_id");
    $q->execute([$talep_id]);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

/** TR IBAN: 26 karakter, mod 97 kontrolü. Boşluklar temizlenmiş, büyük harfli döner; geçersizse ''. */
function iban_temizle(string $iban): string
{
    $i = strtoupper(preg_replace('/\s+/', '', $iban));
    if (!preg_match('/^TR\d{24}$/', $i)) return '';
    $d = substr($i, 4) . '2927' . substr($i, 2, 2);   // T=29, R=27
    $k = 0;
    foreach (str_split($d, 7) as $p) $k = (int)(($k . $p) % 97);
    return $k === 1 ? $i : '';
}

function iban_yaz(string $i): string
{
    return trim(chunk_split($i, 4, ' '));
}

/** Durum rozeti için sınıf */
function iade_rozet(string $durum): string
{
    return ['Bekliyor' => 'bekliyor', 'Onaylandı' => 'onay', 'Reddedildi' => 'red', 'Tamamlandı' => 'tamam'][$durum] ?? '';
}

/** Müşteriye gösterilecek açıklama */
function iade_durum_aciklama(array $t): string
{
    return [
        'Bekliyor'   => 'Talebiniz bize ulaştı; en kısa sürede inceleyip size dönüş yapacağız.',
        'Onaylandı'  => 'Talebiniz onaylandı. Ürünü aşağıdaki bilgilere göre bize gönderebilirsiniz.',
        'Reddedildi' => 'Talebiniz kabul edilemedi.',
        'Tamamlandı' => $t['tur'] === 'İade' ? 'İadeniz tamamlandı. Ödemeniz iade edildi.' : 'Değişiminiz tamamlandı.',
    ][$t['durum']] ?? '';
}
