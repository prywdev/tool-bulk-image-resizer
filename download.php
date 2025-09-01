<?php
// download.php: Sirve archivos ZIP temporales y los elimina tras la descarga
if (!isset($_GET['file'])) {
    http_response_code(400);
    exit('Falta el parámetro de archivo.');
}
$file = $_GET['file'];
// Solo permitir archivos en el directorio temporal del sistema
$tmpdir = sys_get_temp_dir();
$real = realpath($file);
if (!$real || strpos($real, $tmpdir) !== 0 || !is_file($real)) {
    http_response_code(404);
    exit('Archivo no encontrado.');
}
header('Content-Type: application/zip');
$nombre = isset($_GET['nombre']) ? preg_replace('/[\\/:*?"<>|]/', '', $_GET['nombre']) : 'imagenes_procesadas';
if ($nombre === '') $nombre = 'imagenes_procesadas';
header('Content-Disposition: attachment; filename="' . $nombre . '.zip"');
header('Content-Length: ' . filesize($real));
readfile($real);
unlink($real); // Eliminar tras la descarga
exit;
