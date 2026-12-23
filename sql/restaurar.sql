-- Ejecutar exclusivamente en la copia de pruebas.
DROP TRIGGER IF EXISTS fallo;
DELETE FROM movimientos;
DELETE FROM confirmaciones;
DELETE FROM historial;
DELETE FROM detalles;
DELETE FROM pedidos;
DELETE FROM lotes;
ALTER TABLE pedidos AUTO_INCREMENT=1;
ALTER TABLE lotes AUTO_INCREMENT=1;

INSERT INTO lotes(sede,codigo,retiro,fisicas,reservas,bloqueado) VALUES
('Centro','A','2026-12-26',8,3,0),('Centro','B','2026-12-24',6,0,0),
('Centro','C','2026-12-22',10,0,0),('Centro','D','2026-12-23',4,0,1),
('Sur','S1','2026-12-29',18,2,0);
INSERT INTO pedidos(sede,autor) VALUES ('Centro',1),('Sur',5);
INSERT INTO detalles VALUES
(1,1,'Quiosco Central','SOL-001','2026-12-22',9),
(2,1,'Quiosco Sur','SOL-002','2026-12-22',5);
INSERT INTO historial(pedido,cuenta,accion,version) VALUES (1,1,'Enviado',1),(2,5,'Enviado',1);
