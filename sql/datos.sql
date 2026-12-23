-- Ejecutar completo en HeidiSQL. No altera las tablas de mysql.
CREATE DATABASE IF NOT EXISTS yogur_taller CHARACTER SET utf8mb4;
USE yogur_taller;
SET NAMES utf8mb4;
SET default_storage_engine=InnoDB;
CREATE TABLE IF NOT EXISTS cuentas(
 id INT PRIMARY KEY, usuario VARCHAR(40) UNIQUE NOT NULL, clave VARCHAR(255) NOT NULL,
 sede ENUM('Centro','Sur') NOT NULL, rol ENUM('Almacén','Despacho','Auditoría') NOT NULL
);
CREATE TABLE IF NOT EXISTS lotes(
 id INT AUTO_INCREMENT PRIMARY KEY, sede VARCHAR(12) NOT NULL, codigo VARCHAR(10) NOT NULL,
 retiro DATE NOT NULL, fisicas INT NOT NULL, reservas INT NOT NULL, bloqueado BOOLEAN NOT NULL,
 UNIQUE(sede,codigo), CHECK(fisicas>=reservas AND reservas>=0)
);
CREATE TABLE IF NOT EXISTS pedidos(
 id INT AUTO_INCREMENT PRIMARY KEY, sede VARCHAR(12) NOT NULL, autor INT NOT NULL,
 estado ENUM('En revisión','Devuelto','Confirmado') NOT NULL DEFAULT 'En revisión',
 version INT NOT NULL DEFAULT 1, FOREIGN KEY(autor) REFERENCES cuentas(id)
);
-- Una línea por versión porque el taller maneja un único producto.
CREATE TABLE IF NOT EXISTS detalles(
 pedido INT, revision INT, cliente VARCHAR(90) NOT NULL, documento VARCHAR(60) NOT NULL,
 fecha DATE NOT NULL, cajas INT NOT NULL CHECK(cajas>0),
 PRIMARY KEY(pedido,revision), FOREIGN KEY(pedido) REFERENCES pedidos(id)
);
CREATE TABLE IF NOT EXISTS historial(
 id INT AUTO_INCREMENT PRIMARY KEY, pedido INT NOT NULL, cuenta INT NOT NULL,
 momento DATETIME DEFAULT CURRENT_TIMESTAMP, accion VARCHAR(30), version INT, motivo VARCHAR(300),
 FOREIGN KEY(pedido) REFERENCES pedidos(id), FOREIGN KEY(cuenta) REFERENCES cuentas(id)
);
CREATE TABLE IF NOT EXISTS confirmaciones(
 pedido INT PRIMARY KEY, clave VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin UNIQUE NOT NULL,
 huella CHAR(64) NOT NULL, cuenta INT NOT NULL, momento DATETIME DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(pedido) REFERENCES pedidos(id), FOREIGN KEY(cuenta) REFERENCES cuentas(id)
);
CREATE TABLE IF NOT EXISTS movimientos(
 pedido INT, lote INT, cajas INT NOT NULL CHECK(cajas>0), saldo INT NOT NULL CHECK(saldo>=0),
 PRIMARY KEY(pedido,lote), FOREIGN KEY(pedido) REFERENCES confirmaciones(pedido),
 FOREIGN KEY(lote) REFERENCES lotes(id)
);
CREATE PROCEDURE IF NOT EXISTS resumen(IN ubicacion VARCHAR(12), IN desde DATE, IN hasta DATE)
 SELECT l.codigo, SUM(m.cajas) cajas, COUNT(*) despachos
 FROM movimientos m JOIN lotes l ON l.id=m.lote JOIN pedidos p ON p.id=m.pedido
 JOIN detalles d ON d.pedido=p.id AND d.revision=p.version-1
 WHERE p.sede=ubicacion AND d.fecha BETWEEN desde AND hasta
 GROUP BY l.codigo ORDER BY l.codigo;

START TRANSACTION;
SET @demo = '$2y$12$pIyx2yeirpzy2ayM8xphn.cDjc9RUzMIbttl4Mi/YJp8a5tGe7ooe';
INSERT INTO cuentas(id,usuario,clave,sede,rol)
SELECT n,usuario,@demo,sede,rol FROM (
 SELECT 1 n,'almacen' usuario,'Centro' sede,'Almacén' rol
 UNION ALL SELECT 2,'despacho','Centro','Despacho'
 UNION ALL SELECT 3,'auditoria','Centro','Auditoría'
 UNION ALL SELECT 4,'turno','Centro','Despacho'
 UNION ALL SELECT 5,'almacen.sur','Sur','Almacén'
 UNION ALL SELECT 6,'despacho.sur','Sur','Despacho'
 UNION ALL SELECT 7,'auditoria.sur','Sur','Auditoría'
 UNION ALL SELECT 8,'turno.sur','Sur','Despacho'
) demo WHERE NOT EXISTS (SELECT 1 FROM cuentas);

INSERT INTO lotes(sede,codigo,retiro,fisicas,reservas,bloqueado)
SELECT s,c,f,n,r,b FROM (
 SELECT 'Centro' s,'A' c,'2026-12-26' f,8 n,3 r,0 b
 UNION ALL SELECT 'Centro','B','2026-12-24',6,0,0
 UNION ALL SELECT 'Centro','C','2026-12-22',10,0,0
 UNION ALL SELECT 'Centro','D','2026-12-23',4,0,1
 UNION ALL SELECT 'Sur','S1','2026-12-29',18,2,0
) demo WHERE NOT EXISTS (SELECT 1 FROM lotes l WHERE l.sede=demo.s AND l.codigo=demo.c);

INSERT INTO pedidos(id,sede,autor)
SELECT IF(c.id=1,1,2),c.sede,c.id FROM cuentas c
WHERE ((c.id=1 AND c.usuario='almacen') OR (c.id=5 AND c.usuario='almacen.sur'))
AND NOT EXISTS (SELECT 1 FROM pedidos p WHERE p.id=IF(c.id=1,1,2));

INSERT INTO detalles(pedido,revision,cliente,documento,fecha,cajas)
SELECT p.id,1,IF(p.id=1,'Quiosco Central','Quiosco Sur'),IF(p.id=1,'SOL-001','SOL-002'),'2026-12-22',IF(p.id=1,9,5)
FROM pedidos p WHERE (p.id,p.autor) IN ((1,1),(2,5)) AND p.version=1 AND p.estado='En revisión'
AND NOT EXISTS(SELECT 1 FROM detalles d WHERE d.pedido=p.id);

INSERT INTO historial(pedido,cuenta,accion,version)
SELECT p.id,p.autor,'Enviado',1 FROM pedidos p JOIN detalles d ON d.pedido=p.id AND d.revision=1
WHERE (p.id,p.autor,d.documento) IN ((1,1,'SOL-001'),(2,5,'SOL-002'))
AND NOT EXISTS (SELECT 1 FROM historial h WHERE h.pedido=p.id);
COMMIT;
