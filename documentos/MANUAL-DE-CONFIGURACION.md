# Manual de configuración y uso
### Sistema de Gestión — LIBRERIA BAZAR CAJAMARCA E.I.R.L.

Versión 1.0 · PHP 8.3 · MySQL 8 / MariaDB 10

---

## 1. Requisitos del servidor

### 1.1 Hosting compartido (instalación inicial)

| Requisito | Mínimo | Recomendado |
|---|---|---|
| PHP | 8.1 | 8.3 |
| MySQL / MariaDB | MySQL 5.7 / MariaDB 10.4 | MySQL 8.0+ / MariaDB 10.6+ |
| Espacio en disco | 100 MB (código) + 1 GB (base + imágenes) | 2 GB |
| PHP `max_execution_time` | 30 s | 60 s |
| PHP `upload_max_filesize` | 2 MB | 8 MB |
| PHP `post_max_size` | 8 MB | 16 MB |
| PHP `memory_limit` | 128 MB | 256 MB |

No se requiere acceso root, ni servicios permanentes, ni cron del sistema.
El sistema funciona íntegramente bajo el hosting compartido con PHP + MySQL.

Para Apache, habilite `mod_rewrite` y permita que `.htaccess` use las opciones
`FileInfo` y `Options` (por ejemplo, `AllowOverride FileInfo Options`). Si el
hosting tiene `AllowOverride None`, las rutas y bloqueos definidos en
`.htaccess` no se aplican. Nginx no procesa `.htaccess`; en ese caso, configure
las reglas equivalentes directamente en el servidor.

### 1.2 Extensiones de PHP obligatorias

```
pdo_mysql    (conexión a la base de datos)
gd           (redimensionado, compresión y miniatura de imágenes)
fileinfo     (validación real del tipo de archivo subido)
curl         (comunicación con la API de NubeFact)
mbstring     (cadenas UTF-8: nombres, tildes, acentos)
json         (payload de NubeFact)
openssl      (cifrado del token de NubeFact)
session      (inicio de sesión)
```

Verificación rápida (debe imprimir `OK` en todas):

```bash
php -r "foreach(['pdo_mysql','gd','fileinfo','curl','mbstring','json','openssl','session'] as \$e) echo str_pad(\$e,12).(extension_loaded(\$e)?'OK':'FALTA').PHP_EOL;"
```

`gd` debe además compilar con soporte **WebP** (`gd_info()['WebP Support']`), para
poder convertir las imágenes del catálogo a WebP. Si no lo soporta, el sistema
guarda las imágenes en JPEG automáticamente (sin pérdida de funcionalidad).

### 1.3 Preparación para un VPS (migración futura)

El sistema está escrito para funcionar en ambos escenarios. La diferencia
está únicamente en los permisos de archivos y en el uso de `cron` para las
copias de seguridad. Ver el capítulo 12.

---

## 2. Instalación paso a paso

### 2.1 Subir el código

1. Descargue o clone el proyecto.
2. Suba todos los archivos a la carpeta pública del hosting
   (por ejemplo `public_html/` o `www/minimarket/`).
3. Verifique que la estructura de carpetas se conserva:

```
index.php
.htaccess
modelo/        controladores/    ajax/
vistas/        (modulos, js, img, plugins, dist, bower_components)
extensiones/   (TCPDF, no se usa actualmente pero se conserva)
actualizaciones/  (scripts SQL de migración)
pruebas/       (scripts de prueba, pueden borrarse en producción)
```

### 2.2 Crear la base de datos

En cPanel / phpMyAdmin / Laragon:

```sql
CREATE DATABASE `bdmsramelina`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Cree un usuario MySQL con permisos sobre esa base y anote usuario y clave.

### 2.3 Importar el esquema y los datos iniciales

```bash
mysql -u USUARIO -p bdmsramelina < bdmsramelina.sql
```

El script `bdmsramelina.sql` es **idempotente**: usa `CREATE TABLE IF NOT EXISTS`
y `INSERT ... SELECT ... WHERE NOT EXISTS`, por lo que puede ejecutarse varias
veces sin duplicar datos.

Contenido inicial que crea:

- 20 tablas del sistema.
- 2 usuarios: `admin` / `admin123` (SuperAdministrador) y
  `cajero` / `cajero123` (perfil Caja).
- 6 métodos de pago (Efectivo, Yape, Plin, Tarjeta de débito, Tarjeta de crédito,
  Transferencia bancaria).
- 3 series: `F001` (facturas), `B001` (boletas), `T001` (tickets internos).
- 1 cliente genérico «CLIENTE VARIOS» (consumidor final).
- 6 categorías base y 12 claves de configuración.

> **IMPORTANTE:** cambie la contraseña del usuario `admin` inmediatamente
> después de la primera entrada (Users → Mi cuenta → Cambiar contraseña).

### 2.4 Aplicar las actualizaciones posteriores

Cada cambio de esquema se entrega como un script numerado en `actualizaciones/`:

```bash
mysql -u USUARIO -p bdmsramelina < actualizaciones/001_comprobantes_anulacion.sql
```

Para habilitar el envío de notas de venta por WhatsApp, aplique también:

```bash
mysql -u USUARIO -p bdmsramelina < actualizaciones/005_ticket_compartir_whatsapp.sql
```

Los scripts son idempotentes (comprueban `information_schema` antes de crear
columnas e índices), así que pueden ejecutarse sin riesgo aunque ya se hayan aplicado.

---

## 3. Configuración de la conexión

Todo se configura en **`modelo/config.php`**. Este archivo está en `.gitignore`
y **nunca debe subirse al repositorio ni compartirse**.

```php
define("DB_HOST", "127.0.0.1");
define("DB_NAME", "bdmsramelina");
define("DB_USER", "usuario_de_mysql");
define("DB_PASS", "clave_de_mysql");

/* Clave para cifrar los secretos guardados en la base (token NubeFact). */
define("APP_ENC_KEY", "cadena_aleatoria_de_32_caracteres");
/* Solo si hay proxy TLS: IP del proxy inmediato, o lista separada por comas. */
define("APP_TRUSTED_PROXIES", "");
define("APP_TIMEZONE", "America/Lima");
```

Puntos importantes:

| Constante | Para qué sirve | Cuándo cambiarla |
|---|---|---|
| `DB_HOST` | Servidor MySQL | `localhost` en la mayoría de hostings; en VPS puede ser `127.0.0.1` o un socket |
| `DB_NAME` | Nombre de la base | Al crear la base con otro nombre |
| `APP_ENC_KEY` | Cifra los secretos de la base (token NubeFact) con AES-256-CBC | **Solo si pierde el token**: al cambiarla, los secretos ya cifrados quedan ilegibles y hay que volver a guardarlos |
| `APP_TRUSTED_PROXIES` | IP(s) de proxies TLS que establecen `X-Forwarded-Proto` | Solo si Apache/PHP recibe HTTP desde un proxy HTTPS; use las IP(s) del proxy inmediato. Vacío si no hay proxy |
| `APP_TIMEZONE` | Zona horaria del negocio | Si el negocio operara en otra zona |

No habilite `APP_TRUSTED_PROXIES` con valores genéricos: el sistema solo confía
en `X-Forwarded-Proto: https` cuando la conexión inmediata proviene de una IP
incluida en esa lista.

> `APP_ENC_KEY` es la clave maestra de cifrado. Guárdela en un lugar seguro:
> si la pierde, el token de NubeFact cifrado en la base deja de poder leerse y
> tendrá que volver a configurarse.

Existe `modelo/config.example.php` como plantilla sin credenciales reales.

---

## 4. Configuración del sistema (pantalla «Configuración»)

Acceso: **SuperAdministrador / Administrador**. Todo se guarda en la tabla
`configuracion` (clave / valor). Clave de la tabla para referencia:

### Imagen de marca

En **Configuración → Logo y favicon**, el **SuperAdministrador** puede subir
el logo (PNG, JPG o WebP; hasta 3 MB) y el favicon (PNG o ICO, hasta 1 MB).
Las imágenes se guardan en `vistas/img/empresa/`; el logo se muestra en el
menú y el favicon en la pestaña del navegador.

### 4.1 Grupo EMPRESA

| Clave | Descripción |
|---|---|
| `empresa_razon_social` | Razón social que se imprime en el ticket |
| `empresa_ruc` | RUC de la empresa (11 dígitos). **Obligatorio para emitir facturas** |
| `empresa_domicilio_fiscal` | Domicilio fiscal |
| `empresa_email` | Correo de contacto |
| `empresa_telefono` | Teléfono de contacto |

### 4.2 Grupo TRIBUTOS

| Clave | Descripción | Por defecto |
|---|---|---|
| `porcentaje_igv` | Porcentaje de IGV que se aplica en ventas, tickets y comprobantes | `18.00` |

> Este valor se usa en **todo** el sistema (POS, compras, tickets y el JSON de
> NubeFact). Si se cambia, deja de estar hardcodeado el 18 % en todas partes:
> no hace falta tocar código.

### 4.3 Grupo NUBEFACT

| Clave | Descripción | Por defecto |
|---|---|---|
| `nubefact_ruta` | URL HTTPS de la API de NubeFact (no se devuelve al navegador) | *(vacío)* |
| `nubefact_token` | Token de autenticación (**cifrado en la base**) | *(vacío)* |
| `nubefact_entorno` | `demo` o `produccion` | `demo` |
| `nubefact_enviar_sunat` | `1` envía el comprobante a SUNAT automáticamente | `1` |
| `nubefact_enviar_cliente` | `1` envía el comprobante al cliente por correo | `0` |
| `formato_pdf_nubefact` | `TICKET`, `A4` o `A5` | `TICKET` |

La URL y el token no se devuelven al navegador. El token se guarda **cifrado**
con AES-256-CBC (clave derivada de `APP_ENC_KEY`). Para actualizar cualquiera
de los dos, ingresa el nuevo valor; si dejas el campo vacío, se conserva el
actual. La auditoría registra **qué claves** se modificaron, nunca sus valores.

### 4.4 Grupo POS

| Clave | Descripción | Por defecto |
|---|---|---|
| `pos_precio_editar_roles` | Perfiles autorizados a **modificar el precio de venta** en el mostrador (separados por coma) | `SuperAdministrador,Administrador` |
| `pos_precio_minimo_costo` | `1` impide vender por debajo del costo del producto | `1` |

> El precio base de una venta es **siempre** el del catálogo. El punto de venta
> permite ajustarlo (ofertas de mostrador), pero el servidor vuelve a validar:
> si el perfil no está en la lista, la venta se rechaza; si el precio queda por
> debajo del costo, también se rechaza. Todo ajuste aceptado queda registrado
> en la **auditoría** (`VENTA_REGISTRAR` → `precios_modificados`).

Ejemplo de valores para `pos_precio_editar_roles`:
`SuperAdministrador,Administrador` (lo habitual) o
`SuperAdministrador,Administrador,Ventas` (si el supervisor de mostrador también
necesita hacer ofertas).

---

## 5. Configuración de NubeFact (facturación electrónica)

### 5.1 Obtener la ruta y el token

1. Ingrese a <https://www.nubefact.com/> con su cuenta.
2. En el panel, copie la **ruta de la API** (tiene esta forma:
   `https://api.nubefact.com/api/v1/<uuid-de-su-cuenta>`) y el **token**.
   Ambas datos están en *Configuración → API / Integración*.
3. En el sistema: **Configuración → grupo NUBEFACT** → pegue la ruta y el token
   → **Guardar**.

### 5.2 Entorno de pruebas (DEMO)

La cuenta de prueba de NubeFact emite documentos **sin validez ante SUNAT**.
Mientras `nubefact_entorno = demo`, el sistema muestra un aviso en la parte
superior del módulo *Comprobantes*. Para producción, configure la cuenta real
y cambie el entorno a `produccion`.

### 5.3 Series y numeración

| Tipo | Serie por defecto | Uso |
|---|---|---|
| FACTURA | `F001` | Facturas electrónicas |
| BOLETA | `B001` | Boletas de venta electrónicas |
| TICKET | `T001` | **Tickets internos** (nunca se envían a NubeFact) |

La numeración de tickets es **independiente** de la de facturas y boletas, tal
como exige el manual del proyecto. Los correlativos se reservan de forma
transaccional (`SELECT ... FOR UPDATE`), por lo que dos cajas simultáneas nunca
generan el mismo número.

### 5.4 Prueba de conexión

1. Configure ruta y token.
2. Registre una venta de prueba desde el POS.
3. Vaya a **Comprobantes → Por emitir / verificar** y pulse **Emitir**.
4. Resultado esperado: estado *Emitida* y un enlace **PDF** en la pestaña
   *Emitidos*.

Si el token es incorrecto, el mensaje es explícito:
«Token de NubeFact inválido o sin permisos (HTTP 401)».

### 5.5 Manejo de errores y situaciones especiales

| Situación | Qué hace el sistema | Qué debe hacer el operador |
|---|---|---|
| **Timeout / se perdió la conexión** | El comprobante queda en estado `SIN_RESPUESTA`. **No se reenvía a ciegas** | Pulsar **Consultar estado**. Si NubeFact no lo conoce, **Verificar y reemitir** reutiliza el mismo número (`codigo_unico`), por lo que no se duplica |
| **Error de validación de SUNAT** | Estado `RECHAZADA` con el detalle del rechazo en *Reportes → Comprobantes rechazados* | Corregir los datos del cliente y reemitir (se asigna un correlativo nuevo) |
| **Error de conexión / token inválido** | Estado `ERROR`, con el mensaje de la API | Revisar ruta y token en Configuración |
| **Proceso interrumpido** | Queda en estado `ENVIANDO` | Aparece en *Por emitir / verificar* → **Consultar estado** |
| **Anulación (comunicación de baja)** | El comprobante **solo** pasa a `ANULADA` cuando SUNAT confirma. Si la API falla queda `anulacion_estado = PENDIENTE` | **Consultar baja** para verificar el resultado |
| **Venta anulada con comprobante emitido** | El sistema **impide** anular la venta | Anular primero el comprobante en el módulo *Comprobantes* |

### 5.6 Formato del JSON enviado

El JSON se construye respetando el manual oficial de NubeFact. Puntos clave:

- `operacion`: `generar_comprobante`, `consultar_comprobante`,
  `generar_anulacion` o `consultar_anulacion`.
- `codigo_unico` = tipo + serie + número. Es el mecanismo de idempotencia:
  **una reemisión debe reutilizar la misma serie y número**.
- `items[].descuento` se envía **sin IGV** (NubeFact aplica el descuento antes
  de los impuestos).
- `items[].subtotal` = `valor_unitario × cantidad − descuento`.
- `items[].total` = `subtotal + igv`.
- `cancelado` = `true` (la venta está pagada).
- `medio_de_pago` = métodos de pago utilizados en la venta.

El JSON enviado y la respuesta recibida quedan guardados en
`comprobantes_electronicos.json_enviado` y `.json_respuesta`, y se pueden ver
en el detalle del comprobante (botón del ojo). Los enlaces recibidos de
NubeFact se guardan en `enlace_del_pdf`, `enlace_del_xml` y `enlace_del_cdr`;
el POS ofrece abrir el PDF devuelto por la OSE (por defecto, formato TICKET),
también si la respuesta marca el comprobante como rechazado. Si la OSE no
devuelve PDF para una boleta/factura, el POS avisa y no abre el ticket interno.
Un PDF de un comprobante rechazado no cambia su estado ni lo hace válido. Al
consultar nuevamente el estado, los enlaces existentes se conservan si la
respuesta de consulta no los incluye.
Una respuesta sin aceptación ni datos explícitos de error se conserva como
`PENDIENTE` y se vuelve a consultar antes de permitir cualquier reenvío.
El menú **Historial de ventas** muestra boletas, facturas y notas de venta, con
filtros por tipo, estado y fecha. **Ver** abre la vista del documento: para
boleta o factura muestra el PDF de NubeFact dentro de la página, permite
previsualizar el XML y descargar el CDR; los archivos se obtienen desde el
servidor para evitar las restricciones de inserción de NubeFact. Para una nota
muestra el ticket interno en HTML. Descargar PDF en una nota es una acción
manual; nunca se genera automáticamente por cada venta. Las notas no se envían
a NubeFact ni a SUNAT.

---

## 6. Permisos de archivos y carpetas

```bash
# Código de la aplicación (lectura para el servidor web)
chmod -R 644 index.php .htaccess modelo controladores ajax vistas
chmod 644 .htaccess

# Carpetas de escritura (imágenes de productos)
chmod -R 775 vistas/img/productos
chmod -R 775 vistas/img/usuarios

# Los archivos de la aplicación nunca deben ser ejecutables como PHP
find vistas/img -type f -exec chmod 644 {} \;
```

En hosting compartido, use el selector de permisos del panel (cPanel →
Archivos → Permisos) en lugar de `chmod`.

### 6.1 Protección de las carpetas de imágenes

Añada un `.htaccess` dentro de `vistas/img/` para impedir la ejecución de
archivos PHP por si llegara a subirse alguno por error:

```apache
<FilesMatch "\.(php|phtml|php3|php5|phar|cgi|pl)$">
    Require all denied
</FilesMatch>
Options -ExecCGI -Indexes
```

> El sistema ya es seguro por diseño: el binario original de una imagen
> **nunca** se copia al servidor, siempre se re-codifica con GD, y el nombre
> del archivo es derivado del identificador numérico del producto.

---

## 7. Configuración de imágenes

- **Tamaño máximo procesado por imagen:** 2 MB. Si se selecciona una foto más
  pesada, el navegador la optimiza antes de enviarla: limita el lado mayor a
  1080 px y la recodifica como JPEG de alta calidad. El servidor la convierte a
  WebP si está disponible. La imagen original se conserva en el teléfono o equipo.
- **Formatos aceptados:** JPG, PNG y WebP (validados con `fileinfo`, no con el
  MIME que declara el navegador).
- **Formato de salida:** WebP cuando el servidor lo soporta; en caso
  contrario JPEG. Nunca se guarda un JPEG con extensión `.webp`.
- **Redimensionado:** las imágenes se guardan cuadradas de 1080 px y se genera
  una miniatura de 240 px para el catálogo y el punto de venta.
- **Galería:** hasta 8 imágenes por producto; una de ellas es la portada
  (`productos.imagen`).
- **Carga diferida:** las miniaturas del catálogo y del POS se cargan con
  `loading="lazy"`, de modo que no se descargan todas a la vez.

Las imágenes se guardan en `vistas/img/productos/<id_producto>/`.

---

## 8. Usuarios, roles y permisos

### 8.1 Perfiles

| Perfil | Acceso |
|---|---|
| **SuperAdministrador** | Todo, incluidos Configuración, Usuarios, Métodos de pago, Importar productos y Auditoría |
| **Administrador** | Catálogo, comercial, ventas, inventario, caja, configuración y reportes (sin Usuarios, Métodos de pago ni Auditoría) |
| **Ventas** | Punto de venta, historial de ventas, clientes, comprobantes y reportes de caja |
| **Caja** | Punto de venta, historial de ventas, caja, clientes, comprobantes y reportes de caja |
| **Almacen** | Productos, compras, kardex, proveedores, importación de productos y reportes |

El control de acceso se aplica **tanto en las páginas HTML** como en los
endpoints AJAX. El menú lateral solo muestra los módulos permitidos.

### 8.2 Gestión de usuarios

**Usuarios → Nuevo usuario**. El usuario se crea con la contraseña inicial que
se indique; cada usuario puede cambiarla en **Usuarios → Mi cuenta**.

Reglas del servidor:

- El nombre de usuario es único (3 a 50 caracteres: letras, números, punto,
  guion y guion bajo).
- La contraseña se guarda con `password_hash()` (bcrypt).
- No se puede desactivar el propio usuario.
- No se puede desactivar ni degradar al último SuperAdministrador activo.

### 8.3 Métodos de pago

**Métodos de pago** (SuperAdministrador). Se pueden crear, editar, ordenar y
activar/desactivar sin tocar el código.

- El **tipo** determina si el medio incrementa el efectivo físico del cajón:
  solo `EFECTIVO` lo hace. `Digital`, `Tarjeta` y `Transferencia` se registran
  como pagos electrónicos y no suman al arqueo.
- **Permite cambio**: el método admite recibir un importe mayor al total de la
  venta (porque se devuelve cambio en efectivo). Actívelo en los métodos que
  apliquen.
- Un método ya usado en alguna venta **no se elimina**: se desactiva.

---

## 9. Operación diaria

### 9.1 Apertura de caja

1. **Caja → Abrir caja** → indique el monto inicial en efectivo.
2. Solo puede existir **una caja abierta** a la vez (se valida con bloqueo de
   fila en la base, no solo en la interfaz).

### 9.2 Venta en el punto de venta

1. Busque el producto por nombre, código o código de barras (también funciona
   el lector de códigos: basta con escanear y pulsar Enter).
2. Ajuste cantidades y descuentos por línea.
3. **Precio por línea**: el precio del catálogo se puede modificar solo si su
   perfil tiene permiso (ver *Configuración → grupo POS*). Si no lo tiene, el
   campo aparece bloqueado y el servidor usa siempre el precio del catálogo.
   No se permite vender por debajo del costo (salvo que se desactive esa regla).
4. Registre el pago. Se admiten **pagos mixtos** (efectivo, Yape, Plin,
   tarjeta, transferencia). El sistema valida que la suma cubra el total.
5. Confirme: se descuenta el stock, se registra el kardex, se anota el
   movimiento en caja y se asigna a la venta un código interno (`T001-000001`).
   Si eligió boleta o factura, el sistema la envía a NubeFact; si eligió nota,
   queda como documento interno y no se envía a SUNAT.
6. La nota de venta puede imprimirse desde su ticket interno. Boletas y facturas
   muestran el PDF devuelto por NubeFact.

El tipo elegido se guarda en la venta. Solo las boletas y facturas aparecen en
**Comprobantes** y pueden enviarse a NubeFact; las notas de venta son internas.
El módulo **Historial de ventas** lista los tres tipos. Antes de actualizar una
instalación existente, aplique `actualizaciones/019_tipo_documento_venta.sql`
y `actualizaciones/020_login_intentos.sql`. Esta última limita a cinco los
intentos fallidos por usuario e IP y a 50 por IP cada 15 minutos.

### 9.3 Cierre de caja (arqueo)

1. **Caja → Cerrar caja** → cuente el efectivo e ingréselo.
2. El sistema compara el efectivo contado con el **efectivo esperado**
   (monto inicial + ventas en efectivo + ingresos − egresos).
3. Los pagos digitales, de tarjeta y de transferencia **no** se suman al
   efectivo esperado.
4. Se registra la diferencia (sobrante o faltante) y las observaciones.

### 9.4 Facturación electrónica

1. **Comprobantes → Por emitir / verificar** → **Emitir**.
2. El sistema verifica primero si el documento ya existe en NubeFact
   (para no duplicarlo) y luego lo emite.
3. Para anular: botón rojo (✖) → indique el motivo → se comunica la baja a
   SUNAT. El comprobante queda `ANULADA` solo cuando SUNAT lo confirma.

### 9.5 Compras

1. **Compras → Nueva compra** → seleccione el proveedor, la fecha y el
   documento de referencia, agregue los productos con su costo.
2. **Guardar como borrador** o **Guardar y registrar**. El stock **solo**
   aumenta al registrar la compra.
3. Una compra registrada **no se edica**: se anula (lo que revierte el stock y
   deja el rastro en el kardex) y se vuelve a crear.

### 9.6 Importar productos (carga masiva)

1. **Importar productos** → *Descargar plantilla* para obtener el CSV de ejemplo.
2. Complete el archivo (encabezados en la primera fila, `;` o `,` como
   separador) y súbalo.
3. Revise la **previsualización**: se muestran las filas válidas y el motivo
   de cada fila rechazada.
4. **Confirmar importación**. Las categorías que no existan se crean
   automáticamente. Los productos con stock inicial generan su movimiento de
   kardex.

### 9.7 Imprimir el ticket

El ticket interno se puede imprimir de dos formas:

- **Desde el navegador** (botón *Imprimir ticket*): se registra la impresión en
  el historial y se abre el diálogo de impresión.
- **En PDF** (botón *Descargar PDF*): genera el archivo con el ancho exacto de
  una impresora térmica de 80 mm. Es la opción recomendada para imprimir
  directamente desde el sistema.

Estas opciones son solo para notas de venta. Para boletas y facturas se abre el
PDF de NubeFact; si la API no entrega `enlace_del_pdf`, se usa el `enlace` único
con la extensión `.pdf`, según su guía.

Ambos formatos llevan la misma numeración (serie `T`) y la misma leyenda
*«Documento interno - no es comprobante tributario»*.

---

## 9 bis. Costo del producto y valorización del inventario

El sistema distingue tres cifras de precio, que no deben confundirse:

| Campo | Qué representa | Cómo se calcula |
|---|---|---|
| `precio_compra` | Precio de la **última** compra (con IGV) | Se actualiza en cada compra registrada |
| `costo` | **Costo promedio ponderado** sin IGV | `(stock × costo + cantidad × costo de la compra) / stock nuevo` |
| `precio_venta` | Precio de venta al público (con IGV) | Lo define el usuario |

El costo promedio se recalcula **solo cuando entra mercadería**:

- En una **compra** se recalcula con la fórmula del promedio ponderado.
- En una **venta** no cambia (el costo por unidad sigue siendo el mismo).
- Al **anular una compra** se restaura automáticamente el promedio que había
  antes de esa compra.
- Al **anular una venta** la mercadería vuelve a entrar a su costo de origen y
  el promedio se recalcula.

Cada movimiento del kardex guarda el costo unitario, el costo anterior y el
costo posterior, de modo que la valorización del inventario puede auditarse en
cualquier momento.

> El costo se almacena **sin IGV** porque es la base imponible real del
> inventario. La utilidad de los reportes (Ventas por producto) se calcula con
> el costo que tenía el producto **en el momento de la venta** (columna
> `venta_detalle.costo_unitario`), no con el costo actual.

---

## 10. Copias de seguridad

### 10.1 Lo que hay que respaldar

| Elemento | Ubicación | Periodicidad |
|---|---|---|
| Base de datos | MySQL `bdmsramelina` | **Diaria** |
| Imágenes de productos | `vistas/img/productos/` | **Diaria** |
| Configuración sensible | `modelo/config.php` | Al cambiarla |
| Código fuente | Carpeta del proyecto | Al actualizar |

### 10.2 Script de respaldo (hosting compartido con cron)

```bash
#!/bin/bash
FECHA=$(date +%Y%m%d_%H%M)
DESTINO="/home/usuario/backups"
mkdir -p "$DESTINO"

mysqldump -u USUARIO -pCLAVE --single-transaction --routines \
  bdmsramelina | gzip > "$DESTINO/bd_$FECHA.sql.gz"

tar -czf "$DESTINO/imagenes_$FECHA.tar.gz" /ruta/del/proyecto/vistas/img/productos
```

Programe con el panel de tareas cron del hosting (una vez al día, fuera de
horario de atención). **Verifique que el archivo generado se puede restaurar**:
una copia no verificada no es una copia.

### 10.3 Restauración

```bash
gunzip -c bd_20250115_0230.sql.gz | mysql -u USUARIO -pCLAVE bdmsramelina
tar -xzf imagenes_20250115_0230.tar.gz -C /ruta/del/proyecto/
```

---

## 11. Procedimiento de actualización

1. **Respalde** la base de datos y el código (ver capítulo 10).
2. Revise si la versión nueva incluye scripts en `actualizaciones/`:
   ```bash
   mysql -u USUARIO -p bdmsramelina < actualizaciones/00X_descripcion.sql
   ```
3. Suba el código nuevo, **excepto** `modelo/config.php` (sus credenciales
   son locales):
   ```bash
   rsync -av --exclude 'modelo/config.php' --exclude '.git' \
         ./ usuario@host:/ruta/del/proyecto/
   ```
4. Verifique el sitio: **Configuración** (que cargue), **POS** (que abra la
   caja) y **Comprobantes** (que liste).
5. Si algo falla, restaure el código anterior (paso 3) y la base (10.3).

---

## 12. Migración futura a VPS

El sistema no necesita cambios de código para migrar. Los pasos son:

1. **Servidor**: Ubuntu 22.04 / Debian 12 con Apache o Nginx, PHP 8.3
   (FPM), MySQL 8 y un certificado TLS (Let's Encrypt).
2. **Servicio systemd** para PHP-FPM y Nginx/Apache, con el sitio en
   `public_html` y el resto del proyecto fuera del alcance web
   (por ejemplo `/srv/minimarket`), exposure vía `alias` o `root`.
3. **Base de datos**: dumping de `bdmsramelina` e importación en el servidor
   (ver 10.3), con `utf8mb4_unicode_ci`.
4. **Permisos**: el usuario del servidor web (`www-data`) debe poder escribir
   solo en `vistas/img/productos/`. Restrinja el resto a lectura:
   ```bash
   chown -R root:root /srv/minimarket
   chown -R www-data:www-data /srv/minimarket/vistas/img/productos
   chmod -R 750 /srv/minimarket
   ```
5. **Configuración**: copie `modelo/config.php` con las credenciales del
   servidor y un `APP_ENC_KEY` nuevo (el token de NubeFact tendrá que
   volver a guardarse en Configuración).
6. **Extras que en el VPS sí puede usar**:
   - `cron` del sistema para el respaldo diario (capítulo 10.2).
   - `php-fpm` con `opcache` para mayor rendimiento.
   - Cola de trabajo si en el futuro se emiten muchos comprobantes.
7. **Pruebas de aceptación** antes de cambiar el DNS:
   - Apertura y cierre de caja con diferencia 0.
   - Una venta en efectivo con vuelto (verifique que el efectivo del cajón
     coincide con el esperado).
   - Una venta con pago mixto.
   - Una factura y una boleta emitidas contra la cuenta real de NubeFact.
   - Importación de un CSV de 50 productos.

---

## 13. Reportes disponibles

**Reportes** (menú lateral). Todos aceptan rango de fechas y se exportan a
Excel, PDF, CSV o se imprimen.

| Reporte | Filtros |
|---|---|
| Ventas por fecha | Fechas, usuario |
| Ventas por producto | Fechas, usuario |
| Ventas por usuario | Fechas |
| Ventas por método de pago | Fechas |
| Tickets internos | Fechas |
| Comprobantes electrónicos | Fechas |
| **Comprobantes pendientes de verificación** | Fechas |
| **Comprobantes rechazados o con errores** | Fechas |
| Compras por fecha | Fechas, proveedor |
| Compras por proveedor | Fechas, proveedor |
| Aperturas y cierres de caja | Fechas, usuario |
| Ingresos y egresos de caja | Fechas |
| Productos con bajo stock | — |
| Inventario actual | — |

> **Sobre los totales**: las columnas con total se calculan sobre las filas que
> devuelve el reporte. Los reportes con límite de 300 o 500 filas muestran el
> total de la muestra, no el de todo el periodo; para el total exacto use el
> KPI de la pantalla principal o exporte a Excel y sume la columna.

---

## 14. Auditoría

**Auditoría** (SuperAdministrador) registra en la tabla `auditoria` las
operaciones sensibles: ventas, anulaciones, compras, ajustes de inventario,
apertura y cierre de caja, emisión y anulación de comprobantes, cambios de
configuración, usuarios y métodos de pago, e imágenes de producto.

El registro incluye usuario, acción, tabla, id del registro, detalle, IP y
fecha. Los **valores de los secretos nunca se registran**: en los cambios de
configuración se guarda la lista de claves modificadas, no su contenido.

---

## 15. Problemas frecuentes

| Síntoma | Causa probable | Solución |
|---|---|---|
| «Sesión inválida o token de seguridad expirado» | La sesión caducó | Recargar la página |
| «Debes abrir la caja antes de registrar ventas» | No hay caja abierta | **Caja → Abrir caja** |
| «Ya hay una caja abierta» | Hay una caja abierta de otro usuario | Cerrarla antes de abrir otra |
| El comprobante queda en `SIN_RESPUESTA` | Se perdió la conexión con NubeFact | **Consultar estado** → si NubeFact no lo conoce, *Verificar y reemitir* |
| «La venta tiene el comprobante X en estado EMITIDA» | La venta ya fue facturada | Anular primero el comprobante en *Comprobantes* |
| No se ven las imágenes nuevas | Permisos de la carpeta | `chmod -R 775 vistas/img/productos` |
| «Los pagos digitales superan el total» | Se registró un pago digital mayor al total | Corregir el reparto de pagos |
| Error 403 al entrar a un módulo | Perfil sin permiso | Ver capítulo 8.1 |
| «El RUC debe tener 11 dígitos» | Formato incorrecto | Corregir en el cliente |

---

## 16. Glosario

| Término | Significado |
|---|---|
| Ticket interno | Documento de control interno del POS. **No es comprobante tributario** y nunca se envía a NubeFact |
| `codigo_unico` | Identificador que asigna el sistema a cada comprobante; permite que NubeFact detecte reenvíos duplicados |
| `serie` | Prefijo de 4 caracteres del numerador (`F001`, `B001`, `T001`) |
| Kardex | Registro de movimientos de stock (entradas, salidas y ajustes) |
| Arqueo | Comparación entre el efectivo contado y el efectivo esperado al cerrar la caja |
| SUNAT | Autoridad tributaria peruana; valida los comprobantes electrónicos |
