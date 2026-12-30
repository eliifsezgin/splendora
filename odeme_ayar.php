<?php
/**
 * Splendora — kartla ödeme (iyzico Ödeme Formu) ayarları ve API istemcisi.
 *
 * Kart bilgisi bu siteye hiç gelmez: müşteri iyzico'nun ödeme sayfasında kartını girer,
 * iyzico tarayıcıyı odeme_sonuc.php'ye geri gönderir, sonuç iyzico'ya imzalı istekle sorulup doğrulanır.
 * Resmî SDK kullanılmaz; kimlik doğrulama IYZWSv2 (HMAC-SHA256) ile elle yapılır.
 * Anahtarlar site_ayarlari tablosunda (grup 'odeme') durur ve yalnızca panelden girilir.
 */

const ODEME_KART = 'Kredi / Banka Kartı';
const IYZICO_ADRESLER = ['sandbox' => 'https://sandbox-api.iyzipay.com', 'canli' => 'https://api.iyzipay.com'];
const ODEME_ZAMAN_ASIMI_DK = 120;   // bu süre içinde ödenmeyen kartlı sipariş iptal edilir (stok geri döner)

/** ['aktif' => '0|1', 'ortam' => 'sandbox|canli', 'api_key' => '', 'secret_key' => ''] */
function odeme_ayarlari(PDO $db): array
{
    static $onbellek = null;
    if ($onbellek !== null) return $onbellek;
    $ayar = ['aktif' => '0', 'ortam' => 'sandbox', 'api_key' => '', 'secret_key' => ''];
    try {
        $q = $db->query("SELECT anahtar, deger FROM site_ayarlari WHERE grup = 'odeme'");
        foreach ($q->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
            $k = preg_replace('/^iyzico_/', '', $k);
            if (array_key_exists($k, $ayar)) $ayar[$k] = (string)$v;
        }
    } catch (PDOException $e) { /* tablo yoksa kapalı */ }
    if (!isset(IYZICO_ADRESLER[$ayar['ortam']])) $ayar['ortam'] = 'sandbox';
    return $onbellek = $ayar;
}

function odeme_ayar_kaydet(PDO $db, array $yeni): void
{
    $etiket = ['aktif' => 'Kartla ödeme açık', 'ortam' => 'iyzico ortamı', 'api_key' => 'iyzico API anahtarı', 'secret_key' => 'iyzico gizli anahtar'];
    $sil = $db->prepare("DELETE FROM site_ayarlari WHERE anahtar = ?");
    $ekle = $db->prepare("INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES (?, ?, ?, 'odeme')");
    foreach ($yeni as $k => $v) {
        if (!isset($etiket[$k])) continue;
        $sil->execute(["iyzico_$k"]);
        $ekle->execute(["iyzico_$k", (string)$v, $etiket[$k]]);
    }
}

/** Kartla ödeme müşteriye sunulabilir mi? (açık + iki anahtar da girilmiş) */
function kart_odeme_acik(array $ayar): bool
{
    return $ayar['aktif'] === '1' && $ayar['api_key'] !== '' && $ayar['secret_key'] !== '';
}

function iyzico_adres(array $ayar): string
{
    // Testlerde sahte iyzico sunucusu kullanılır (yalnızca test kopyasında tanımlanır)
    if (defined('IYZICO_TEST_ADRES')) return IYZICO_TEST_ADRES;
    return IYZICO_ADRESLER[$ayar['ortam']] ?? IYZICO_ADRESLER['sandbox'];
}

/** iyzico'nun imza kuralı: tutarlarda sondaki sıfırlar atılır (50.00 → 50, 10.50 → 10.5) */
function iyzico_tutar($t): string
{
    $s = number_format(round((float)$t, 2), 2, '.', '');
    return rtrim(rtrim($s, '0'), '.');
}

/** Gizli anahtarın yalnızca son 4 karakteri gösterilir */
function anahtar_maskele(string $a): string
{
    return $a === '' ? '' : '••••' . mb_substr($a, -4);
}

/**
 * İmzalı POST isteği. Dönüş: çözülmüş JSON dizisi; ağ/biçim hatasında
 * ['status' => 'failure', 'errorMessage' => '...'].
 */
function iyzico_istek(array $ayar, string $yol, array $govde): array
{
    $json = json_encode($govde, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $rnd = bin2hex(random_bytes(8));
    $imza = bin2hex(hash_hmac('sha256', $rnd . $yol . $json, $ayar['secret_key'], true));
    $yetki = 'IYZWSv2 ' . base64_encode('apiKey:' . $ayar['api_key'] . '&randomKey:' . $rnd . '&signature:' . $imza);
    $c = curl_init(iyzico_adres($ayar) . $yol);
    curl_setopt_array($c, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $json,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', "Authorization: $yetki", "x-iyzi-rnd: $rnd"],
    ]);
    $yanit = curl_exec($c);
    $hata = curl_error($c);
    curl_close($c);
    if ($yanit === false) {
        error_log("iyzico bağlantı hatası ($yol): $hata");
        return ['status' => 'failure', 'errorMessage' => 'Ödeme sistemine bağlanılamadı. Lütfen biraz sonra tekrar deneyin.'];
    }
    $veri = json_decode($yanit, true);
    if (!is_array($veri)) {
        error_log("iyzico beklenmeyen yanıt ($yol): " . substr($yanit, 0, 300));
        return ['status' => 'failure', 'errorMessage' => 'Ödeme sisteminden beklenmeyen bir yanıt geldi.'];
    }
    return $veri;
}

/** Ödeme sonucu (Checkout Form retrieve) yanıtının imzasını doğrular */
function iyzico_sonuc_imzasi_dogru(array $ayar, array $c): bool
{
    if (empty($c['signature']) || !is_string($c['signature'])) return false;
    $parca = [
        (string)($c['paymentStatus'] ?? ''), (string)($c['paymentId'] ?? ''), (string)($c['currency'] ?? ''),
        (string)($c['basketId'] ?? ''), (string)($c['conversationId'] ?? ''),
        iyzico_tutar($c['paidPrice'] ?? 0), iyzico_tutar($c['price'] ?? 0), (string)($c['token'] ?? ''),
    ];
    $beklenen = bin2hex(hash_hmac('sha256', implode(':', $parca), $ayar['secret_key'], true));
    return hash_equals($beklenen, strtolower($c['signature']));
}

/** Panelden "bağlantıyı dene": anahtarlar doğru mu? (kart BIN sorgusu; ücret/işlem oluşturmaz) */
function iyzico_baglanti_dene(array $ayar): array
{
    $c = iyzico_istek($ayar, '/payment/bin/check', ['locale' => 'tr', 'conversationId' => 'baglanti-testi', 'binNumber' => '552879']);
    return ($c['status'] ?? '') === 'success'
        ? [true, 'Bağlantı başarılı: anahtarlar doğru (' . (($ayar['ortam'] === 'canli') ? 'canlı' : 'test') . ' ortamı).']
        : [false, 'Bağlantı başarısız: ' . ($c['errorMessage'] ?? 'bilinmeyen hata')];
}

/**
 * Ödeme süresi dolan kartlı siparişleri iptal eder (stok ve hediye çeki geri döner).
 * Sipariş sayfası ve admin sayfaları açıldıkça çağrılır.
 */
function odeme_suresi_dolanlari_iptal(PDO $db): int
{
    try {
        $q = $db->prepare("SELECT siparis_id FROM siparisler WHERE odeme_durumu = 'Bekliyor' AND durum = 'Yeni' AND siparis_tarihi < ?");
        $q->execute([date('Y-m-d H:i:s', time() - ODEME_ZAMAN_ASIMI_DK * 60)]);
        $idler = $q->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return 0;
    }
    if (!$idler) return 0;
    require_once __DIR__ . '/siparis_islem.php';
    $n = 0;
    foreach ($idler as $id) {
        $db->prepare("UPDATE siparisler SET odeme_hata = ? WHERE siparis_id = ?")->execute(['Ödeme süresi doldu, sipariş otomatik iptal edildi.', $id]);
        if (in_array(siparis_durumu_degistir($db, (int)$id, 'İptal'), ['stok_iade', ''], true)) $n++;
    }
    return $n;
}
