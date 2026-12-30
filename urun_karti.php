<?php
/**
 * Tek ürün kartı. Döngü içinde $u (urunler + kategori_adi) tanımlıyken include edilir.
 * Stiller assets/magaza.css (.prod-card), yardımcılar yardimci.php.
 */
?>
        <div class="prod-card" data-kat="<?= (int)$u['kategori_id'] ?>">
            <button type="button" class="fav-btn" data-fav="<?= (int)$u['urun_id'] ?>" onclick="favoriDegistir(<?= (int)$u['urun_id'] ?>)"
                    aria-pressed="false" aria-label="<?= htmlspecialchars($u['urun_adi']) ?> favorilere ekle"><i class="far fa-heart"></i></button>
            <a href="urun.php?id=<?= (int)$u['urun_id'] ?>" class="prod-link">
                <div class="prod-img-box">
                    <?php if (!empty($u['gorsel'])): ?>
                        <img src="uploads/<?= htmlspecialchars($u['gorsel']) ?>"
                             alt="<?= htmlspecialchars($u['urun_adi']) ?>" class="prod-img" loading="lazy">
                    <?php else: ?>
                        <i class="fas fa-gem" style="font-size:40px;color:#e8c4c7;"></i>
                    <?php endif; ?>
                    <div class="prod-rozetler">
                        <?php if (indirim_yuzde($u)): ?>
                            <span class="indirim-rozet">%<?= indirim_yuzde($u) ?></span>
                        <?php endif; ?>
                        <?php if ($u['stok'] <= 3): ?>
                            <span class="prod-rozet">Son <?= (int)$u['stok'] ?> adet</span>
                        <?php endif; ?>
                    </div>
                    <span class="prod-incele">İncele</span>
                </div>
                <div class="prod-info">
                    <small><?= htmlspecialchars($u['kategori_adi'] ?? '') ?></small>
                    <h4><?= htmlspecialchars($u['urun_adi']) ?></h4>
                </div>
            </a>
            <div class="price-row">
                <span class="fiyat"><?= fiyat_html($u) ?></span>
                <?php if (secenekli_mi($u)): ?>
                    <a class="btn-action" href="urun.php?id=<?= (int)$u['urun_id'] ?>" title="<?= htmlspecialchars($u['secenek_turu']) ?> seç" aria-label="<?= htmlspecialchars($u['urun_adi']) ?>: <?= htmlspecialchars(mb_strtolower($u['secenek_turu'])) ?> seç">
                        <i class="fas fa-shopping-bag"></i>
                    </a>
                <?php else: ?>
                    <button class="btn-action" onclick='addToCart(<?= urun_sepet_json($u) ?>)' title="Sepete ekle" aria-label="<?= htmlspecialchars($u['urun_adi']) ?> sepete ekle">
                        <i class="fas fa-shopping-bag"></i>
                    </button>
                <?php endif; ?>
            </div>
        </div>
