<?php

require_once __DIR__ . "/conexion.php";

/*=============================================
GESTION DE IMAGENES DE PRODUCTOS

Reglas de seguridad aplicadas:
- Tipo de archivo validado con fileinfo (no con el
  MIME declarado por el navegador).
- Tamaño maximo 2 MB.
- El binario original NUNCA se copia al servidor:
  siempre se re-codifica con GD.
- Directorio destino derivado unicamente del id
  numerico del producto (sin datos del cliente).
- Rutas de borrado validadas contra la carpeta base.
- Se genera miniatura para catalogo y POS.
- Se prioriza WebP con respaldo a JPEG/PNG.
=============================================*/

class ModeloImagenes
{
    const MAX_BYTES = 2097152;      /* 2 MB */
    const LADO_IMAGEN = 1080;       /* imagen cuadrada para catalogo */
    const LADO_THUMB = 240;         /* miniatura cuadrada */
    const MAX_IMAGENES = 8;         /* imagenes por producto */
    const PREFERIR_WEBP = true;     /* WebP si el servidor lo soporta */

    /*---------------------------------------------
    RUTA BASE
    ---------------------------------------------*/

    static private function mdlBaseDir()
    {
        return realpath(__DIR__ . "/../vistas/img/productos");
    }

    static public function mdlThumb($ruta)
    {
        if (!$ruta) {
            return "";
        }
        $punto = strrpos($ruta, ".");
        if ($punto === false) {
            return $ruta;
        }
        return substr($ruta, 0, $punto) . "_thumb" . substr($ruta, $punto);
    }

    /*=============================================
    SUBIDA DE IMAGEN DE PRODUCTO
    $archivo: un elemento de $_FILES
    Devuelve la ruta relativa (ej: vistas/img/productos/12/main.webp)
    =============================================*/
    static public function mdlSubirProducto($archivo, $idProducto)
    {
        $idProducto = (int)$idProducto;
        if ($idProducto <= 0) {
            throw new Exception("Identificador de producto invalido.");
        }

        if (!is_array($archivo) || !isset($archivo["error"])) {
            throw new Exception("No se recibio ningun archivo.");
        }

        if ($archivo["error"] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($archivo["error"] !== UPLOAD_ERR_OK) {
            throw new Exception("No se pudo cargar el archivo (codigo " . $archivo["error"] . ").");
        }

        if (!is_file($archivo["tmp_name"]) || !is_readable($archivo["tmp_name"])) {
            throw new Exception("Archivo invalido.");
        }

        if ((int)$archivo["size"] > self::MAX_BYTES) {
            throw new Exception("La imagen supera el tamaño maximo de 2 MB.");
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo["tmp_name"]);
        $permitidos = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
        if (!isset($permitidos[$mime])) {
            throw new Exception("Formato no permitido. Use JPG, PNG o WebP.");
        }

        $origen = self::mdlCrearRecurso($archivo["tmp_name"], $mime);
        if ($origen === null) {
            throw new Exception("El archivo no es una imagen valida.");
        }

        $base = self::mdlBaseDir();
        if ($base === false) {
            imagedestroy($origen);
            throw new Exception("No existe la carpeta de imagenes de productos.");
        }

        $directorio = $base . DIRECTORY_SEPARATOR . $idProducto;
        if (!is_dir($directorio) && !mkdir($directorio, 0755, true)) {
            imagedestroy($origen);
            throw new Exception("No se pudo crear la carpeta del producto.");
        }

        $ancho = imagesx($origen);
        $alto = imagesy($origen);
        if ($ancho <= 0 || $alto <= 0) {
            imagedestroy($origen);
            throw new Exception("Imagen corrupta.");
        }

        $destino = self::mdlLienzoCuadrado($origen, self::LADO_IMAGEN);

        /* Se prioriza WebP: el formato de salida no depende del de entrada. */
        $extension = $permitidos[$mime];
        if (self::PREFERIR_WEBP && $extension !== "webp" && function_exists("imagewebp")) {
            $extension = "webp";
        }

        $nombre = "main." . $extension;
        $rutaAbsoluta = $directorio . DIRECTORY_SEPARATOR . $nombre;

        $extensionReal = self::mdlGuardar($destino, $rutaAbsoluta, $extension);
        imagedestroy($destino);

        /* Si el servidor no soporta el formato pedido se guardo con otro:
           se ajusta el nombre para que la extension coincida con el archivo. */
        if ($extensionReal !== $extension) {
            $rutaAbsoluta = $directorio . DIRECTORY_SEPARATOR . "main." . $extensionReal;
            $nombre = "main." . $extensionReal;
        }
        $rutaRelativa = "vistas/img/productos/" . $idProducto . "/" . $nombre;

        /* Miniatura */
        $thumb = self::mdlLienzoCuadrado($origen, self::LADO_THUMB);
        self::mdlGuardar($thumb, $directorio . DIRECTORY_SEPARATOR . "main_thumb." . $extensionReal, $extensionReal);
        imagedestroy($thumb);
        imagedestroy($origen);

        return $rutaRelativa;
    }

    /*=============================================
    GALERIA: LISTADO DE LAS IMAGENES DE UN PRODUCTO

    Si el producto no tiene filas en `producto_imagenes`
    (catalogo heredado) se synthesize una con `productos.imagen`,
    de modo que la galeria siempre refleje la portada real.
    =============================================*/
    static public function mdlListar($idProducto)
    {
        $idProducto = (int)$idProducto;

        $stmt = Conexion::conectar()->prepare(
            "SELECT id, id_producto, ruta, principal, orden
             FROM producto_imagenes
             WHERE id_producto = :id
             ORDER BY principal DESC, orden ASC, id ASC"
        );
        $stmt->bindValue(":id", $idProducto, PDO::PARAM_INT);
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $stmt = null;

        if (count($filas)) {
            foreach ($filas as $i => $fila) {
                $filas[$i]["thumb"] = self::mdlThumb($fila["ruta"]);
                $filas[$i]["existe"] = self::mdlExisteArchivo($fila["ruta"]);
            }
            return $filas;
        }

        /* Portada heredada (sin fila en la galeria) */
        $stmt = Conexion::conectar()->prepare("SELECT imagen FROM productos WHERE id = :id LIMIT 1");
        $stmt->bindValue(":id", $idProducto, PDO::PARAM_INT);
        $stmt->execute();
        $imagen = $stmt->fetchColumn();
        $stmt = null;

        if (!$imagen) {
            return [];
        }

        return [[
            "id" => 0,
            "id_producto" => $idProducto,
            "ruta" => $imagen,
            "principal" => 1,
            "orden" => 0,
            "thumb" => self::mdlThumb($imagen),
            "existe" => self::mdlExisteArchivo($imagen),
        ]];
    }

    /*=============================================
    GALERIA: SUBIR UNA IMAGEN ADICIONAL
    =============================================*/
    static public function mdlSubirAdicional($archivo, $idProducto)
    {
        $idProducto = (int)$idProducto;
        if ($idProducto <= 0) {
            throw new Exception("Identificador de producto invalido.");
        }

        $stmt = Conexion::conectar()->prepare("SELECT id FROM productos WHERE id = :id LIMIT 1");
        $stmt->bindValue(":id", $idProducto, PDO::PARAM_INT);
        $stmt->execute();
        $existe = (bool)$stmt->fetchColumn();
        $stmt = null;
        if (!$existe) {
            throw new Exception("El producto no existe.");
        }

        $stmt = Conexion::conectar()->prepare(
            "SELECT COUNT(*) FROM producto_imagenes WHERE id_producto = :id"
        );
        $stmt->bindValue(":id", $idProducto, PDO::PARAM_INT);
        $stmt->execute();
        $cantidad = (int)$stmt->fetchColumn();
        $stmt = null;
        if ($cantidad >= self::MAX_IMAGENES) {
            throw new Exception("El producto ya tiene el maximo de " . self::MAX_IMAGENES . " imagenes.");
        }

        $mime = null;
        if (is_array($archivo) && isset($archivo["error"]) && $archivo["error"] === UPLOAD_ERR_OK) {
            if (!is_file($archivo["tmp_name"]) || !is_readable($archivo["tmp_name"])) {
                throw new Exception("Archivo invalido.");
            }
            if ((int)$archivo["size"] > self::MAX_BYTES) {
                throw new Exception("La imagen supera el tamaño maximo de 2 MB.");
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo["tmp_name"]);
        }

        $permitidos = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
        if ($mime === null || !isset($permitidos[$mime])) {
            throw new Exception("Formato no permitido. Use JPG, PNG o WebP.");
        }

        $origen = self::mdlCrearRecurso($archivo["tmp_name"], $mime);
        if ($origen === null) {
            throw new Exception("El archivo no es una imagen valida.");
        }

        $base = self::mdlBaseDir();
        if ($base === false) {
            imagedestroy($origen);
            throw new Exception("No existe la carpeta de imagenes de productos.");
        }

        $directorio = $base . DIRECTORY_SEPARATOR . $idProducto;
        if (!is_dir($directorio) && !mkdir($directorio, 0755, true)) {
            imagedestroy($origen);
            throw new Exception("No se pudo crear la carpeta del producto.");
        }

        $extension = $permitidos[$mime];
        if (self::PREFERIR_WEBP && $extension !== "webp" && function_exists("imagewebp")) {
            $extension = "webp";
        }

        $nombre = "img_" . date("YmdHis") . "_" . substr(bin2hex(random_bytes(3)), 0, 6) . "." . $extension;
        $rutaAbsoluta = $directorio . DIRECTORY_SEPARATOR . $nombre;

        $imagen = self::mdlLienzoCuadrado($origen, self::LADO_IMAGEN);
        $extensionReal = self::mdlGuardar($imagen, $rutaAbsoluta, $extension);
        imagedestroy($imagen);

        if ($extensionReal !== $extension) {
            $nombre = "img_" . date("YmdHis") . "_" . substr(bin2hex(random_bytes(3)), 0, 6) . "." . $extensionReal;
            $rutaAbsoluta = $directorio . DIRECTORY_SEPARATOR . $nombre;
        }

        $thumb = self::mdlLienzoCuadrado($origen, self::LADO_THUMB);
        self::mdlGuardar($thumb, $directorio . DIRECTORY_SEPARATOR
            . str_replace("." . $extensionReal, "_thumb." . $extensionReal, $nombre), $extensionReal);
        imagedestroy($thumb);
        imagedestroy($origen);

        $rutaRelativa = "vistas/img/productos/" . $idProducto . "/" . $nombre;

        $db = Conexion::conectar();
        try {
            $db->beginTransaction();

            $stmt = $db->prepare(
                "INSERT INTO producto_imagenes (id_producto, ruta, principal, orden, fecha)
                 VALUES (:id_producto, :ruta, 0, :orden, NOW())"
            );
            $stmt->bindValue(":id_producto", $idProducto, PDO::PARAM_INT);
            $stmt->bindValue(":ruta", $rutaRelativa, PDO::PARAM_STR);
            $stmt->bindValue(":orden", $cantidad, PDO::PARAM_INT);
            $stmt->execute();
            $idImagen = (int)$db->lastInsertId();
            $stmt = null;

            /* Si es la primera imagen, pasa a ser la portada */
            if ($cantidad === 0) {
                self::mdlEstablecerPrincipal($db, $idProducto, $idImagen, $rutaRelativa);
            }

            $db->commit();
            return ["ok" => true, "id" => $idImagen, "ruta" => $rutaRelativa];
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            @unlink($rutaAbsoluta);
            throw $e;
        }
    }

    /*=============================================
    GALERIA: MARCAR UNA IMAGEN COMO PORTADA
    =============================================*/
    static public function mdlMarcarPrincipal($idImagen, $idProducto)
    {
        $idImagen = (int)$idImagen;
        $idProducto = (int)$idProducto;

        $db = Conexion::conectar();
        try {
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT ruta FROM producto_imagenes WHERE id = :id AND id_producto = :idp LIMIT 1");
            $stmt->bindValue(":id", $idImagen, PDO::PARAM_INT);
            $stmt->bindValue(":idp", $idProducto, PDO::PARAM_INT);
            $stmt->execute();
            $fila = $stmt->fetch();
            $stmt = null;

            if (!$fila) {
                /* Portada heredada sin fila propia: se crea la fila */
                $stmt = $db->prepare("SELECT imagen FROM productos WHERE id = :id LIMIT 1");
                $stmt->bindValue(":id", $idProducto, PDO::PARAM_INT);
                $stmt->execute();
                $imagen = $stmt->fetchColumn();
                $stmt = null;
                if (!$imagen) {
                    throw new Exception("El producto no tiene imagenes.");
                }
                $stmt = $db->prepare(
                    "INSERT INTO producto_imagenes (id_producto, ruta, principal, orden, fecha)
                     VALUES (:id_producto, :ruta, 0, 0, NOW())"
                );
                $stmt->bindValue(":id_producto", $idProducto, PDO::PARAM_INT);
                $stmt->bindValue(":ruta", $imagen, PDO::PARAM_STR);
                $stmt->execute();
                $idImagen = (int)$db->lastInsertId();
                $stmt = null;
                $fila = ["ruta" => $imagen];
            }

            self::mdlEstablecerPrincipal($db, $idProducto, $idImagen, $fila["ruta"]);

            $db->commit();
            return ["ok" => true, "id" => $idImagen];
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    static private function mdlEstablecerPrincipal($db, $idProducto, $idImagen, $ruta)
    {
        $db->prepare("UPDATE producto_imagenes SET principal = 0 WHERE id_producto = :id")
            ->execute([":id" => (int)$idProducto]);
        $db->prepare("UPDATE producto_imagenes SET principal = 1 WHERE id = :id")
            ->execute([":id" => (int)$idImagen]);
        $db->prepare("UPDATE productos SET imagen = :imagen WHERE id = :id")
            ->execute([":imagen" => $ruta, ":id" => (int)$idProducto]);
    }

    /*=============================================
    GALERIA: ELIMINAR UNA IMAGEN
    =============================================*/
    static public function mdlEliminarImagen($idImagen, $idProducto)
    {
        $idImagen = (int)$idImagen;
        $idProducto = (int)$idProducto;

        $db = Conexion::conectar();
        try {
            $db->beginTransaction();

            $stmt = $db->prepare(
                "SELECT ruta, principal FROM producto_imagenes WHERE id = :id AND id_producto = :idp LIMIT 1"
            );
            $stmt->bindValue(":id", $idImagen, PDO::PARAM_INT);
            $stmt->bindValue(":idp", $idProducto, PDO::PARAM_INT);
            $stmt->execute();
            $fila = $stmt->fetch();
            $stmt = null;

            if (!$fila) {
                throw new Exception("La imagen no existe.");
            }

            $db->prepare("DELETE FROM producto_imagenes WHERE id = :id")
                ->execute([":id" => $idImagen]);

            /* Si era la portada, se promueve la siguiente imagen */
            if ((int)$fila["principal"] === 1) {
                $stmt = $db->prepare(
                    "SELECT id, ruta FROM producto_imagenes WHERE id_producto = :idp
                     ORDER BY orden ASC, id ASC LIMIT 1"
                );
                $stmt->bindValue(":idp", $idProducto, PDO::PARAM_INT);
                $stmt->execute();
                $siguiente = $stmt->fetch();
                $stmt = null;

                if ($siguiente) {
                    self::mdlEstablecerPrincipal($db, $idProducto, (int)$siguiente["id"], $siguiente["ruta"]);
                } else {
                    $db->prepare("UPDATE productos SET imagen = NULL WHERE id = :id")
                        ->execute([":id" => $idProducto]);
                }
            }

            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        /* El archivo se borra despues de la transaccion */
        self::mdlBorrarArchivo($fila["ruta"]);

        return ["ok" => true];
    }

    static private function mdlBorrarArchivo($ruta)
    {
        if (!$ruta) {
            return false;
        }
        $baseReal = self::mdlBaseDir();
        if ($baseReal === false) {
            return false;
        }
        $raiz = dirname(dirname(dirname($baseReal)));
        $absoluta = realpath($raiz . DIRECTORY_SEPARATOR . ltrim($ruta, "/\\"));
        if ($absoluta === false || strpos($absoluta, $baseReal . DIRECTORY_SEPARATOR) !== 0) {
            return false;
        }
        $resultado = false;
        if (is_file($absoluta)) {
            $resultado = @unlink($absoluta);
            $thumb = realpath(dirname($absoluta) . DIRECTORY_SEPARATOR . basename(self::mdlThumb($ruta)));
            if ($thumb !== false && strpos($thumb, $baseReal . DIRECTORY_SEPARATOR) === 0 && is_file($thumb)) {
                @unlink($thumb);
            }
        }
        return $resultado;
    }

    static private function mdlExisteArchivo($ruta)
    {
        if (!$ruta) {
            return false;
        }
        $base = self::mdlBaseDir();
        if ($base === false) {
            return false;
        }
        $raiz = dirname(dirname(dirname($base)));
        return is_file($raiz . DIRECTORY_SEPARATOR . ltrim($ruta, "/\\"));
    }

    static public function mdlNormalizarExistente($ruta)
    {
        $base = self::mdlBaseDir();
        $patron = '/^vistas[\/\\\\]img[\/\\\\]productos[\/\\\\]([0-9]+)[\/\\\\]([A-Za-z0-9_.-]+\.(?:jpg|jpeg|png|webp))$/i';

        if ($base === false || !preg_match($patron, (string)$ruta, $partes)) {
            throw new Exception("La ruta de la imagen del producto no es valida.");
        }

        $directorio = realpath($base . DIRECTORY_SEPARATOR . $partes[1]);
        $archivo = $directorio
            ? realpath($directorio . DIRECTORY_SEPARATOR . $partes[2])
            : false;
        if ($directorio === false || $archivo === false || dirname($archivo) !== $directorio || !is_file($archivo)) {
            throw new Exception("No se encontro la imagen del producto.");
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo);
        $formatos = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
        if (!isset($formatos[$mime])) {
            throw new Exception("El formato de la imagen del producto no es compatible.");
        }

        $origen = self::mdlCrearRecurso($archivo, $mime);
        if ($origen === null) {
            throw new Exception("No se pudo leer la imagen del producto.");
        }

        $extension = $formatos[$mime];
        $imagen = self::mdlLienzoCuadrado($origen, self::LADO_IMAGEN);
        $miniatura = self::mdlLienzoCuadrado($origen, self::LADO_THUMB);
        self::mdlGuardar($imagen, $archivo, $extension);
        self::mdlGuardar(
            $miniatura,
            $directorio . DIRECTORY_SEPARATOR . "main_thumb." . $extension,
            $extension
        );

        imagedestroy($miniatura);
        imagedestroy($imagen);
        imagedestroy($origen);
        return true;
    }

    /*=============================================
    ELIMINACION CONTROLADA DE UNA IMAGEN
    Solo borra rutas que caigan dentro de
    vistas/img/productos
    =============================================*/
    static public function mdlEliminarProducto($ruta)
    {
        if (!$ruta) {
            return false;
        }
        $baseReal = self::mdlBaseDir();
        if ($baseReal === false) {
            return false;
        }

        /* La ruta almacenada es relativa a la raiz del proyecto */
        $raiz = dirname(dirname(dirname($baseReal)));
        $absoluta = realpath($raiz . DIRECTORY_SEPARATOR . ltrim($ruta, "/\\"));

        /* La comparacion incluye el separador: evita que una carpeta
           con prefijo similar (productos_evil) pase la validacion. */
        if ($absoluta === false || strpos($absoluta, $baseReal . DIRECTORY_SEPARATOR) !== 0) {
            return false;   /* fuera de la carpeta de productos: no se borra */
        }

        $resultado = false;
        if (is_file($absoluta)) {
            $resultado = @unlink($absoluta);
            $thumb = realpath(dirname($absoluta) . DIRECTORY_SEPARATOR . basename(self::mdlThumb($ruta)));
            if ($thumb !== false && strpos($thumb, $baseReal . DIRECTORY_SEPARATOR) === 0 && is_file($thumb)) {
                @unlink($thumb);
            }
        }
        return $resultado;
    }

    /*---------------------------------------------
    INTERNOS
    ---------------------------------------------*/

    static private function mdlCrearRecurso($ruta, $mime)
    {
        switch ($mime) {
            case "image/jpeg":
                $img = @imagecreatefromjpeg($ruta);
                break;
            case "image/png":
                $img = @imagecreatefrompng($ruta);
                break;
            case "image/webp":
                $img = function_exists("imagecreatefromwebp") ? @imagecreatefromwebp($ruta) : false;
                break;
            default:
                $img = false;
        }
        return $img ?: null;
    }

    static private function mdlLienzoCuadrado($origen, $lado)
    {
        $ancho = imagesx($origen);
        $alto = imagesy($origen);
        if ($ancho <= 0 || $alto <= 0) {
            throw new Exception("Imagen corrupta.");
        }

        $escala = min($lado / $ancho, $lado / $alto);
        $nAncho = max(1, (int)round($ancho * $escala));
        $nAlto = max(1, (int)round($alto * $escala));
        $lienzo = imagecreatetruecolor($lado, $lado);
        if ($lienzo === false) {
            throw new Exception("No se pudo preparar el lienzo cuadrado de la imagen.");
        }
        self::mdlFondo($lienzo);

        $x = (int)(($lado - $nAncho) / 2);
        $y = (int)(($lado - $nAlto) / 2);
        imagecopyresampled($lienzo, $origen, $x, $y, 0, 0, $nAncho, $nAlto, $ancho, $alto);
        return $lienzo;
    }

    static private function mdlFondo($lienzo)
    {
        imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
        imagealphablending($lienzo, true);
        imagesavealpha($lienzo, true);
    }

    /*---------------------------------------------
    GUARDADO DE LA IMAGEN

    Devuelve la extension REAL con la que se guardo el archivo.
    Si el servidor no soporta WebP, el respaldo se guarda como JPEG
    (con su extension correcta: nunca un JPEG con nombre .webp).
    ---------------------------------------------*/
    static private function mdlGuardar($lienzo, $rutaAbsoluta, $extension)
    {
        switch ($extension) {
            case "png":
                imagepng($lienzo, $rutaAbsoluta, 6);
                return "png";
            case "webp":
                if (function_exists("imagewebp")) {
                    imagewebp($lienzo, $rutaAbsoluta, 82);
                    return "webp";
                }
                $rutaJpg = preg_replace('/\.[^.]+$/', '.jpg', $rutaAbsoluta);
                imagejpeg($lienzo, $rutaJpg, 85);
                return "jpg";
            default:
                imagejpeg($lienzo, $rutaAbsoluta, 85);
                return "jpg";
        }
    }
}
