# Casos de uso
```mermaid
flowchart LR
 A[Almacenero] --> E(Enviar o corregir)
 A --> X(Ver expediente)
 D[Despachador] --> X
 D --> C(Asignar lotes)
 D --> V(Devolver con motivo)
 U[Auditoría] --> X
 U --> R(Consultar resumen)
 CSV(Exportar CSV) -. extiende .-> R
 E --> P(Validar cuenta, sede, estado y autor)
 C --> P
 V --> P
 X --> S(Filtrar sede)
 R --> S
 C --> L(Un lote o varios)
```
# Secuencia
```mermaid
sequenceDiagram
 participant A as Angular
 participant H as Controlador PHP
 participant S as ServicioPedido
 participant R as RepositorioPDO
 participant M as MySQL
 A->>H: POST id, clave y versión
 H->>S: operar con cuenta de sesión
 S->>R: transaccion
 R->>M: BEGIN y bloqueo del pedido
 S->>R: comprobar permisos y clave
 alt Sin permiso
 R->>M: ROLLBACK
 H-->>A: 403
 else Reintento idéntico
 R->>M: COMMIT sin escritura
 H-->>A: 303 al comprobante
 else Conflicto
 R->>M: ROLLBACK
 H-->>A: 409
 else Solicitud vigente
 R->>M: Bloquear lotes y registrar clave
 loop Mientras falten cajas
 S->>R: Descontar libres y registrar saldo
 end
 alt Insuficiencia o fallo
 R->>M: ROLLBACK
 H-->>A: 409 o 500
 else Completo
 R->>M: Estado, versión, historial y COMMIT
 H-->>A: 303 al expediente
 end
 end
```
# Clases y registros de dominio
```mermaid
classDiagram
 Repositorio <|.. RepositorioPDO
 ServicioPedido --> Repositorio
 ServicioPedido : operar()
 ServicioPedido : expediente()
 ServicioPedido : asignar()
 Repositorio : transaccion()
 Repositorio : filas()
 Repositorio : escribir()
 Reporte <|-- ReporteHTML
 Reporte <|-- ReporteCSV
 Reporte --> Repositorio
 Reporte : filtrar()
 Reporte : renderizar()
 Cuenta "1" --> "*" Pedido : crea
 Pedido : sede
 Pedido : estado
 Pedido : version
 Pedido "1" --> "1..*" Detalle
 Pedido "1" --> "*" Historial
 Pedido "1" --> "0..1" Confirmacion
 Confirmacion : clave
 Confirmacion : huella
 Confirmacion "1" --> "1..*" Movimiento
 Lote "1" --> "*" Movimiento
 Movimiento : cajas
 Movimiento : saldo
 Lote : retiro
 Lote : reservas
 Lote : fisicas
```
Los registros de dominio se leen como filas asociativas de PDO.
