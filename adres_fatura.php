<?php
/**
 * Splendora — teslimat adresi (il / ilçe) ve fatura bilgisi yardımcıları.
 * Siparişte adres üç parça alınır (il, ilçe, açık adres); musteriler.adres alanına okunur bir bütün olarak
 * ("açık adres\nİlçe / İl") yazılır, il ve ilçe ayrıca saklanır (kargo, ödeme kuruluşu, raporlar için).
 */

const ILLER = [
    'Adana', 'Adıyaman', 'Afyonkarahisar', 'Ağrı', 'Aksaray', 'Amasya', 'Ankara', 'Antalya', 'Ardahan', 'Artvin',
    'Aydın', 'Balıkesir', 'Bartın', 'Batman', 'Bayburt', 'Bilecik', 'Bingöl', 'Bitlis', 'Bolu', 'Burdur',
    'Bursa', 'Çanakkale', 'Çankırı', 'Çorum', 'Denizli', 'Diyarbakır', 'Düzce', 'Edirne', 'Elazığ', 'Erzincan',
    'Erzurum', 'Eskişehir', 'Gaziantep', 'Giresun', 'Gümüşhane', 'Hakkari', 'Hatay', 'Iğdır', 'Isparta', 'İstanbul',
    'İzmir', 'Kahramanmaraş', 'Karabük', 'Karaman', 'Kars', 'Kastamonu', 'Kayseri', 'Kilis', 'Kırıkkale', 'Kırklareli',
    'Kırşehir', 'Kocaeli', 'Konya', 'Kütahya', 'Malatya', 'Manisa', 'Mardin', 'Mersin', 'Muğla', 'Muş',
    'Nevşehir', 'Niğde', 'Ordu', 'Osmaniye', 'Rize', 'Sakarya', 'Samsun', 'Şanlıurfa', 'Siirt', 'Sinop',
    'Şırnak', 'Sivas', 'Tekirdağ', 'Tokat', 'Trabzon', 'Tunceli', 'Uşak', 'Van', 'Yalova', 'Yozgat', 'Zonguldak',
];
const FATURA_TURLERI = ['Bireysel', 'Kurumsal'];

/** <option> listesi */
function il_secenekleri(string $secili): string
{
    $h = '<option value="">İl seçin</option>';
    foreach (ILLER as $il) {
        $h .= '<option value="' . htmlspecialchars($il) . '"' . ($il === $secili ? ' selected' : '') . '>' . htmlspecialchars($il) . '</option>';
    }
    return $h;
}

/** İlçe: harf, boşluk, nokta, tire, kesme; 2–40 karakter. Geçersizse ''. */
function ilce_temizle(string $s): string
{
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    return preg_match("/^[\p{L} .'\-]{2,40}$/u", $s) ? $s : '';
}

/** Kayıtta ve ekranda kullanılan tek parça adres */
function adres_birlestir(string $acik, string $ilce, string $il): string
{
    return trim($acik) . "\n" . $ilce . ' / ' . $il;
}

/** T.C. kimlik numarası algoritma kontrolü */
function tckn_gecerli(string $t): bool
{
    if (!preg_match('/^[1-9]\d{10}$/', $t)) return false;
    $d = array_map('intval', str_split($t));
    $tek = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
    $cift = $d[1] + $d[3] + $d[5] + $d[7];
    if ((($tek * 7 - $cift) % 10 + 10) % 10 !== $d[9]) return false;
    return array_sum(array_slice($d, 0, 10)) % 10 === $d[10];
}

/** Vergi kimlik numarası: 10 haneli */
function vkn_gecerli(string $v): bool
{
    return (bool)preg_match('/^\d{10}$/', $v);
}

/**
 * POST'tan fatura bilgisini okur ve doğrular. Dönüş: [fatura dizisi, hata listesi].
 * fatura: tur, tckn, unvan, vergi_dairesi, vergi_no, ayni (bool), adres
 */
function fatura_oku(array $post): array
{
    $f = [
        'tur' => in_array($post['fatura_turu'] ?? '', FATURA_TURLERI, true) ? $post['fatura_turu'] : 'Bireysel',
        'tckn' => preg_replace('/\D/', '', (string)($post['fatura_tckn'] ?? '')),
        'unvan' => trim(preg_replace('/\s+/u', ' ', (string)($post['fatura_unvan'] ?? ''))),
        'vergi_dairesi' => trim(preg_replace('/\s+/u', ' ', (string)($post['fatura_vergi_dairesi'] ?? ''))),
        'vergi_no' => preg_replace('/\D/', '', (string)($post['fatura_vergi_no'] ?? '')),
        'ayni' => ($post['fatura_farkli'] ?? '') !== '1',   // kutu işaretlenmezse teslimat adresi kullanılır
        'adres' => trim(str_replace("\r\n", "\n", (string)($post['fatura_adres'] ?? ''))),
    ];
    $h = [];
    if ($f['tur'] === 'Bireysel') {
        if ($f['tckn'] !== '' && !tckn_gecerli($f['tckn'])) $h[] = 'T.C. kimlik numarası geçersiz (boş bırakabilirsiniz).';
        $f['unvan'] = $f['vergi_dairesi'] = $f['vergi_no'] = '';
    } else {
        if (mb_strlen($f['unvan']) < 2 || mb_strlen($f['unvan']) > 150) $h[] = 'Kurumsal fatura için firma unvanını yazın.';
        if (mb_strlen($f['vergi_dairesi']) < 2 || mb_strlen($f['vergi_dairesi']) > 80) $h[] = 'Kurumsal fatura için vergi dairesini yazın.';
        if (!vkn_gecerli($f['vergi_no'])) $h[] = 'Vergi numarası 10 haneli olmalı.';
        $f['tckn'] = '';
    }
    if (!$f['ayni']) {
        if (mb_strlen($f['adres']) < 10 || mb_strlen($f['adres']) > 500) $h[] = 'Fatura adresini eksiksiz yazın (ya da “farklı fatura adresi” kutusunu kaldırın).';
    } else {
        $f['adres'] = '';
    }
    return [$f, $h];
}

/** Ekranda/e-postada gösterilecek fatura özeti (HTML güvenli) */
function fatura_ozet_html(array $s): string
{
    $tur = $s['fatura_turu'] ?? 'Bireysel';
    $h = '<strong>' . htmlspecialchars($tur) . '</strong>';
    if ($tur === 'Kurumsal') {
        $h .= '<br>' . htmlspecialchars((string)$s['fatura_unvan']) . '<br>' . htmlspecialchars((string)$s['fatura_vergi_dairesi']) . ' V.D. · ' . htmlspecialchars((string)$s['fatura_vergi_no']);
    } elseif (!empty($s['fatura_tckn'])) {
        $h .= '<br>T.C. ' . htmlspecialchars((string)$s['fatura_tckn']);
    }
    $h .= '<br>' . (!empty($s['fatura_adres']) ? nl2br(htmlspecialchars((string)$s['fatura_adres'])) : '<em>Teslimat adresiyle aynı</em>');
    return $h;
}
