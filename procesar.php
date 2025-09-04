<?php
// Configuración básica
set_time_limit(0);
ini_set('memory_limit', '512M');

// Soporte para Server-Sent Events (SSE)
if (isset($_GET['sse'])) {
    $fit_mode = isset($_GET['fit_mode']) ? $_GET['fit_mode'] : 'cover';
    $align_h = isset($_GET['align_h']) ? $_GET['align_h'] : 'center';
    $align_v = isset($_GET['align_v']) ? $_GET['align_v'] : 'center';
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('Connection: keep-alive');
    // Procesamiento real y generación de ZIP
    $imagenes = isset($_GET['imagenes']) ? trim($_GET['imagenes']) : '';
    $dimension_mode = $_GET['dimension_mode'] ?? 'dimensions';
    $ancho = isset($_GET['ancho']) ? intval($_GET['ancho']) : 360;
    $alto = isset($_GET['alto']) ? intval($_GET['alto']) : 360;
    $ancho_only = isset($_GET['ancho_only']) ? intval($_GET['ancho_only']) : null;
    $percentage = isset($_GET['percentage']) ? intval($_GET['percentage']) : 80;
    $filesize = isset($_GET['filesize']) ? intval($_GET['filesize']) : 120;
    $formato = $_GET['formato'] ?? 'jpg';
    $ppp = isset($_GET['ppp']) ? intval($_GET['ppp']) : 72;
    $transparencia = isset($_GET['transparencia']);
    $bgcolor = isset($_GET['bgcolor']) ? trim($_GET['bgcolor']) : '#ffffff';
    if (preg_match('/^#?([a-fA-F0-9]{6})$/', ltrim($bgcolor, '#'), $m)) {
        $bg_r = hexdec(substr($m[1], 0, 2));
        $bg_g = hexdec(substr($m[1], 2, 2));
        $bg_b = hexdec(substr($m[1], 4, 2));
    } else {
        $bg_r = $bg_g = $bg_b = 255;
    }
    $tipo_imagen = isset($_GET['tipo_imagen']) ? trim($_GET['tipo_imagen']) : 'Banner';
    $tipo_plural = [
        'Banner' => 'Banners',
        'Icon' => 'Icons',
        'Additional image' => 'Additional Images',
    ];
    $tipo_imagen_plural = isset($tipo_plural[$tipo_imagen]) ? $tipo_plural[$tipo_imagen] : $tipo_imagen . 's';
    $nombre_post = isset($_GET['nombre_post']) ? trim($_GET['nombre_post']) : 'Post';

    $urls = preg_split('/\r?\n/', $imagenes);
    $urls = array_filter(array_map('trim', $urls));
    $total = count($urls);
    echo "data: Iniciando procesamiento...\n\n";
    ob_flush();
    flush();
    echo "data: Descargando $total imagen" . ($total == 1 ? '' : 'es') . "...\n\n";
    ob_flush();
    flush();

    $zip = new ZipArchive();
    $nombre_base = trim($tipo_imagen_plural . '-' . $nombre_post);
    $nombre_base = preg_replace('/[\/:*?"<>|]/', '', $nombre_base);
    if ($nombre_base === $tipo_imagen . '-') {
        $nombre_base = $tipo_imagen;
    }
    $zipname = tempnam(sys_get_temp_dir(), 'imgs_') . '.zip';
    if ($zip->open($zipname, ZipArchive::CREATE) !== TRUE) {
        echo "data: Error al crear el archivo ZIP.\n\n";
        ob_flush();
        flush();
        exit;
    }

    $i = 1;
    foreach ($urls as $url) {
        echo "data: Procesando imagen $i de $total...\n\n";
        ob_flush();
        flush();
        $url = trim($url);
        if (!$url) {
            $i++;
            continue;
        }
        $img_data = @file_get_contents($url);
        if ($img_data === false) {
            $i++;
            continue;
        }
        $img = @imagecreatefromstring($img_data);
        if (!$img) {
            $i++;
            continue;
        }
        if (function_exists('exif_read_data') && ($formato === 'jpg' || $formato === 'jpeg')) {
            ob_start();
            imagejpeg($img, null, 100);
            $img_data = ob_get_clean();
        }
        $final_img = null;
        $final_width = imagesx($img);
        $final_height = imagesy($img);
        if ($dimension_mode === 'dimensions') {
            $src_ratio = $final_width / $final_height;
            $dst_ratio = $ancho / $alto;
            if ($fit_mode === 'cover') {
                // --- COVER: recorta y rellena ---
                if ($src_ratio > $dst_ratio) {
                    // Imagen más ancha: recortar lados
                    $crop_height = $final_height;
                    $crop_width = intval($final_height * $dst_ratio);
                    // Alineación horizontal
                    if ($align_h === 'left') {
                        $src_x = 0;
                    } elseif ($align_h === 'right') {
                        $src_x = $final_width - $crop_width;
                    } else {
                        $src_x = intval(($final_width - $crop_width) / 2);
                    }
                    $src_y = 0;
                } else {
                    // Imagen más alta: recortar arriba y abajo
                    $crop_width = $final_width;
                    $crop_height = intval($final_width / $dst_ratio);
                    $src_x = 0;
                    // Alineación vertical
                    if ($align_v === 'top') {
                        $src_y = 0;
                    } elseif ($align_v === 'bottom') {
                        $src_y = $final_height - $crop_height;
                    } else {
                        $src_y = intval(($final_height - $crop_height) / 2);
                    }
                }
                $cropped = imagecreatetruecolor($crop_width, $crop_height);
                if ($formato === 'png' && $transparencia) {
                    imagealphablending($cropped, false);
                    imagesavealpha($cropped, true);
                    $transparent = imagecolorallocatealpha($cropped, 0, 0, 0, 127);
                    imagefilledrectangle($cropped, 0, 0, $crop_width, $crop_height, $transparent);
                }
                imagecopy($cropped, $img, 0, 0, $src_x, $src_y, $crop_width, $crop_height);
                $final_img = imagescale($cropped, $ancho, $alto, IMG_BICUBIC);
                imagedestroy($cropped);
            } else {
                // --- CONTAIN: ajusta y rellena con fondo ---
                $scale = min($ancho / $final_width, $alto / $final_height);
                $new_w = max(1, intval($final_width * $scale));
                $new_h = max(1, intval($final_height * $scale));
                $resized = imagescale($img, $new_w, $new_h, IMG_BICUBIC);
                // Crear imagen destino con fondo
                $final_img = imagecreatetruecolor($ancho, $alto);
                if ($formato === 'png' && $transparencia) {
                    imagealphablending($final_img, false);
                    imagesavealpha($final_img, true);
                    $transparent = imagecolorallocatealpha($final_img, 0, 0, 0, 127);
                    imagefilledrectangle($final_img, 0, 0, $ancho, $alto, $transparent);
                } else {
                    $bg = imagecolorallocate($final_img, $bg_r, $bg_g, $bg_b);
                    imagefilledrectangle($final_img, 0, 0, $ancho, $alto, $bg);
                }
                // Calcular posición según alineación
                if ($align_h === 'left') {
                    $dst_x = 0;
                } elseif ($align_h === 'right') {
                    $dst_x = $ancho - $new_w;
                } else {
                    $dst_x = intval(($ancho - $new_w) / 2);
                }
                if ($align_v === 'top') {
                    $dst_y = 0;
                } elseif ($align_v === 'bottom') {
                    $dst_y = $alto - $new_h;
                } else {
                    $dst_y = intval(($alto - $new_h) / 2);
                }
                imagecopy($final_img, $resized, $dst_x, $dst_y, 0, 0, $new_w, $new_h);
                imagedestroy($resized);
            }
        } elseif ($dimension_mode === 'widthonly' && $ancho_only) {
            $aspect = $final_height / $final_width;
            $new_height = intval($ancho_only * $aspect);
            if ($ancho_only > 0 && $new_height > 0) {
                $final_img = imagescale($img, $ancho_only, $new_height);
            } else {
                $final_img = $img;
            }
        } elseif ($dimension_mode === 'percentage') {
            $new_w = max(1, intval($final_width * $percentage / 100));
            $new_h = max(1, intval($final_height * $percentage / 100));
            $final_img = imagescale($img, $new_w, $new_h);
        } elseif ($dimension_mode === 'filesize') {
            $scale = 1.0;
            $max_bytes = $filesize * 1024;
            $best_img = $img;
            $best_size = strlen($img_data);
            $best_w = $final_width;
            $best_h = $final_height;
            $quality = 80;
            do {
                $scaled_w = max(1, intval($final_width * $scale));
                $scaled_h = max(1, intval($final_height * $scale));
                $tmp_img = imagescale($img, $scaled_w, $scaled_h);
                ob_start();
                if ($formato === 'png') {
                    imagepng($tmp_img, null, 9);
                } elseif ($formato === 'webp' && function_exists('imagewebp')) {
                    imagewebp($tmp_img, null, $quality);
                } else {
                    imagejpeg($tmp_img, null, $quality);
                }
                $img_out = ob_get_clean();
                $size = strlen($img_out);
                if ($size <= $max_bytes && $size < $best_size) {
                    $best_img = $tmp_img;
                    $best_size = $size;
                    $best_w = $scaled_w;
                    $best_h = $scaled_h;
                } else {
                    imagedestroy($tmp_img);
                }
                $scale -= 0.05;
                $quality = max(10, $quality - 2);
            } while ($scale > 0.1);
            if ($best_img !== $img) {
                $final_img = imagescale($img, $best_w, $best_h);
            } else {
                $final_img = $img;
            }
        } else {
            $final_img = $img;
        }
        ob_start();
        if ($formato === 'webp' && function_exists('imagewebp')) {
            imagewebp($final_img, null, 80);
        } else if ($formato === 'png') {
            if ($transparencia) {
                imagesavealpha($final_img, true);
            } else {
                $bg = imagecreatetruecolor(imagesx($final_img), imagesy($final_img));
                $white = imagecolorallocate($bg, 255, 255, 255);
                imagefilledrectangle($bg, 0, 0, imagesx($final_img), imagesy($final_img), $white);
                imagecopy($bg, $final_img, 0, 0, 0, 0, imagesx($final_img), imagesy($final_img));
                $final_img = $bg;
            }
            imagepng($final_img, null, 8);
        } else {
            imagejpeg($final_img, null, 80);
        }
        $img_out = ob_get_clean();
        if ($formato === 'jpg') {
            $img_out = set_jpeg_dpi($img_out, $ppp);
        }
        $original_size = strlen($img_data);
        $optimized_size = strlen($img_out);
        $save_data = $img_out;
        $save_ext = $formato;
        if ($optimized_size >= $original_size) {
            $save_data = $img_data;
            if (preg_match('/\.([a-zA-Z0-9]+)$/', parse_url($url, PHP_URL_PATH), $m)) {
                $save_ext = strtolower($m[1]);
                if (!in_array($save_ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) $save_ext = $formato;
            }
        }
        $nombre_base = trim($tipo_imagen . '-' . $nombre_post);
        $nombre_base = preg_replace('/[\/:*?"<>|]/', '', $nombre_base);
        if ($nombre_base === $tipo_imagen . '-') {
            $nombre_base = $tipo_imagen;
        }
        $nombre_archivo = $nombre_base . '-' . ($i);
        $zip->addFromString($nombre_archivo . '.' . $save_ext, $save_data);
        imagedestroy($img);
        if ($final_img !== $img) imagedestroy($final_img);
        echo "data: Redimensionando imagen $i...\n\n";
        ob_flush();
        flush();
        usleep(400000);
        echo "data: Imagen $i lista.\n\n";
        ob_flush();
        flush();
        usleep(300000);
        $i++;
    }
    echo "data: Empaquetando en ZIP...\n\n";
    ob_flush();
    flush();
    $zip->close();
    // Generar nombre seguro para el ZIP descargable
    $nombre_zip_descarga = preg_replace('/[\\/:*?"<>|]/', '', trim($tipo_imagen . '-' . $nombre_post));
    if ($nombre_zip_descarga === '' || $nombre_zip_descarga === '-') $nombre_zip_descarga = 'imagenes_procesadas';
    // Generar URL de descarga temporal con nombre personalizado
    $zip_url = 'download.php?file=' . urlencode($zipname) . '&nombre=' . urlencode($nombre_zip_descarga);
    echo "data: ZIP_READY:$zip_url\n\n";
    ob_flush();
    flush();
    exit;
    flush();
    usleep(600000);
    // Simula ZIP listo
    echo "data: ZIP_READY:/descarga-fake.zip\n\n";
    ob_flush();
    flush();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $imagenes = isset($_POST['imagenes']) ? trim($_POST['imagenes']) : '';
    $dimension_mode = $_POST['dimension_mode'] ?? 'dimensions';
    $ancho = isset($_POST['ancho']) ? intval($_POST['ancho']) : 360;
    $alto = isset($_POST['alto']) ? intval($_POST['alto']) : 360;
    $ancho_only = isset($_POST['ancho_only']) ? intval($_POST['ancho_only']) : null;
    $percentage = isset($_POST['percentage']) ? intval($_POST['percentage']) : 80;
    $filesize = isset($_POST['filesize']) ? intval($_POST['filesize']) : 120;
    $formato = $_POST['formato'] ?? 'jpg';
    // Forzar calidad y DPI recomendados
    $ppp = 72;
    $transparencia = isset($_POST['transparencia']);
    $ppp = isset($_POST['ppp']) ? intval($_POST['ppp']) : 72;
    // Color de fondo personalizado (hex)
    $bgcolor = isset($_POST['bgcolor']) ? trim($_POST['bgcolor']) : '#ffffff';
    // Convertir a RGB
    if (preg_match('/^#?([a-fA-F0-9]{6})$/', ltrim($bgcolor, '#'), $m)) {
        $bg_r = hexdec(substr($m[1], 0, 2));
        $bg_g = hexdec(substr($m[1], 2, 2));
        $bg_b = hexdec(substr($m[1], 4, 2));
    } else {
        $bg_r = $bg_g = $bg_b = 255;
    }
    $tipo_imagen = isset($_POST['tipo_imagen']) ? trim($_POST['tipo_imagen']) : 'Banner';
    // Pluralizar tipo de imagen para el nombre del ZIP/carpeta
    $tipo_plural = [
        'Banner' => 'Banners',
        'Icon' => 'Icons',
        'Additional image' => 'Additional Images',
    ];
    $tipo_imagen_plural = isset($tipo_plural[$tipo_imagen]) ? $tipo_plural[$tipo_imagen] : $tipo_imagen . 's';
    $nombre_post = isset($_POST['nombre_post']) ? trim($_POST['nombre_post']) : 'Post';

    if (!$imagenes) {
        exit('No se recibieron enlaces de imágenes.');
    }

    $urls = preg_split('/\r?\n/', $imagenes);
    $zip = new ZipArchive();
    // Generar nombre base seguro
    $nombre_base = trim($tipo_imagen_plural . '-' . $nombre_post);
    $nombre_base = preg_replace('/[\/:*?"<>|]/', '', $nombre_base); // quitar caracteres no válidos
    if ($nombre_base === $tipo_imagen . '-') {
        $nombre_base = $tipo_imagen;
    }
    $zipname = tempnam(sys_get_temp_dir(), 'imgs_') . '.zip';
    if ($zip->open($zipname, ZipArchive::CREATE) !== TRUE) {
        exit('No se pudo crear el archivo ZIP.');
    }

    foreach ($urls as $i => $url) {
        $url = trim($url);
        if (!$url) continue;
        $img_data = @file_get_contents($url);
        if ($img_data === false) continue;
        $img = @imagecreatefromstring($img_data);
        if (!$img) continue;
        // Eliminar metadatos EXIF (solo para JPEG)
        if (function_exists('exif_read_data') && ($formato === 'jpg' || $formato === 'jpeg')) {
            // Reescribir la imagen para limpiar metadatos
            ob_start();
            imagejpeg($img, null, 100);
            $img_data = ob_get_clean();
        }

        // Procesamiento según modo
        $final_img = null;
        $final_width = imagesx($img);
        $final_height = imagesy($img);
        if ($dimension_mode === 'dimensions') {
            // Si es Banner, recortar centrado tipo "cover" (rellena todo el área, puede perder bordes)
            if (strtolower($tipo_imagen) === 'banner') {
                $src_ratio = $final_width / $final_height;
                $dst_ratio = $ancho / $alto;
                if ($src_ratio > $dst_ratio) {
                    // Imagen más ancha: recortar lados
                    $crop_height = $final_height;
                    $crop_width = intval($final_height * $dst_ratio);
                    $src_x = intval(($final_width - $crop_width) / 2);
                    $src_y = 0;
                } else {
                    // Imagen más alta: recortar arriba y abajo
                    $crop_width = $final_width;
                    $crop_height = intval($final_width / $dst_ratio);
                    $src_x = 0;
                    $src_y = intval(($final_height - $crop_height) / 2);
                }
                // Crear imagen recortada
                $cropped = imagecreatetruecolor($crop_width, $crop_height);
                if ($formato === 'png' && $transparencia) {
                    imagealphablending($cropped, false);
                    imagesavealpha($cropped, true);
                    $transparent = imagecolorallocatealpha($cropped, 0, 0, 0, 127);
                    imagefilledrectangle($cropped, 0, 0, $crop_width, $crop_height, $transparent);
                }
                imagecopy($cropped, $img, 0, 0, $src_x, $src_y, $crop_width, $crop_height);
                // Redimensionar al tamaño destino
                $final_img = imagescale($cropped, $ancho, $alto, IMG_BICUBIC);
                imagedestroy($cropped);
            } else {
                // Escalado proporcional y centrado en lienzo del tamaño objetivo (sin distorsión ni recorte)
                $src_ratio = $final_width / $final_height;
                $dst_ratio = $ancho / $alto;
                if ($src_ratio > $dst_ratio) {
                    // Imagen más ancha que el destino
                    $new_width = $ancho;
                    $new_height = intval($ancho / $src_ratio);
                } else {
                    // Imagen más alta que el destino
                    $new_height = $alto;
                    $new_width = intval($alto * $src_ratio);
                }
                $resized = imagescale($img, $new_width, $new_height, IMG_BICUBIC);
                // Crear lienzo destino
                if ($formato === 'png' && $transparencia) {
                    $final_img = imagecreatetruecolor($ancho, $alto);
                    imagealphablending($final_img, false);
                    imagesavealpha($final_img, true);
                    $transparent = imagecolorallocatealpha($final_img, 0, 0, 0, 127);
                    imagefilledrectangle($final_img, 0, 0, $ancho, $alto, $transparent);
                } else {
                    $final_img = imagecreatetruecolor($ancho, $alto);
                    $bg = imagecolorallocate($final_img, $bg_r, $bg_g, $bg_b);
                    imagefilledrectangle($final_img, 0, 0, $ancho, $alto, $bg);
                }
                // Centrar la imagen escalada
                $dst_x = intval(($ancho - $new_width) / 2);
                $dst_y = intval(($alto - $new_height) / 2);
                imagecopy($final_img, $resized, $dst_x, $dst_y, 0, 0, $new_width, $new_height);
                imagedestroy($resized);
            }
        } elseif ($dimension_mode === 'widthonly' && $ancho_only) {
            // Calcular alto manteniendo aspecto
            $aspect = $final_height / $final_width;
            $new_height = intval($ancho_only * $aspect);
            if ($ancho_only > 0 && $new_height > 0) {
                $final_img = imagescale($img, $ancho_only, $new_height);
            } else {
                $final_img = $img;
            }
        } elseif ($dimension_mode === 'percentage') {
            $new_w = max(1, intval($final_width * $percentage / 100));
            $new_h = max(1, intval($final_height * $percentage / 100));
            $final_img = imagescale($img, $new_w, $new_h);
        } elseif ($dimension_mode === 'filesize') {
            // Redimensionar iterativamente hasta que el tamaño sea menor al solicitado
            $scale = 1.0;
            $max_bytes = $filesize * 1024;
            $best_img = $img;
            $best_size = strlen($img_data);
            $best_w = $final_width;
            $best_h = $final_height;
            $quality = 80;
            do {
                $scaled_w = max(1, intval($final_width * $scale));
                $scaled_h = max(1, intval($final_height * $scale));
                $tmp_img = imagescale($img, $scaled_w, $scaled_h);
                ob_start();
                if ($formato === 'png') {
                    imagepng($tmp_img, null, 9);
                } elseif ($formato === 'webp' && function_exists('imagewebp')) {
                    imagewebp($tmp_img, null, $quality);
                } else {
                    imagejpeg($tmp_img, null, $quality);
                }
                $img_out = ob_get_clean();
                $size = strlen($img_out);
                if ($size <= $max_bytes && $size < $best_size) {
                    $best_img = $tmp_img;
                    $best_size = $size;
                    $best_w = $scaled_w;
                    $best_h = $scaled_h;
                } else {
                    imagedestroy($tmp_img);
                }
                $scale -= 0.05;
                $quality = max(10, $quality - 2);
            } while ($scale > 0.1);
            if ($best_img !== $img) {
                $final_img = imagescale($img, $best_w, $best_h);
            } else {
                $final_img = $img;
            }
        } else {
            $final_img = $img;
        }

        // Guardar en formato y calidad deseada
        ob_start();
        if ($formato === 'webp' && function_exists('imagewebp')) {
            // WebP recomendado si está disponible
            imagewebp($final_img, null, 80);
        } else if ($formato === 'png') {
            if ($transparencia) {
                imagesavealpha($final_img, true);
            } else {
                // Rellenar fondo blanco si no se preserva transparencia
                $bg = imagecreatetruecolor(imagesx($final_img), imagesy($final_img));
                $white = imagecolorallocate($bg, 255, 255, 255);
                imagefilledrectangle($bg, 0, 0, imagesx($final_img), imagesy($final_img), $white);
                imagecopy($bg, $final_img, 0, 0, 0, 0, imagesx($final_img), imagesy($final_img));
                $final_img = $bg;
            }
            imagepng($final_img, null, 8); // compresión alta
        } else {
            imagejpeg($final_img, null, 80); // calidad recomendada
        }
        $img_out = ob_get_clean();

        // Insertar metadatos de DPI (solo JPEG)
        if ($formato === 'jpg') {
            $img_out = set_jpeg_dpi($img_out, $ppp);
        }

        // Comparar tamaños: si la "optimizada" pesa más, guardar la original
        $original_size = strlen($img_data);
        $optimized_size = strlen($img_out);
        $save_data = $img_out;
        $save_ext = $formato;
        if ($optimized_size >= $original_size) {
            // Usar la original, pero mantener la extensión original
            $save_data = $img_data;
            // Detectar extensión original
            if (preg_match('/\.([a-zA-Z0-9]+)$/', parse_url($url, PHP_URL_PATH), $m)) {
                $save_ext = strtolower($m[1]);
                if (!in_array($save_ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) $save_ext = $formato;
            }
        }

        // Limpiar nombre para archivo seguro
        $nombre_base = trim($tipo_imagen . '-' . $nombre_post);
        $nombre_base = preg_replace('/[\/:*?"<>|]/', '', $nombre_base); // quitar caracteres no válidos
        if ($nombre_base === $tipo_imagen . '-') {
            $nombre_base = $tipo_imagen;
        }
        // Añadir número correlativo para evitar sobrescribir
        $nombre_archivo = $nombre_base . '-' . ($i + 1);
        // Guardar directamente en la raíz del ZIP
        $zip->addFromString($nombre_archivo . '.' . $save_ext, $save_data);
        imagedestroy($img);
        if ($final_img !== $img) imagedestroy($final_img);
    }
    $zip->close();

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $tipo_imagen_plural . '-' . $nombre_post . '.zip"');
    header('Content-Length: ' . filesize($zipname));
    readfile($zipname);
    unlink($zipname);
    exit;
}

// Función para establecer DPI en JPEG
function set_jpeg_dpi($jpeg_data, $dpi)
{
    // Solo para JPEG, inserta el marcador APP0 con DPI
    if (substr($jpeg_data, 0, 2) !== "\xFF\xD8") return $jpeg_data;
    $app0 = "\xFF\xE0" . pack('n', 16) . 'JFIF\x00\x01\x01\x01' . pack('nn', $dpi, $dpi) . "\x00\x00";
    return substr($jpeg_data, 0, 2) . $app0 . substr($jpeg_data, 2);
}
