<?php
/**
 * Splendora — İletişim ve sosyal medya ayarları (site_ayarlari: grup 'iletisim' ve 'sosyal').
 * Düzenleme: iletisim_ayarlari.php (admin). Boş bırakılan bilgi vitrinde hiç gösterilmez
 * (ör. WhatsApp numarası yoksa WhatsApp düğmesi çıkmaz).
 */

const ILETISIM_ALANLAR = [
    // kısa ad => [anahtar, etiket, grup]
    'whatsapp'       => ['iletisim_whatsapp',       'WhatsApp numarası',        'iletisim'],
    'whatsapp_mesaj' => ['iletisim_whatsapp_mesaj', 'WhatsApp hazır mesajı',    'iletisim'],
    'telefon'        => ['iletisim_telefon',        'Telefon',                  'iletisim'],
    'email'          => ['iletisim_email',          'E-posta',                  'iletisim'],
    'instagram'      => ['sosyal_instagram',        'Instagram',                'sosyal'],
    'pinterest'      => ['sosyal_pinterest',        'Pinterest',                'sosyal'],
    'tiktok'         => ['sosyal_tiktok',           'TikTok',                   'sosyal'],
];
const ILETISIM_VARSAYILAN_MESAJ = 'Merhaba, Splendora hakkında bilgi almak istiyorum.';
const SOSYAL_ALAN_ADI = ['instagram' => 'instagram.com', 'pinterest' => 'pinterest.com', 'tiktok' => 'tiktok.com'];

/** Kayıtlı ayarlar (eksikler boş; eski '#' yer tutucuları boş sayılır). Sayfa başına bir kez okunur. */
function iletisim_ayarlari(PDO $db): array
{
    static $onbellek = null;
    if ($onbellek !== null) return $onbellek;
    $ayar = array_fill_keys(array_keys(ILETISIM_ALANLAR), '');
    try {
        $anahtarlar = array_column(ILETISIM_ALANLAR, 0);
        $s = $db->prepare("SELECT anahtar, deger FROM site_ayarlari WHERE anahtar IN (" . implode(',', array_fill(0, count($anahtarlar), '?')) . ")");
        $s->execute($anahtarlar);
        $bul = array_flip($anahtarlar);
        $kisalar = array_keys(ILETISIM_ALANLAR);
        foreach ($s->fetchAll(PDO::FETCH_KEY_PAIR) as $anahtar => $deger) {
            $deger = trim((string)$deger);
            $ayar[$kisalar[$bul[$anahtar]]] = $deger === '#' ? '' : $deger;
        }
    } catch (PDOException $e) { /* tablo yok: hepsi boş */ }
    return $onbellek = $ayar;
}

function iletisim_kaydet(PDO $db, array $degerler): void
{
    $sil = $db->prepare("DELETE FROM site_ayarlari WHERE anahtar = ?");
    $ekle = $db->prepare("INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES (?, ?, ?, ?)");
    $db->beginTransaction();
    try {
        foreach (ILETISIM_ALANLAR as $kisa => [$anahtar, $etiket, $grup]) {
            if (!array_key_exists($kisa, $degerler)) continue;
            $sil->execute([$anahtar]);
            $ekle->execute([$anahtar, (string)$degerler[$kisa], $etiket, $grup]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** "0532 123 45 67", "+90 532…", "532…" → "905321234567"; geçersizse null. */
function whatsapp_numara(string $girdi): ?string
{
    $n = preg_replace('/\D+/', '', $girdi);
    if ($n === '') return null;
    if (strlen($n) === 11 && $n[0] === '0') $n = '90' . substr($n, 1);        // 05xx…
    elseif (strlen($n) === 10 && $n[0] === '5') $n = '90' . $n;              // 5xx…
    elseif (str_starts_with($n, '00')) $n = substr($n, 2);                   // 0090…
    return preg_match('/^[1-9]\d{9,14}$/', $n) ? $n : null;
}

/** 905321234567 → "+90 532 123 45 67" (Türkiye dışı numaralar olduğu gibi) */
function whatsapp_goster(string $n): string
{
    return preg_match('/^90(\d{3})(\d{3})(\d{2})(\d{2})$/', $n, $m) ? "+90 $m[1] $m[2] $m[3] $m[4]" : '+' . $n;
}

/** WhatsApp sohbet bağlantısı (hazır mesajla); numara yoksa '' */
function whatsapp_link(array $ayar, string $mesaj = ''): string
{
    if ($ayar['whatsapp'] === '') return '';
    $mesaj = $mesaj !== '' ? $mesaj : ($ayar['whatsapp_mesaj'] !== '' ? $ayar['whatsapp_mesaj'] : ILETISIM_VARSAYILAN_MESAJ);
    return 'https://wa.me/' . $ayar['whatsapp'] . '?text=' . rawurlencode($mesaj);
}

/** Sosyal medya: tam adres ya da kullanıcı adı (@splendora) → https adresi; geçersizse null, boşsa ''. */
function sosyal_link(string $ag, string $girdi): ?string
{
    $girdi = trim($girdi);
    if ($girdi === '' || $girdi === '#') return '';
    $alan = SOSYAL_ALAN_ADI[$ag];
    if (preg_match('/^@?([A-Za-z0-9._]{1,30})$/', $girdi, $m)) {
        return "https://www.$alan/" . ($ag === 'tiktok' ? '@' : '') . $m[1] . ($ag === 'tiktok' ? '' : '/');
    }
    if (!preg_match('#^https?://#i', $girdi)) $girdi = 'https://' . $girdi;
    $p = parse_url($girdi);
    $host = strtolower($p['host'] ?? '');
    if (!$host || !($host === $alan || str_ends_with($host, ".$alan")) || preg_match('/[\s"\'<>]/', $girdi)) return null;
    return 'https://' . $host . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
}

/** Vitrin için sosyal medya simgeleri: adres girilmişse bağlantı, girilmemişse süs simgesi. */
function sosyal_simgeler(array $ayar): string
{
    $html = '';
    foreach (['instagram' => 'Instagram', 'pinterest' => 'Pinterest', 'tiktok' => 'TikTok'] as $ag => $ad) {
        $ikon = '<i class="fab fa-' . $ag . '" title="' . $ad . '"></i>';
        $html .= $ayar[$ag] !== ''
            ? '<a href="' . htmlspecialchars($ayar[$ag]) . '" target="_blank" rel="noopener" aria-label="' . $ad . '">' . $ikon . '</a>'
            : $ikon;
    }
    return $html;
}
