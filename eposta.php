<?php
/**
 * Splendora — e-posta gönderimi (SMTP). Harici kütüphane yok.
 * Ayarlar site_ayarlari (grup 'eposta'), yalnızca panelden girilir. Her gönderim eposta_kayitlari tablosuna yazılır.
 * E-posta gönderilemezse sipariş vb. işlem asla durmaz; yalnızca kayda hata düşülür.
 */

const EPOSTA_ALANLAR = [
    'aktif' => 'E-posta gönderimi açık', 'sunucu' => 'SMTP sunucusu', 'port' => 'SMTP portu', 'guvenlik' => 'Şifreleme',
    'kullanici' => 'SMTP kullanıcı adı', 'sifre' => 'SMTP şifresi', 'gonderen' => 'Gönderen adresi', 'gonderen_ad' => 'Gönderen adı',
    'bildirim' => 'Mağaza bildirim adresi',
];
const EPOSTA_GUVENLIK = ['tls' => 'STARTTLS (genellikle 587)', 'ssl' => 'SSL/TLS (genellikle 465)', 'yok' => 'Şifresiz (önerilmez)'];

function eposta_ayarlari(PDO $db): array
{
    static $onbellek = null;
    if ($onbellek !== null) return $onbellek;
    $ayar = array_fill_keys(array_keys(EPOSTA_ALANLAR), '');
    $ayar = array_merge($ayar, ['aktif' => '0', 'port' => '587', 'guvenlik' => 'tls', 'gonderen_ad' => 'Splendora']);
    try {
        foreach ($db->query("SELECT anahtar, deger FROM site_ayarlari WHERE grup = 'eposta'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
            $k = preg_replace('/^eposta_/', '', $k);
            if (array_key_exists($k, $ayar)) $ayar[$k] = (string)$v;
        }
    } catch (PDOException $e) { /* tablo yoksa kapalı */ }
    return $onbellek = $ayar;
}

function eposta_ayar_kaydet(PDO $db, array $yeni): void
{
    $sil = $db->prepare("DELETE FROM site_ayarlari WHERE anahtar = ?");
    $ekle = $db->prepare("INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES (?, ?, ?, 'eposta')");
    foreach ($yeni as $k => $v) {
        if (!isset(EPOSTA_ALANLAR[$k])) continue;
        $sil->execute(["eposta_$k"]);
        $ekle->execute(["eposta_$k", (string)$v, EPOSTA_ALANLAR[$k]]);
    }
}

function eposta_acik(array $ayar): bool
{
    return $ayar['aktif'] === '1' && $ayar['sunucu'] !== '' && filter_var($ayar['gonderen'], FILTER_VALIDATE_EMAIL);
}

/** Başlıklara satır sonu sızmasın (başlık enjeksiyonu) */
function eposta_baslik_temizle(string $s): string
{
    return trim(preg_replace('/[\r\n\t]+/', ' ', $s));
}

function eposta_kodla(string $s): string
{
    return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
}

/**
 * SMTP ile gönderir. Dönüş: [bool başarılı, string hata].
 * $html gövde; düz metin sürümü otomatik üretilir.
 */
function smtp_gonder(array $ayar, string $alici, string $konu, string $html): array
{
    $alici = eposta_baslik_temizle($alici);
    if (!filter_var($alici, FILTER_VALIDATE_EMAIL)) return [false, 'Geçersiz alıcı adresi.'];
    $gonderen = eposta_baslik_temizle($ayar['gonderen']);
    $konu = eposta_baslik_temizle($konu);
    $ssl = $ayar['guvenlik'] === 'ssl';
    $port = (int)$ayar['port'] ?: ($ssl ? 465 : 587);
    $baglam = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
    $soket = @stream_socket_client(($ssl ? 'ssl://' : 'tcp://') . $ayar['sunucu'] . ':' . $port, $no, $mesaj, 15, STREAM_CLIENT_CONNECT, $baglam);
    if (!$soket) return [false, "Sunucuya bağlanılamadı ($no: $mesaj)."];
    stream_set_timeout($soket, 20);

    $oku = function () use ($soket): array {
        $tum = '';
        while (($satir = fgets($soket, 1024)) !== false) {
            $tum .= $satir;
            if (strlen($satir) < 4 || $satir[3] === ' ') break;   // çok satırlı yanıtın son satırı
        }
        return [(int)substr($tum, 0, 3), trim($tum)];
    };
    $komut = function (string $k, array $beklenen) use ($soket, $oku): void {
        fwrite($soket, $k . "\r\n");
        [$kod, $yanit] = $oku();
        if (!in_array($kod, $beklenen, true)) {
            // şifreyi hata mesajına yazma
            $gosterilen = str_starts_with($k, 'AUTH') || preg_match('/^[A-Za-z0-9+\/=]+$/', $k) ? '(kimlik bilgisi)' : $k;
            throw new RuntimeException("$gosterilen → $yanit");
        }
    };
    try {
        [$kod, $yanit] = $oku();
        if ($kod !== 220) throw new RuntimeException("Sunucu karşılaması: $yanit");
        $ad = preg_replace('/[^A-Za-z0-9.\-]/', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
        $komut("EHLO $ad", [250]);
        if ($ayar['guvenlik'] === 'tls') {
            $komut('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($soket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('TLS bağlantısı kurulamadı.');
            }
            $komut("EHLO $ad", [250]);
        }
        if ($ayar['kullanici'] !== '') {
            $komut('AUTH LOGIN', [334]);
            $komut(base64_encode($ayar['kullanici']), [334]);
            $komut(base64_encode($ayar['sifre']), [235]);
        }
        $komut("MAIL FROM:<$gonderen>", [250]);
        $komut("RCPT TO:<$alici>", [250, 251]);
        $komut('DATA', [354]);

        $sinir = 'spl_' . bin2hex(random_bytes(8));
        $metin = trim(html_entity_decode(strip_tags(preg_replace(['/<br\s*\/?>/i', '/<\/(p|div|tr|h[1-6])>/i'], "\n", $html)), ENT_QUOTES, 'UTF-8'));
        $metin = preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $metin));
        $alan = substr(strrchr($gonderen, '@'), 1);
        $basliklar = [
            'Date: ' . date('r'),
            'From: ' . eposta_kodla(eposta_baslik_temizle($ayar['gonderen_ad'] ?: 'Splendora')) . " <$gonderen>",
            "To: <$alici>",
            'Subject: ' . eposta_kodla($konu),
            'Message-ID: <' . bin2hex(random_bytes(12)) . "@$alan>",
            'MIME-Version: 1.0',
            "Content-Type: multipart/alternative; boundary=\"$sinir\"",
        ];
        $govde = implode("\r\n", $basliklar) . "\r\n\r\n"
            . "--$sinir\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($metin))
            . "--$sinir\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
            . "--$sinir--\r\n";
        // base64 satırları "." ile başlamaz; yine de SMTP nokta kuralı uygulanır
        $govde = preg_replace('/^\./m', '..', $govde);
        fwrite($soket, $govde . ".\r\n");
        [$kod, $yanit] = $oku();
        if ($kod !== 250) throw new RuntimeException("İleti kabul edilmedi: $yanit");
        fwrite($soket, "QUIT\r\n");
        fclose($soket);
        return [true, ''];
    } catch (RuntimeException $e) {
        @fwrite($soket, "QUIT\r\n");
        @fclose($soket);
        return [false, mb_substr($e->getMessage(), 0, 240)];
    }
}

/**
 * Ayarlar açıksa gönderir ve kaydeder. Kapalıysa hiçbir şey yapmaz (false döner).
 * $zorla: panelden "deneme e-postası" için (kapalı olsa da sunucu bilgisi doluysa dener).
 */
function eposta_gonder(PDO $db, string $alici, string $konu, string $html, bool $zorla = false): bool
{
    $ayar = eposta_ayarlari($db);
    if (!eposta_acik($ayar) && !($zorla && $ayar['sunucu'] !== '' && filter_var($ayar['gonderen'], FILTER_VALIDATE_EMAIL))) return false;
    [$ok, $hata] = smtp_gonder($ayar, $alici, $konu, $html);
    try {
        $db->prepare("INSERT INTO eposta_kayitlari (alici, konu, durum, hata, tarih) VALUES (?, ?, ?, ?, ?)")
           ->execute([mb_substr($alici, 0, 150), mb_substr($konu, 0, 200), $ok ? 'Gönderildi' : 'Hata', $ok ? null : $hata, date('Y-m-d H:i:s')]);
    } catch (PDOException $e) { /* kayıt tutulamazsa da devam */ }
    if (!$ok) error_log("E-posta gönderilemedi ($alici): $hata");
    return $ok;
}
