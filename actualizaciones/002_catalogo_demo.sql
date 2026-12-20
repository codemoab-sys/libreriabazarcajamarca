-- Catalogo de ejemplo para pruebas de la libreria.
-- Seguro para volver a ejecutar: categorias y productos se identifican
-- por nombre y codigo, respectivamente.
-- Ejecutar desde la raiz del proyecto:
--   mysql -uroot bdmsramelina < actualizaciones/002_catalogo_demo.sql

USE bdmsramelina;

START TRANSACTION;

INSERT INTO categorias (nombre)
SELECT s.nombre
FROM (
    SELECT 'PANADERIA' AS nombre
    UNION ALL SELECT 'CARNES Y EMBUTIDOS'
    UNION ALL SELECT 'CONGELADOS'
    UNION ALL SELECT 'MASCOTAS'
    UNION ALL SELECT 'UTILES ESCOLARES'
) AS s
WHERE NOT EXISTS (
    SELECT 1 FROM categorias c WHERE c.nombre = s.nombre
);

INSERT INTO productos
    (codigo, nombre, descripcion, id_categoria, marca, unidad_medida,
     precio_compra, precio_venta, stock, stock_minimo, tipo_igv, estado, fecha_alta)
SELECT s.codigo, s.nombre, 'Producto de ejemplo para pruebas.', c.id, s.marca, s.unidad,
       s.precio_compra, s.precio_venta, 12, 3, 1, 1, NOW()
FROM (
    SELECT 'DM-PAN-001' AS codigo, 'Pan francés (unidad)' AS nombre, 'PANADERIA' AS categoria, 'Panadería local' AS marca, 'NIU' AS unidad, 0.20 AS precio_compra, 0.30 AS precio_venta
    UNION ALL SELECT 'DM-PAN-002', 'Pan de molde blanco', 'PANADERIA', 'Bimbo', 'NIU', 6.00, 8.50
    UNION ALL SELECT 'DM-PAN-003', 'Pan integral de molde', 'PANADERIA', 'Bimbo', 'NIU', 7.00, 9.50
    UNION ALL SELECT 'DM-PAN-004', 'Bizcocho dulce (unidad)', 'PANADERIA', 'Panadería local', 'NIU', 0.80, 1.20
    UNION ALL SELECT 'DM-PAN-005', 'Queque marmoleado (porción)', 'PANADERIA', 'Panadería local', 'NIU', 1.20, 1.80
    UNION ALL SELECT 'DM-PAN-006', 'Galleta de soda', 'PANADERIA', 'San Jorge', 'PAQ', 1.60, 2.20
    UNION ALL SELECT 'DM-PAN-007', 'Tostadas clásicas', 'PANADERIA', 'Bimbo', 'PAQ', 3.00, 4.20
    UNION ALL SELECT 'DM-PAN-008', 'Tortillas de trigo', 'PANADERIA', 'Bimbo', 'PAQ', 5.50, 7.50
    UNION ALL SELECT 'DM-PAN-009', 'Pan pita', 'PANADERIA', 'Panadería local', 'PAQ', 4.00, 5.50
    UNION ALL SELECT 'DM-PAN-010', 'Rosquitas tradicionales', 'PANADERIA', 'San Jorge', 'PAQ', 2.80, 3.80

    UNION ALL SELECT 'DM-CAR-001', 'Jamón de pierna', 'CARNES Y EMBUTIDOS', 'Otto Kunz', 'KG', 25.00, 34.00
    UNION ALL SELECT 'DM-CAR-002', 'Hot dog clásico', 'CARNES Y EMBUTIDOS', 'San Fernando', 'PAQ', 7.50, 10.00
    UNION ALL SELECT 'DM-CAR-003', 'Salchicha de pollo', 'CARNES Y EMBUTIDOS', 'San Fernando', 'PAQ', 6.00, 8.50
    UNION ALL SELECT 'DM-CAR-004', 'Chorizo parrillero', 'CARNES Y EMBUTIDOS', 'Otto Kunz', 'PAQ', 12.00, 16.00
    UNION ALL SELECT 'DM-CAR-005', 'Mortadela tradicional', 'CARNES Y EMBUTIDOS', 'Laive', 'KG', 16.00, 22.00
    UNION ALL SELECT 'DM-CAR-006', 'Tocino ahumado', 'CARNES Y EMBUTIDOS', 'Otto Kunz', 'PAQ', 14.00, 19.00
    UNION ALL SELECT 'DM-CAR-007', 'Hamburguesa de carne', 'CARNES Y EMBUTIDOS', 'San Fernando', 'PAQ', 11.00, 15.00
    UNION ALL SELECT 'DM-CAR-008', 'Salchicha huachana', 'CARNES Y EMBUTIDOS', 'Laive', 'KG', 18.00, 25.00
    UNION ALL SELECT 'DM-CAR-009', 'Jamón de pavita', 'CARNES Y EMBUTIDOS', 'San Fernando', 'PAQ', 9.00, 12.50
    UNION ALL SELECT 'DM-CAR-010', 'Hot dog de pollo', 'CARNES Y EMBUTIDOS', 'Laive', 'PAQ', 6.50, 9.00

    UNION ALL SELECT 'DM-CON-001', 'Helado de vainilla', 'CONGELADOS', 'DOnofrio', 'L', 13.00, 18.00
    UNION ALL SELECT 'DM-CON-002', 'Helado de chocolate', 'CONGELADOS', 'DOnofrio', 'L', 13.00, 18.00
    UNION ALL SELECT 'DM-CON-003', 'Nuggets de pollo', 'CONGELADOS', 'San Fernando', 'PAQ', 12.00, 16.50
    UNION ALL SELECT 'DM-CON-004', 'Hamburguesa de pollo congelada', 'CONGELADOS', 'San Fernando', 'PAQ', 11.00, 15.00
    UNION ALL SELECT 'DM-CON-005', 'Papas prefritas', 'CONGELADOS', 'McCain', 'PAQ', 10.00, 14.00
    UNION ALL SELECT 'DM-CON-006', 'Verduras mixtas congeladas', 'CONGELADOS', 'Greenland', 'PAQ', 6.50, 9.00
    UNION ALL SELECT 'DM-CON-007', 'Choclo desgranado congelado', 'CONGELADOS', 'Greenland', 'PAQ', 5.00, 7.00
    UNION ALL SELECT 'DM-CON-008', 'Pulpa de fresa congelada', 'CONGELADOS', 'Frutix', 'PAQ', 7.00, 10.00
    UNION ALL SELECT 'DM-CON-009', 'Pescado empanizado congelado', 'CONGELADOS', 'Aqua', 'PAQ', 15.00, 20.00
    UNION ALL SELECT 'DM-CON-010', 'Tequeños de queso congelados', 'CONGELADOS', 'Tiyapuy', 'PAQ', 13.00, 18.00

    UNION ALL SELECT 'DM-MAS-001', 'Alimento para perro adulto', 'MASCOTAS', 'Ricocan', 'KG', 8.00, 11.00
    UNION ALL SELECT 'DM-MAS-002', 'Alimento para cachorro', 'MASCOTAS', 'Ricocan', 'KG', 9.00, 12.50
    UNION ALL SELECT 'DM-MAS-003', 'Alimento para gato adulto', 'MASCOTAS', 'Mimaskot', 'KG', 10.00, 14.00
    UNION ALL SELECT 'DM-MAS-004', 'Alimento para gatito', 'MASCOTAS', 'Mimaskot', 'KG', 11.00, 15.00
    UNION ALL SELECT 'DM-MAS-005', 'Comida húmeda para perro', 'MASCOTAS', 'Pedigree', 'NIU', 3.00, 4.50
    UNION ALL SELECT 'DM-MAS-006', 'Comida húmeda para gato', 'MASCOTAS', 'Whiskas', 'NIU', 3.20, 4.80
    UNION ALL SELECT 'DM-MAS-007', 'Galletas para perro', 'MASCOTAS', 'Ricocan', 'PAQ', 5.00, 7.00
    UNION ALL SELECT 'DM-MAS-008', 'Arena sanitaria para gato', 'MASCOTAS', 'Michiko', 'KG', 8.00, 11.00
    UNION ALL SELECT 'DM-MAS-009', 'Shampoo para perro', 'MASCOTAS', 'Pet Care', 'NIU', 10.00, 14.00
    UNION ALL SELECT 'DM-MAS-010', 'Hueso masticable para perro', 'MASCOTAS', 'Dog Chow', 'NIU', 4.00, 6.00

    UNION ALL SELECT 'DM-UTI-001', 'Cuaderno cuadriculado A4', 'UTILES ESCOLARES', 'Loro', 'NIU', 4.00, 5.50
    UNION ALL SELECT 'DM-UTI-002', 'Cuaderno rayado A4', 'UTILES ESCOLARES', 'Loro', 'NIU', 4.00, 5.50
    UNION ALL SELECT 'DM-UTI-003', 'Lapicero azul', 'UTILES ESCOLARES', 'Faber-Castell', 'NIU', 0.80, 1.20
    UNION ALL SELECT 'DM-UTI-004', 'Lapicero negro', 'UTILES ESCOLARES', 'Faber-Castell', 'NIU', 0.80, 1.20
    UNION ALL SELECT 'DM-UTI-005', 'Lápiz de grafito', 'UTILES ESCOLARES', 'Faber-Castell', 'NIU', 0.70, 1.00
    UNION ALL SELECT 'DM-UTI-006', 'Borrador blanco', 'UTILES ESCOLARES', 'Artesco', 'NIU', 0.50, 0.80
    UNION ALL SELECT 'DM-UTI-007', 'Tajador plástico', 'UTILES ESCOLARES', 'Artesco', 'NIU', 0.60, 1.00
    UNION ALL SELECT 'DM-UTI-008', 'Colores x12', 'UTILES ESCOLARES', 'Faber-Castell', 'CJA', 5.50, 7.50
    UNION ALL SELECT 'DM-UTI-009', 'Plumones x12', 'UTILES ESCOLARES', 'Artesco', 'CJA', 7.00, 9.50
    UNION ALL SELECT 'DM-UTI-010', 'Pegamento escolar', 'UTILES ESCOLARES', 'Artesco', 'NIU', 1.50, 2.20
) AS s
JOIN categorias c ON c.nombre = s.categoria
WHERE NOT EXISTS (
    SELECT 1 FROM productos p WHERE p.codigo = s.codigo
);

INSERT INTO movimientos
    (id_producto, tipo, cantidad, stock_anterior, stock_posterior,
     referencia_tipo, referencia_id, detalle, id_usuario, fecha)
SELECT p.id, 'INICIAL', p.stock, 0, p.stock,
       'PRODUCTO', p.id, 'Stock inicial de catalogo de ejemplo',
       (SELECT MIN(u.id) FROM usuarios u), NOW()
FROM productos p
WHERE p.codigo LIKE 'DM-%'
  AND p.stock > 0
  AND NOT EXISTS (
      SELECT 1 FROM movimientos m
      WHERE m.id_producto = p.id
        AND m.tipo = 'INICIAL'
        AND m.referencia_tipo = 'PRODUCTO'
        AND m.referencia_id = p.id
  );

COMMIT;
