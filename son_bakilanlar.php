<?php
/**
 * Splendora — "Son baktıklarınız" şeridi için ürün kartları (HTML parçası)
 * GET ids=3,7,12 (tarayıcının localStorage'ından; en yeni önce). Sunucuda hiçbir şey saklanmaz.
 */
require 'guvenlik.php';
include 'baglan.php';
require_once 'yardimci.php';

const SON_BAKILAN_EN_COK = 12;

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, max-age=60');
header('X-Robots-Tag: noindex');

$idler = [];
foreach (explode(',', (string)($_GET['ids'] ?? '')) as $parca) {
    $id = filter_var(trim($parca), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id && !in_array($id, $idler, true)) $idler[] = $id;
    if (count($idler) >= SON_BAKILAN_EN_COK) break;
}
if (!$idler) exit;

$q = $db->prepare("SELECT u.*, k.kategori_adi FROM urunler u LEFT JOIN kategoriler k ON k.kategori_id = u.kategori_id
                   WHERE u.urun_id IN (" . implode(',', array_fill(0, count($idler), '?')) . ")");
$q->execute($idler);
$urunler = [];
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $u) $urunler[(int)$u['urun_id']] = $u;

foreach ($idler as $id):
    if (!isset($urunler[$id])) continue;
    $u = $urunler[$id];
?>
<a class="son-kart" href="urun.php?id=<?= $id ?>" data-id="<?= $id ?>">
    <span class="son-kart-gorsel">
        <?php if (!empty($u['gorsel'])): ?><img src="uploads/<?= htmlspecialchars($u['gorsel']) ?>" alt="" loading="lazy"><?php else: ?><i class="fas fa-gem"></i><?php endif; ?>
        <?php if ((int)$u['stok'] <= 0): ?><span class="son-kart-rozet">Tükendi</span><?php endif; ?>
    </span>
    <small><?= htmlspecialchars($u['kategori_adi'] ?? '') ?></small>
    <strong><?= htmlspecialchars($u['urun_adi']) ?></strong>
    <span class="son-kart-fiyat"><?= fiyat_html($u) ?></span>
</a>
<?php endforeach;
