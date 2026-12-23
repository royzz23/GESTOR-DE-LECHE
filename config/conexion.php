<?php
// Usar el mismo destino en PDO y en la verificación independiente MySQLi.
$c = require is_file(__DIR__ . "/local.php") ? __DIR__ . "/local.php" : __DIR__ . "/ejemplo.php";
if (getenv("YOGUR_TEST") === "1") {
    $run = getenv("YOGUR_RUN");
    if (!is_string($run) || !preg_match('/^[a-f0-9]{24}$/D', $run)) {
        throw new RuntimeException("Inicia las pruebas con node frontend/pruebas.mjs");
    }
    $destino = "nata_pruebas_" . $run;
    if (strcasecmp($c["db"], $destino) === 0) {
        throw new RuntimeException("La base de pruebas debe ser independiente.");
    }
    $c["db"] = $destino;
}
if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $c["db"])) {
    throw new RuntimeException("Nombre de base inválido");
}
return $c;
