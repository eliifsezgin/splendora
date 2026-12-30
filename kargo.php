<?php
/**
 * Splendora — Kargo firmaları ve takip bilgisi yardımcıları.
 * Firmaların gönderi sorgulama adres biçimleri değişebildiği için takip numarası adrese eklenmez;
 * siparişe özel takip bağlantısı (firmanın SMS/e-postasındaki) panelden girilebilir.
 */
const KARGO_FIRMALARI = [
    'Yurtiçi Kargo' => 'https://www.yurticikargo.com',
    'Aras Kargo'    => 'https://www.araskargo.com.tr',
    'MNG Kargo'     => 'https://www.mngkargo.com.tr',
    'PTT Kargo'     => 'https://www.ptt.gov.tr',
    'Sürat Kargo'   => 'https://www.suratkargo.com.tr',
    'UPS'           => 'https://www.ups.com/tr',
    'Diğer'         => '',
];

/** Takip numarası: harf, rakam, tire; 4–60 karakter. Boşluklar atılır. Geçersizse null. */
function kargo_no_temizle(string $no): ?string
{
    $no = strtoupper(preg_replace('/\s+/', '', $no));
    return preg_match('/^[A-Z0-9\-]{4,60}$/', $no) ? $no : null;
}

/** Takip bağlantısı yalnızca https olabilir; boş → '', geçersiz → null */
function kargo_link_temizle(string $link): ?string
{
    $link = trim($link);
    if ($link === '') return '';
    $p = parse_url($link);
    if (($p['scheme'] ?? '') !== 'https' || empty($p['host']) || preg_match('/[\s"\'<>]/', $link) || strlen($link) > 255) return null;
    return $link;
}

/** Müşteriye gösterilecek takip adresi: siparişe özel bağlantı, yoksa firmanın sitesi ('' olabilir) */
function kargo_takip_adresi(array $siparis): string
{
    if (!empty($siparis['kargo_link'])) return $siparis['kargo_link'];
    return KARGO_FIRMALARI[$siparis['kargo_firmasi'] ?? ''] ?? '';
}

/* ── Kargo ücreti ayarları (site_ayarlari, grup 'kargo'; düzenleme: hediye_paketi.php → "Sipariş Ayarları") ──
 * ucret 0 → kargo her zaman ücretsiz. esik > 0 → ürün ara toplamı (indirimlerden önce) eşik ve üzerindeyse ücretsiz. */
const KARGO_VARSAYILAN = ['ucret' => '0', 'esik' => '0'];

function kargo_ayarlari(PDO $db): array
{
    static $onbellek = null;
    if ($onbellek !== null) return $onbellek;
    $ayar = KARGO_VARSAYILAN;
    try {
        foreach ($db->query("SELECT anahtar, deger FROM site_ayarlari WHERE grup = 'kargo'")->fetchAll(PDO::FETCH_KEY_PAIR) as $a => $d) {
            $k = substr($a, strlen('kargo_'));
            if (array_key_exists($k, $ayar)) $ayar[$k] = (string)$d;
        }
    } catch (PDOException $e) { /* tablo yok: ücretsiz */ }
    return $onbellek = ['ucret' => max(0.0, round((float)$ayar['ucret'], 2)), 'esik' => max(0.0, round((float)$ayar['esik'], 2))];
}

function kargo_ayar_kaydet(PDO $db, float $ucret, float $esik): void
{
    $sil = $db->prepare("DELETE FROM site_ayarlari WHERE anahtar = ?");
    $ekle = $db->prepare("INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES (?, ?, ?, 'kargo')");
    $db->beginTransaction();
    try {
        foreach (['ucret' => [$ucret, 'Kargo ücreti (TL)'], 'esik' => [$esik, 'Ücretsiz kargo sınırı (TL)']] as $k => [$d, $e]) {
            $sil->execute(['kargo_' . $k]);
            $ekle->execute(['kargo_' . $k, (string)$d, $e]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** Siparişin kargo ücreti: ürün ara toplamına (indirimlerden önce) göre */
function kargo_ucreti_hesapla(array $ayar, float $ara_toplam): float
{
    if ($ayar['ucret'] <= 0) return 0.0;
    if ($ayar['esik'] > 0 && $ara_toplam >= $ayar['esik']) return 0.0;
    return $ayar['ucret'];
}

/** Müşteriye kısa açıklama: "Kargo ücretsiz" / "Kargo 49,90 ₺ · 1.500 ₺ ve üzeri ücretsiz" */
function kargo_kural_yaz(array $ayar): string
{
    $tl = fn($t) => number_format($t, fmod($t, 1) ? 2 : 0, ',', '.') . ' ₺';
    if ($ayar['ucret'] <= 0) return 'Kargo ücretsiz';
    return 'Kargo ' . $tl($ayar['ucret']) . ($ayar['esik'] > 0 ? ' · ' . $tl($ayar['esik']) . ' ve üzeri siparişlerde ücretsiz' : '');
}
