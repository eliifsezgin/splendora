<?php
/** Splendora — müşteri çıkışı (yalnızca POST + güvenlik anahtarı; sepet tarayıcıda kalır; hesaba bağlı favoriler bir sonraki sayfada tarayıcıdan temizlenir) */
require 'guvenlik.php';
require_once 'uye.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    uye_oturum_kapat();
}
header('Location: anasayfa.php');
exit;
