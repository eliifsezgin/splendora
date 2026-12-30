<?php
/**
 * Splendora — Admin: siparişleri Excel'e aktarır (CSV, Türkçe Excel ayarlarına uygun)
 *   siparis_disa_aktar.php?durum=Kargoda&baslangic=2026-12-01&bitis=2026-12-31
 * Ayırıcı noktalı virgül, ondalık virgül; UTF-8 BOM sayesinde Türkçe karakterler düzgün açılır.
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';
include 'siparis_yardimci.php';

$durum     = in_array($_GET['durum'] ?? '', SIPARIS_DURUMLARI, true) ? $_GET['durum'] : '';
$baslangic = tarih_param('baslangic');
$bitis     = tarih_param('bitis');
$siparisler = siparisleri_getir($db, [], $durum, $baslangic, $bitis);

/** Excel'in hücreyi formül sanmasını engeller (=, +, -, @ ile başlayan metinler). */
function hucre($v): string
{
    $v = str_replace(["\r\n", "\r", "\n"], ' ', (string)$v);
    if ($v !== '' && strpbrk($v[0], "=+-@\t") !== false) $v = "'" . $v;
    return $v;
}
$para = fn($t) => number_format((float)$t, 2, ',', '');
// Excel baştaki 0'ı silmesin: rakamdan oluşan telefonu boşluklarla gruplayıp metin olarak bırak
$telefon = function (string $t): string {
    $r = preg_replace('/\D/', '', $t);
    return (strlen($r) === 11 && $r[0] === '0')
        ? substr($r, 0, 4) . ' ' . substr($r, 4, 3) . ' ' . substr($r, 7, 2) . ' ' . substr($r, 9, 2)
        : $t;
};

$dosya = 'splendora-siparisler-' . ($durum !== '' ? mb_strtolower(str_replace(' ', '-', $durum)) . '-' : '') . date('Y-m-d') . '.csv';
$dosya = strtr($dosya, ['ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c', 'İ' => 'i']);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $dosya . '"');
header('Cache-Control: no-store');

$cikti = fopen('php://output', 'w');
fwrite($cikti, "\xEF\xBB\xBF");   // UTF-8 BOM
$satir = fn(array $a) => fputcsv($cikti, array_map('hucre', $a), ';', '"', '');

$satir(['Sipariş No', 'Tarih', 'Durum', 'Ad Soyad', 'Telefon', 'E-posta', 'Adres',
        'Ürünler', 'Toplam Adet', 'İndirim Kodu', 'İndirim (TL)', 'Set İndirimi (TL)', 'Toplam Tutar (TL)', 'Ödeme Yöntemi', 'Sipariş Notu', 'Hediye Paketi', 'Hediye Ücreti (TL)', 'Hediye Notu', 'Kargo Firması', 'Kargo Takip No', 'Kargo Ücreti (TL)', 'Hediye Çeki', 'Hediye Çeki Tutarı (TL)', 'İl', 'İlçe', 'Fatura Türü', 'T.C. Kimlik No', 'Firma Unvanı', 'Vergi Dairesi', 'Vergi No', 'Fatura Adresi', 'İç Not']);
foreach ($siparisler as $s) {
    $urunler = array_map(fn($k) => ($k['urun_adi'] ?? 'Silinmiş ürün')
        . (!empty($k['secenek_adi']) ? ' (' . $k['secenek_adi'] . ')' : '')
        . (!empty($k['kisisel_yazi']) ? ' [Yazı: ' . $k['kisisel_yazi'] . ']' : '') . ' x' . (int)$k['adet'], $s['kalemler']);
    $satir([
        $s['siparis_id'],
        date('d.m.Y H:i', strtotime($s['siparis_tarihi'])),
        $s['durum'],
        $s['ad'] . ' ' . $s['soyad'],
        $telefon($s['telefon']),
        $s['email'],
        $s['adres'],
        implode(', ', $urunler),
        array_sum(array_column($s['kalemler'], 'adet')),
        $s['kupon_kodu'] ?? '',
        $para($s['indirim_tutari'] ?? 0),
        $para($s['set_indirimi'] ?? 0),
        $para($s['toplam_tutar']),
        $s['odeme_yontemi'],
        $s['siparis_notu'] ?? '',
        !empty($s['hediye_paketi']) ? (!empty($s['fiyatsiz']) ? 'Evet (fiyatsız)' : 'Evet') : '',
        $para($s['hediye_ucreti'] ?? 0),
        $s['hediye_notu'] ?? '',
        $s['kargo_firmasi'] ?? '',
        $s['kargo_takip_no'] ?? '',
        $para($s['kargo_ucreti'] ?? 0),
        $s['hediye_ceki_kodu'] ?? '',
        $para($s['hediye_ceki_tutari'] ?? 0),
        $s['il'] ?? '',
        $s['ilce'] ?? '',
        $s['fatura_turu'] ?? 'Bireysel',
        $s['fatura_tckn'] ?? '',
        $s['fatura_unvan'] ?? '',
        $s['fatura_vergi_dairesi'] ?? '',
        $s['fatura_vergi_no'] ?? '',
        $s['fatura_adres'] ?? 'Teslimat adresiyle aynı',
        $s['ic_not'] ?? '',
    ]);
}
fclose($cikti);
