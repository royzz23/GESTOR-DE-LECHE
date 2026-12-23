<?php
if (PHP_SAPI !== "cli" || getenv("YOGUR_TEST") !== "1") {
    exit();
}
define("INSTALAR", true);
require __DIR__ . "/../config/db.php";
// CREATE falla si la base ya existe. No se borra ni reemplaza una instalación previa.
$db->exec("CREATE DATABASE `{$c["db"]}` CHARACTER SET utf8mb4");
$db->exec("USE `{$c["db"]}`");
$db->exec(file_get_contents(__DIR__ . "/../sql/esquema.sql"));
$insert = $db->prepare("INSERT INTO cuentas VALUES (?,?,?,?,?)");
$id = 0;
foreach (["Centro", "Sur"] as $sede) {
    foreach (
        [
            "almacen" => "Almacén",
            "despacho" => "Despacho",
            "auditoria" => "Auditoría",
            "turno" => "Despacho",
        ]
        as $nombre => $rol
    ) {
        $insert->execute([
            ++$id,
            $nombre . ($sede === "Sur" ? ".sur" : ""),
            password_hash("Taller06!", PASSWORD_DEFAULT),
            $sede,
            $rol,
        ]);
    }
}
$db->exec(file_get_contents(__DIR__ . "/../sql/semilla.sql"));
echo "Instalación completa\n";
