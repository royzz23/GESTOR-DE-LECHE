<?php
// Comprobación de arranque de solo lectura. No intenta restaurar datos.
if (PHP_SAPI !== 'cli') exit;
try {
    require __DIR__ . '/db.php';
    $db->query("SELECT id, rol, sede FROM cuentas LIMIT 1")->fetch();
    $db->query("SELECT pedido, cuenta, accion FROM historial LIMIT 1")->fetch();
    $db->query("CALL resumen('Centro','2026-12-01','2026-12-31')")->closeCursor();
    echo "Base verificada: " . $c['db'] . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, "No se pudo verificar la base. " . $e->getMessage() . PHP_EOL);
    exit(1);
}
