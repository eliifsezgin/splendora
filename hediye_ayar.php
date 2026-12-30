<?php
/**
 * Splendora — Hediye paketi ayarları (site_ayarlari, grup 'hediye'). Düzenleme: hediye_paketi.php (admin).
 * Ücret 0 ise paket ücretsizdir.
 */
const HEDIYE_VARSAYILAN = ['aktif' => '1', 'ucret' => '0'];
const HEDIYE_NOT_SINIR = 250;

function hediye_ayarlari(PDO $db): array
{
    $ayar = HEDIYE_VARSAYILAN;
    try {
        foreach ($db->query("SELECT anahtar, deger FROM site_ayarlari WHERE grup = 'hediye'")->fetchAll(PDO::FETCH_KEY_PAIR) as $a => $d) {
            $kisa = substr($a, strlen('hediye_'));
            if (array_key_exists($kisa, $ayar)) $ayar[$kisa] = (string)$d;
        }
    } catch (PDOException $e) { /* tablo yok: varsayılanlar */ }
    return $ayar;
}

function hediye_kaydet(PDO $db, array $degerler): void
{
    $etiket = ['aktif' => 'Hediye paketi seçeneği', 'ucret' => 'Hediye paketi ücreti (TL)'];
    $sil = $db->prepare("DELETE FROM site_ayarlari WHERE anahtar = ?");
    $ekle = $db->prepare("INSERT INTO site_ayarlari (anahtar, deger, etiket, grup) VALUES (?, ?, ?, 'hediye')");
    $db->beginTransaction();
    try {
        foreach ($etiket as $k => $e) {
            $sil->execute(['hediye_' . $k]);
            $ekle->execute(['hediye_' . $k, (string)($degerler[$k] ?? HEDIYE_VARSAYILAN[$k]), $e]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

function hediye_acik(array $ayar): bool { return $ayar['aktif'] === '1'; }
function hediye_ucreti(array $ayar): float { return max(0.0, round((float)$ayar['ucret'], 2)); }
/** "Ücretsiz" ya da "+49,90 ₺" */
function hediye_ucret_yaz(array $ayar): string
{
    $u = hediye_ucreti($ayar);
    return $u > 0 ? '+' . number_format($u, 2, ',', '.') . ' ₺' : 'Ücretsiz';
}
