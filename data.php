<?php
declare(strict_types=1);
header('Content-Type: image/png');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (!extension_loaded('gd')) { http_response_code(500); exit; }
$im = imagecreatetruecolor(92, 30);
$white = imagecolorallocate($im, 255, 255, 255);
$red = imagecolorallocate($im, 190, 0, 0);
imagefill($im, 0, 0, $white);
imagestring($im, 2, 2, 2, date('d.m.Y'), $red);
imagestring($im, 2, 2, 15, '[' . date('z') . ']', $red);
imagepng($im);
imagedestroy($im);
?>