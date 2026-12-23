<?php
// Exclusivamente CLI. La base de trabajo nunca se restaura desde aquí.
if (PHP_SAPI !== "cli") {
    exit();
}
if (getenv("YOGUR_TEST") !== "1") { fwrite(STDERR, "Se requiere una sesión de prueba."); exit(1); }
require __DIR__ . "/../config/db.php";
if ($db->query("SELECT DATABASE()")->fetchColumn() !== "nata_pruebas_" . getenv("YOGUR_RUN")) {
    throw new RuntimeException("Base de ensayo incorrecta");
}
if (($argv[1] ?? "") === "finalizar") {
    $db->exec("DROP DATABASE " . $c["db"]);
    exit;
}
if ($argv[1] === "ver") {
    echo json_encode([
        "stock" => $db
            ->query(
                "SELECT fisicas FROM lotes WHERE sede='Centro' ORDER BY codigo",
            )
            ->fetchAll(PDO::FETCH_COLUMN),
        "version" => $db
            ->query("SELECT version FROM pedidos WHERE id=1")
            ->fetchColumn(),
        "claves" => $db
            ->query("SELECT COUNT(*) FROM confirmaciones")
            ->fetchColumn(),
        "movimientos" => $db
            ->query("SELECT COUNT(*) FROM movimientos")
            ->fetchColumn(),
    ]);
    exit();
}
if ($argv[1] === "quitar") {
    $db->exec("DROP TRIGGER fallo");
    exit();
}
$db->exec(file_get_contents(__DIR__ . "/../sql/restaurar.sql"));
if ($argv[1] === "P02") {
    $db->exec("UPDATE detalles SET cajas=5 WHERE pedido=1");
}
if ($argv[1] === "P03") {
    $db->exec("UPDATE detalles SET cajas=12 WHERE pedido=1");
}
if ($argv[1] === "P04") {
    $db->exec("UPDATE lotes SET retiro='2026-12-24' WHERE codigo='A'");
}
if ($argv[1] === "P06") {
    $db->exec(
        "CREATE TRIGGER fallo AFTER UPDATE ON lotes FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fallo de prueba'",
    );
}
if ($argv[1] === "V") {
    $db->exec("UPDATE detalles SET fecha='2026-12-24', cajas=5 WHERE pedido=1");
}
