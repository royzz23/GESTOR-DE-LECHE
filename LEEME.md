# Nata · Despacho de yogur por fecha de retiro

Sistema de pedidos, inventario por lotes y auditoría para las sedes Centro y Sur. Aplicación académica de demostración local.

## Inicio con Laragon

Requisitos: PHP 8.2 o superior con PDO MySQL, Composer y MySQL 8.4. El repositorio ya incluye Angular compilado.

1. Inicia MySQL y abre HeidiSQL. En una instalación nueva, ejecuta el archivo completo [sql/datos.sql](sql/datos.sql). Crea la base `yogur_taller`, sus tablas, el procedimiento de resumen y los datos de demostración. Si ya tienes esa base instalada, omite la importación.
2. Si tu conexión difiere del ejemplo local, copia `config/ejemplo.php` a `config/local.php` y modifica los valores en la copia privada.
3. Desde la raíz del proyecto ejecuta los siguientes comandos.

```powershell
composer install
php config/comprobar.php
php -S 127.0.0.1:8077 public/index.php
```

Abre [Nata](http://127.0.0.1:8077/) y deja la terminal abierta. Usa Ctrl+C para detener el servidor. El servidor integrado y las cuentas de muestra son solo para desarrollo local.

**Advertencia:** sql/restaurar.sql elimina pedidos y movimientos de la base seleccionada. La suite lo ejecuta exclusivamente en una copia temporal.

## Cuentas de demostración

La clave de todas las cuentas es **Taller06!**. Úsalas únicamente para demostraciones locales.

| Centro | Sur | Permiso |
|---|---|---|
| almacen | almacen.sur | Crear y corregir pedidos propios devueltos |
| despacho | despacho.sur | Confirmar o devolver pedidos ajenos |
| turno | turno.sur | Segundo despachador para concurrencia |
| auditoria | auditoria.sur | Consultar y descargar el resumen |

Para probar el flujo, entra con despacho, abre el pedido 1 y revisa su simulación. Confirma y vuelve a abrirlo para imprimir el comprobante. Entra con auditoria para consultar diciembre de 2026. La opción Inventario permite cambiar la fecha sin modificar el pedido. Para probar el ciclo de corrección, registra una nueva solicitud con almacen y devuélvela desde despacho indicando el motivo.

## Guía del código

- frontend/src/app/app.ts mantiene la sesión visual, la simulación y los filtros. app.html contiene los formularios y styles.scss adapta las vistas a móvil e impresión.
- public/index.php recibe GET para consultar y POST para modificar. La cookie de sesión es HttpOnly y SameSite Strict. Los POST exigen X-Taller. Al confirmar se responde 303 hacia el expediente.
- src/ServicioPedido.php resuelve permisos, versiones, devoluciones y asignaciones. La sesión conserva el identificador de cuenta. Se consulta su sede en MySQL y se compara con pedidos.sede incluso al abrir un id directamente. El servidor deriva la sede de la cuenta.
- src/RepositorioPDO.php ejecuta consultas parametrizadas y controla BEGIN, COMMIT y ROLLBACK. En asignar se leen bajo FOR UPDATE los lotes vigentes, se restan reservas y se consumen por retiro y código. La insuficiencia revierte todo.
- Cada versión de contenido registra una referencia documental, cliente, fecha y cantidad. El taller usa una línea de yogur por pedido. Devolver mantiene la versión, reenviar crea otro detalle y confirmar aumenta la versión conservando el último detalle. El documento se registra por referencia, sin carga de archivos.
- La confirmación bloquea primero el pedido. Una clave ya procesada con la misma cuenta, recurso y huella recupera el comprobante antes de evaluar la versión. La clave UNIQUE y la PRIMARY KEY sobre pedido en confirmaciones impiden duplicados incluso desde conexiones distintas. Un conflicto devuelve 409. Los movimientos guardan las cajas y el saldo físico al confirmar.
- src/Reporte.php llama al procedimiento resumen. ReporteHTML y ReporteCSV comparten filas, intervalo inclusivo y totales. Asignaciones cuenta pares pedido-lote. El inventario se carga desde SQL y la pantalla es de consulta.

## Pruebas y desarrollo opcional

- Para consultar los saldos usa `php pruebas/verificar.php` con MySQLi habilitado. Si la extensión está instalada pero inactiva usa `php -d extension=mysqli pruebas/verificar.php`.
- Para repetir la suite automatizada, instala Node 24 y Microsoft Edge. Deja libres 8177 y 8178. La cuenta de MySQL debe poder crear y eliminar bases temporales y crear procedimientos y disparadores. Ejecuta desde la raíz los dos comandos siguientes.

```powershell
npm.cmd --prefix frontend ci
node frontend/pruebas.mjs
```

Cada ejecución crea una base exclusiva con prefijo nata_pruebas_ e identificador aleatorio. Se restaura cada escenario dentro de esa base y se elimina la base temporal al finalizar. Los saldos impresos siguen el orden A, B, C, D. La fecha de despacho inicial es el 22/12/2026. La hora de la bitácora usa UTC−5.

Para modificar la interfaz, inicia PHP en 8077 y usa `npm.cmd --prefix frontend start` en otra terminal. El proxy dirige /api al puerto 8077. Compila con `npm.cmd --prefix frontend run build` y conserva la carpeta frontend/dist al entregar.

Consulta los [tres diagramas Mermaid](diagramas/modelo.md).
