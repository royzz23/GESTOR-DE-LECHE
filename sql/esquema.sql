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
