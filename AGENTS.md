# AGENTS.md — LIBRERIA BAZAR CAJAMARCA E.I.R.L. (Sistema de Gestión)

> **⚠️ La BD real configurada en `modelo/config.php` contiene datos de trabajo.
> NUNCA restablecerla, vaciarla, importar encima ni ejecutar scripts de limpieza /
> migración destructiva.** Solo INSERT/UPDATE/DELETE puntuales y migraciones
> idempotentes en `actualizaciones/`. Antes de cualquier SQL no trivial, respaldar.
> **Ni siquiera una confirmación verbal del usuario autoriza un borrado masivo**:
> preparar el script y dejar que lo ejecute él, siempre en una BD descartable.

## Stack

- **Vanilla PHP MVC** (sin framework). Entrada: `index.php` → `ControladorPlantilla::ctrPlantilla()` → `vistas/plantilla.php`.
- **Sin autoloader**: `index.php` hace `require_once` manual de cada controlador/modelo. Al crear uno nuevo, agregarlo allí. Los modelos tampoco se cargan solos en `ajax/` (cada ajax incluye lo que usa).
- Frontend: AdminLTE (Bootstrap 3.3.7) + jQuery + bower en `vistas/bower_components/`; JS por módulo en `vistas/js/`.
- PDF: TCPDF 6.4.4 en `extensiones/` (vendored, composer propio).
- Zona horaria `America/Lima`: `date_default_timezone_set()` en `index.php`, `php_value date.timezone` en `.htaccess` y `SET time_zone = '-05:00'` en `Conexion`.
- Requisitos PHP: `pdo_mysql`, `gd` (con WebP), `fileinfo`, `curl`, `mbstring`, `json`, `openssl`, `session`. Ver `documentos/MANUAL-DE-CONFIGURACION.md`.

## Configuración y BD

- **`modelo/config.php` tiene credenciales reales y está en `.gitignore` — nunca subirlo ni copiar sus valores a documentos.** La plantilla sin secretos es `modelo/config.example.php`.
- Constantes (usarlas siempre, nunca hardcodear): `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_ENC_KEY`, `APP_TIMEZONE`, `OLD_CRYPT_SALT`.
- `DB_PORT` existe y **no aparece en el manual**: defecto 3306, túnel SSH 3307. `Conexion::conectar()` lo agrega al DSN solo si está definido y no vacío.
- `APP_ENC_KEY` cifra secretos guardados en BD (token NubeFact, AES-256-CBC). Cambiarla deja ilegibles los secretos ya cifrados → hay que volver a guardarlos.
- El nombre de BD canónico en manual/esquema es `bdmsramelina`, pero el despliegue real puede usar otro (ver `config.php`). No asumir el nombre del manual.
- PDO singleton vía `Conexion::conectar()` (`modelo/conexion.php`), `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `utf8mb4`. Siempre prepared statements.
- Esquema base: `plantilla_bd.sql`; migraciones numeradas en `actualizaciones/00N_*.sql` (idempotentes, comprueban `information_schema`).

## Rutas y control de acceso

- `.htaccess`: `domain/{slug}` → `index.php?ruta={slug}` (`^([-a-zA-Z0-9_]+)$`).
- **Fuente de verdad: `$rutasPermitidas` en `vistas/plantilla.php`** — incluye los roles por ruta. Se incluye `vistas/modulos/{ruta}.php`.
- El control se aplica **antes de cualquier salida HTML** (si no, `header()` ya no funciona). `["*"]` = cualquier usuario autenticado. Debe coincidir con los endpoints AJAX y con `vistas/modulos/menu.php`.
- Rutas especiales: `ticket_pdf` se sirve **sin plantilla HTML** (`exit` temprano); `ticket_compartir` es público con token aleatorio. `nueva_compra` existe como ruta además de `compras`.
- `usuarios` es `["*"]` en el mapa pero el módulo restringe a `SuperAdministrador`; `metodos_pago` y `auditoria` son solo `SuperAdministrador`.
- `requerirPerfil()` responde 403 solo con header `X-Requested-With: XMLHttpRequest`; si no, redirige 302.

## Password hashing

- Nuevas: `hashPassword()` (`password_hash`, PASSWORD_DEFAULT). Verificar: `checkPassword()` (`password_verify` → fallback `crypt` con `OLD_CRYPT_SALT`).
- Auto-upgrade en login: `needsRehash()` + `ModeloUsuarios::mdlActualizarPassword()`. Todo en `modelo/config.php`.

## Estructura

```
index.php                      bootstrap + includes manuales
controladores/{nombre}.controlador.php   solo métodos static
modelo/{nombre}.modelo.php     solo métodos static; usan Conexion::conectar()
ajax/{nombre}.ajax.php         handlers: sesión → CSRF → perfil → jsonOk/jsonError
vistas/modulos/{nombre}.php    plantillas de página
vistas/js/{nombre}.js          lógica por módulo
modelo/nubefact.php, modelo/consulta_documento.php   cliente API / RENIEC
actualizaciones/00N_*.sql      migraciones idempotentes
pruebas/                       scripts PHP CLI (sin framework)
documentos/MANUAL-DE-CONFIGURACION.md
```

## Módulos y roles

- catálogo: `productos`, `categorias`, `importar_productos` (CSV); comercial: `clientes`, `proveedores`.
- ventas: `pos`, `comprobantes` (NubeFact), `ticket`/`ticket_pdf`/`ticket_compartir`; inventario: `compras`, `nueva_compra`, `inventario` (kardex); caja: `caja`; sistema: `configuracion`, `reportes`, `usuarios`, `metodos_pago`, `auditoria`.
- Perfiles: `SuperAdministrador`, `Administrador`, `Ventas`, `Caja`, `Almacen` (`ModeloUsuarios::PERFILES`). Menú: array `$menu` en `vistas/modulos/menu.php`, `roles => ["*"]` = todos; escapar `$_SESSION` con `htmlspecialchars()` al imprimir.
- Sesión: `$_SESSION["iniciarSesion"] == "ok"`. Globales JS: `CSRF_TOKEN`, `ID_USUARIO`, `tienePerfilAdmin`, `IGV_PORCENTAJE`, `IGV_FACTOR`.
- Patrón AJAX: `sesionIniciada()` → `verificarCSRF()` (salvo lecturas) → `requerirPerfil([...])` → `jsonOk()`/`jsonError()`. Helpers en `modelo/util.php` junto con `tiene_acceso()`, `porcentajeIgv()`, `factorIgv()`, `desglosarLinea()`, `soloFecha()`, `limpiarTexto()`, `money()`.

## Reglas de negocio (no obvias)

- **IGV**: el precio incluye IGV. Desglose centralizado en `desglosarLinea()` (`modelo/util.php`) leyendo `porcentaje_igv` de `configuracion` (18.00 por defecto). **Nunca hardcodear 1.18.**
  - `valor_unitario = precio / factor` (4 dec., sin IGV); `descuento_base = descuento / factor` (2 dec.)
  - `subtotal = valor_unitario * cantidad - descuento_base`; `total = bruto - descuento` (con IGV, no cambia por redondeo); `igv = total - subtotal`
- **Idempotencia**: ventas/compras reciben `token`/`nonce` del cliente y guardan el resultado en `$_SESSION` para que doble clic o reintento no duplique el movimiento.
- **Costo**: `precio_compra` = última compra (con IGV); `costo` = promedio ponderado **sin IGV**, se recalcula solo al entrar mercadería. Kardex guarda `costo_unitario`, `costo_anterior`, `costo_posterior`; `venta_detalle.costo_unitario` fija la utilidad histórica. Anular compra/venta restaura el promedio previo.
- **Precio en POS**: base siempre `productos.precio_venta`. El servidor (`modelo/pos.modelo.php`) valida los ajustes de mostrador: exige perfil en `pos_precio_editar_roles` y, si `pos_precio_minimo_costo=1`, precio ≥ `costo * factorIgv()`. Aceptados → `precios_modificados`, auditados en `VENTA_REGISTRAR`.
- **Caja**: la apertura registra **vendedor** (`id_usuario`, elegible en el formulario) y **número de referencia** (`numero_referencia`, hasta 10 caracteres; migración `018_caja_referencia.sql`); ambos se muestran en turno, historial y detalle, y se auditan. Solo `tipo='EFECTIVO'` suma al cajón (`es_efectivo` derivado del `tipo`). `ModeloCaja::mdlResumen()` suma por `tipo='VENTA'`. POS inserta un `caja_movimientos` por pago con el **neto retenido** (el vuelto sale); el bruto está en `venta_pagos.monto` y el vuelto en `ventas.vuelto`.
- **Series**: `ModeloSeries::mdlReservar()` abre su propia transacción (no anidable); correlativos con `SELECT ... FOR UPDATE`.
- **Tipos de documento cliente** (`ControladorClientes::TIPOS`): solo `-`, `1`, `4`, `6`, `7`, `A`. Códigos inventados son rechazados por NubeFact.
- **Métodos de pago**: uno ya usado en venta se desactiva, no se elimina.
- **Imágenes**: WebP si GD lo soporta (si no, JPEG con su extensión correcta); galería en `producto_imagenes`, portada en `productos.imagen`, máx. 8. `is_uploaded_file()` se comprueba en el **controlador**, el modelo solo procesa el archivo recibido.
- **PDF ticket**: `extensiones/tcpdf.php` vía `ControladorTicketPdf::ctrGenerar()` (80 mm), serie `T001`, nunca enviado a NubeFact.
- `alertaConfirmar(titulo, texto, [callback|'Etiqueta'])` devuelve la promesa de SweetAlert2.

## NubeFact (API oficial)

`modelo/nubefact.php`: `generar_comprobante` = `construirComprobante()`+`enviar()`; `consultar_comprobante` = `construirConsulta()`+`consultarComprobante()`; `generar_anulacion` = `construirAnulacion()`+`enviarAnulacion()`; `consultar_anulacion` = `construirConsultaAnulacion()`+`consultarAnulacion()`.

- La OSE es el proveedor autorizado por SUNAT (aquí NubeFact): se le envía un JSON por POST con `Authorization` + `Content-Type: application/json` y devuelve enlaces a PDF/XML/CDR. La guía es `GUIA-FACTURACION-ELECTRONICA-NUBEFACT-DOC-API JSON V1.txt`.
- Cuenta DEMO por defecto; ruta/token/entorno se configuran en el módulo Configuración (token cifrado en BD con `APP_ENC_KEY`). También se configuran ahí las series/correlativos y `nubefact_sunat_transaction` (migración `017_config_sunat_transaction.sql`), que el JSON envía como `sunat_transaction` (antes iba fijo en 1). Formatos de PDF válidos según la guía: `TICKET`, `A4`, `A5`.
- Descuento al JSON **sin IGV** (`descuento_base`); NubeFact lo aplica antes de impuestos.
- `medio_de_pago` es **un solo campo de texto** con todos los métodos: `EFECTIVO [CONTADO]: S/50.00; YAPE [CONTADO]: S/10.00` (no un array). El POS permite pagos divididos y se concentran ahí (`modelo/nubefact.php:ctrMedioPago`).
- `codigo_unico` = tipo + serie + número: una reemisión **debe reutilizarlos** para no duplicar.
- Ante `SIN_RESPUESTA`/`ERROR` **no reenviar a ciegas**: consultar primero y reenviar solo si NubeFact no conoce el documento.
- Baja solo marca `ANULADA` cuando SUNAT confirma; si falla queda `anulacion_estado='PENDIENTE'` (verificar con `consultar_anulacion`). Venta con comprobante emitido no se puede anular.
- Series activas desde 29/11: **FACTURA=F002, BOLETA=B002**, correlativo 0 (primer envío = 1). Se eligieron series nuevas para no reutilizar F001/B001 del proveedor anterior (F001 iba en 553, B001 en 28136) y evitar duplicar números ante SUNAT. T001 sigue siendo ticket interno. Requiere registrar F002/B002 en la cuenta NubeFact (paso externo del usuario).
- Series de notas listas para cuando se implemente su emisión: `FC02` (NC factura), `FD02` (ND factura), `BC02` (NC boleta), `BD02` (ND boleta), todas en 0. La guía exige prefijo F para facturas/sus notas y B para boletas/sus notas, y `tipo_de_comprobante` 3/4. `ctrEmitir` hoy solo emite facturas y boletas.
- **El POS emite la factura/boleta al confirmar el pago** (`pos.js` → `ajax/comprobantes.ajax.php?accion=emitir`). La venta queda registrada aunque falle la emisión (queda pendiente en Comprobantes). Si la OSE devuelve `enlace_del_pdf`, el POS ofrece abrir ese PDF; "Nota de venta" sigue siendo solo ticket interno.

## Comandos

- No hay build/lint/typecheck/CI en root. Servir: `php -S localhost:8000`.
- **⚠️ NO ejecutar contra la BD real**: `php pruebas/pruebas_integracion.php` y `php pruebas/limpiar_pruebas.php` borran TODAS las ventas, compras, caja, tickets, comprobantes y auditoría (no solo datos "PRUEBA"). Solo en BD descartable.
- Seguro (levanta su propio servidor en :8123, crea/borra solo su usuario): `php pruebas/prueba_precio_pos_http.php`.
- Documentación operativa completa: `documentos/MANUAL-DE-CONFIGURACION.md`.

## Migración desde Advenirfac (pendiente)

- El cliente migra a este sistema a fin de año: **hay que pasar toda la data**. Fuente: `https://20608763971.advenirfac.net.pe/` (RUC 20608763971, Libreria Bazar Cajamarca E.I.R.L.).
- Exportación ya hecha en `exportacion_advenir/`: `exportacion_completa.xlsx` (Productos 7.111 × 76 col., Clientes 127, Imágenes 1.094, Info), `imagenes/webp/`, `imagenes/originales/`, `imagenes_mapeo.json`.
- Endpoints usados: `/items/records?page=N` (20 por página, 356 páginas) y `/reports/data-table/persons/customers`. Las presentaciones están en `item_unit_types` (87 productos, con Precio 1/2/3); categorías y marcas están **vacías** en la fuente.
- Al importar en la BD real: solo INSERT puntuales con respaldo previo; nunca borrados masivos (ver advertencia arriba).
- Ya importado (29/11): 7.111 productos, 160 presentaciones con Precio 1/2/3, 1.094 imágenes WebP y 127 clientes nuevos (132 en total). Migración `012_migracion_advenirfac.sql` aplicada; respaldo previo en `Temp/opencode/respaldos/antes_012_*`.
- Clientes completados (29/11): el listado `/reports/data-table/persons/customers` solo traía 5 campos; el detalle `/persons/record/{id}` tiene dirección, ubigeo, departamento/provincia/distrito, condición, barcode, fechas, etc. Migración `014_migracion_clientes_advenirfac.sql` agregó 21 columnas **solo con campos que tienen datos**; los 127 clientes importados se actualizaron y conservan el JSON original en `datos_origen`. Respaldo en `Temp/opencode/respaldos/antes_014_*`.
- Compras completadas (29/11): el detalle `/purchases/record/{id}` aportó serie, número, moneda, tipo de cambio, fechas, estado SUNAT, totales, descuentos y pagos. Migraciones `015_migracion_compras_extra.sql` y `016_datos_origen_proveedores.sql` agregaron solo columnas con datos; 46 proveedores quedaron con ubigeo/departamento/provincia/distrito y JSON original. **El JSON de compras se saneó: NO se guardan credenciales del usuario fuente y la tabla `usuarios` NO se migró ni se tocó.**
- Compras importadas (29/11): 266 compras (2026-02-05 a 2026-11-28), 1.244 líneas, 1 pago, 46 proveedores nuevos (47 total), total S/ 120.716,58. Migración `013_migracion_compras_advenirfac.sql`, respaldo en `Temp/opencode/respaldos/antes_013_*`. **No se recalculó stock ni costo**: los productos ya llegaron con el stock actual de la fuente, así que sumar las compras duplicaría el inventario. **Histórico de ventas y comprobantes: NO se migra** (decisión del cliente).
