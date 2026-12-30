<?php
/**
 * Splendora — Admin: İletişim formundan gelen mesajlar
 */
require 'guvenlik.php';
admin_kontrol();
include 'baglan.php';

$filtre = ($_GET['filtre'] ?? '') === 'okunmamis' ? 'okunmamis' : '';

// Okundu / okunmadı / sil
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $id    = (int)($_POST['id'] ?? 0);
    $islem = $_POST['islem'] ?? '';
    if ($id > 0) {
        if ($islem === 'okundu' || $islem === 'okunmadi') {
            $db->prepare("UPDATE mesajlar SET okundu = ? WHERE mesaj_id = ?")->execute([$islem === 'okundu' ? 1 : 0, $id]);
        } elseif ($islem === 'sil') {
            $db->prepare("DELETE FROM mesajlar WHERE mesaj_id = ?")->execute([$id]);
        }
    }
    $geri = ($_POST['filtre'] ?? '') === 'okunmamis' ? '?filtre=okunmamis' : '';
    header('Location: mesajlar.php' . $geri . ($islem !== 'sil' ? "#mesaj-$id" : ''));
    exit;
}

$toplam    = (int)$db->query("SELECT COUNT(*) FROM mesajlar")->fetchColumn();
$okunmamis = (int)$db->query("SELECT COUNT(*) FROM mesajlar WHERE okundu = 0")->fetchColumn();

$mesajlar = $db->query("SELECT * FROM mesajlar" . ($filtre ? " WHERE okundu = 0" : '') . " ORDER BY okundu ASC, mesaj_id DESC")
               ->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/yeni/logo-hilal.png?v=5">
    <title>Splendora Admin | Mesajlar</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
    <style>
        .filtreler { display: flex; gap: 8px; margin-bottom: 22px; }
        .filtre {
            font-size: 11px; font-weight: 500; letter-spacing: 1px; text-transform: uppercase; padding: 7px 14px;
            border-radius: 20px; border: 1px solid var(--border); background: var(--white); color: var(--muted); text-decoration: none;
        }
        .filtre.active, .filtre:hover { background: var(--pink); color: var(--rose-dark); border-color: var(--rose); }

        .mesaj {
            background: var(--white); border: 1px solid var(--border); border-radius: 18px; padding: 20px 24px;
            margin-bottom: 12px; scroll-margin-top: 90px; position: relative;
        }
        .mesaj.yeni { border-left: 4px solid var(--rose-dark); }
        .mesaj-ust { display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; margin-bottom: 10px; }
        .mesaj-ust strong { font-size: 14px; font-weight: 600; }
        .mesaj-ust .kimden { font-size: 12px; color: var(--muted); margin-top: 2px; }
        .mesaj-ust .kimden a { color: inherit; }
        .konu {
            display: inline-block; font-size: 10px; letter-spacing: 1px; text-transform: uppercase; font-weight: 600;
            background: var(--pink); color: var(--rose-dark); padding: 3px 9px; border-radius: 6px; margin-left: 8px;
        }
        .tarih { font-size: 11px; color: var(--muted); white-space: nowrap; }
        .metin { font-size: 14px; line-height: 1.7; white-space: pre-line; color: #444; }

        .eylemler { display: flex; gap: 8px; margin-top: 14px; flex-wrap: wrap; }
        .eylemler form { display: inline; }
        .eylem {
            display: inline-flex; align-items: center; gap: 6px; font-family: inherit; font-size: 11px; font-weight: 500;
            padding: 7px 12px; border-radius: 9px; border: 1px solid var(--border); background: var(--white);
            color: var(--text); cursor: pointer; text-decoration: none;
        }
        .eylem:hover { border-color: var(--rose-dark); color: var(--rose-dark); background: var(--pink); }
        .eylem.birincil { background: var(--rose); border-color: var(--rose); color: #555; }
        .eylem.sil:hover { border-color: var(--danger); color: var(--danger); background: #fef2f2; }

        .bos { text-align: center; padding: 60px 20px; color: var(--muted); background: var(--white); border: 1px solid var(--border); border-radius: 18px; }
        .bos i { font-size: 32px; color: var(--rose); margin-bottom: 12px; display: block; }

        @media (max-width: 900px) {
            .sidebar { display: none; }
            .main { margin-left: 0; }
        }
    </style>
</head>
<body>

<?php $aktif_admin = 'mesajlar'; include 'admin_menu.php'; ?>

<div class="main">
    <div class="topbar">
        <h1 class="topbar-title">Mesajlar</h1>
        <a href="iletisim.php" class="stat-pill" target="_blank"><i class="fas fa-external-link-alt" style="margin-right:6px;font-size:9px"></i>İletişim Sayfası</a>
    </div>

    <div class="content">
        <div class="filtreler">
            <a href="mesajlar.php" class="filtre <?= $filtre === '' ? 'active' : '' ?>">Tümü <b><?= $toplam ?></b></a>
            <a href="mesajlar.php?filtre=okunmamis" class="filtre <?= $filtre ? 'active' : '' ?>">Okunmamış <b><?= $okunmamis ?></b></a>
        </div>

        <?php if (!$mesajlar): ?>
            <div class="bos">
                <i class="fas fa-envelope-open"></i>
                <?= $filtre ? 'Okunmamış mesaj yok.' : 'Henüz mesaj gelmedi.' ?>
            </div>
        <?php endif; ?>

        <?php foreach ($mesajlar as $m): ?>
            <?php
            $yanit = 'mailto:' . rawurlencode($m['email'])
                   . '?subject=' . rawurlencode('Re: ' . $m['konu'] . ' — Splendora')
                   . '&body=' . rawurlencode("Merhaba {$m['ad']},\n\n\n\n---\n" . date('d.m.Y H:i', strtotime($m['tarih'])) . " tarihli mesajınız:\n" . $m['mesaj']);
            ?>
            <div class="mesaj <?= $m['okundu'] ? '' : 'yeni' ?>" id="mesaj-<?= (int)$m['mesaj_id'] ?>">
                <div class="mesaj-ust">
                    <div>
                        <strong><?= htmlspecialchars($m['ad']) ?></strong>
                        <span class="konu"><?= htmlspecialchars($m['konu']) ?></span>
                        <div class="kimden"><a href="mailto:<?= htmlspecialchars($m['email']) ?>"><?= htmlspecialchars($m['email']) ?></a></div>
                    </div>
                    <span class="tarih"><?= date('d.m.Y H:i', strtotime($m['tarih'])) ?></span>
                </div>
                <div class="metin"><?= htmlspecialchars($m['mesaj']) ?></div>

                <div class="eylemler">
                    <a class="eylem birincil" href="<?= htmlspecialchars($yanit) ?>"><i class="fas fa-reply"></i> E-postayla Yanıtla</a>
                    <form method="POST">
                        <?= csrf_input() ?>
                        <input type="hidden" name="id" value="<?= (int)$m['mesaj_id'] ?>">
                        <input type="hidden" name="filtre" value="<?= $filtre ?>">
                        <input type="hidden" name="islem" value="<?= $m['okundu'] ? 'okunmadi' : 'okundu' ?>">
                        <button class="eylem" type="submit">
                            <i class="fas <?= $m['okundu'] ? 'fa-envelope' : 'fa-check' ?>"></i>
                            <?= $m['okundu'] ? 'Okunmadı yap' : 'Okundu yap' ?>
                        </button>
                    </form>
                    <form method="POST" onsubmit="return confirm('Bu mesaj kalıcı olarak silinecek. Emin misin?')">
                        <?= csrf_input() ?>
                        <input type="hidden" name="id" value="<?= (int)$m['mesaj_id'] ?>">
                        <input type="hidden" name="filtre" value="<?= $filtre ?>">
                        <input type="hidden" name="islem" value="sil">
                        <button class="eylem sil" type="submit"><i class="fas fa-trash"></i> Sil</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

</body>
</html>
