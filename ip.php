<?php
declare(strict_types=1);
header('Content-Type: image/png');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (!extension_loaded('gd')) { http_response_code(500); exit; }
$im = imagecreatetruecolor(260, 38);
$white = imagecolorallocate($im, 255, 255, 255);
$black = imagecolorallocate($im, 0, 0, 0);
imagefill($im, 0, 0, $white);
$ip = $_SERVER['REMOTE_ADDR'] ?? 'не определён';
$agent = $_SERVER['HTTP_USER_AGENT'] ?? 'не определён';
imagestring($im, 2, 3, 2, 'IP: ' . substr($ip, 0, 36), $black);
imagestring($im, 1, 3, 19, 'Браузер: ' . substr($agent, 0, 48), $black);
imagepng($im);
imagedestroy($im);
?>