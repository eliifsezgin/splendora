<?php
/**
 * Splendora — Satıcı (firma) bilgileri.
 * Yasal metinler (yasal.php) ve sipariş sayfası bu bilgileri kullanır.
 *
 * YAYINA ALMADAN ÖNCE köşeli parantezli [ ... ] alanların hepsini gerçek bilgilerle doldurun.
 * Doldurulmamış alan kaldıkça yasal sayfaların üstünde "taslak" uyarısı görünür.
 */

const FIRMA = [
    'unvan'          => '[Şirket Unvanı / Ad Soyad]',   // Şahıs şirketiyse sahibinin adı soyadı
    'marka'          => 'Splendora',
    'adres'          => '[Açık adres], Adapazarı / Sakarya',
    'telefon'        => '[0xxx xxx xx xx]',
    'eposta'         => '[iletisim@alanadi.com]',
    'kep'            => '[KEP adresi — varsa]',
    'vergi_dairesi'  => '[Vergi Dairesi]',
    'vergi_no'       => '[Vergi / T.C. Kimlik No]',
    'mersis'         => '[MERSİS No — şirketse]',
    'web'            => '[www.alanadi.com]',
    'iban'           => '[TR00 0000 0000 0000 0000 0000 00]',   // Havale / EFT siparişlerinde müşteriye e-postayla gönderilir
    'hesap_sahibi'   => '[Banka hesabının sahibi]',
    'iade_kargo'     => '[Anlaşmalı Kargo Firması]',      // Cayma iadelerinde kullanılacak kargo
    'teslim_suresi'  => '1-3 iş günü içinde kargoya verilir, en geç 30 gün içinde teslim edilir',
];

/** Yasal metinlerin son güncellenme tarihi (metinleri değiştirince güncelleyin). */
const YASAL_GUNCELLEME = '24.12.2026';

/** Firma bilgisini HTML'e güvenli basar. */
function firma(string $alan): string
{
    return htmlspecialchars(FIRMA[$alan] ?? '', ENT_QUOTES, 'UTF-8');
}

/** Hâlâ doldurulmamış ([ ... ] içeren) alan var mı? */
function firma_eksik_mi(): bool
{
    foreach (FIRMA as $deger) {
        if (str_contains($deger, '[')) return true;
    }
    return false;
}
