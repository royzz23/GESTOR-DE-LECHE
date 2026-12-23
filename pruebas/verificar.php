<?php
if (PHP_SAPI !== "cli") {
    exit();
}
$c = require __DIR__ . "/../config/conexion.php";
$cn = new mysqli(
    $c["host"],
    $c["user"],
    $c["password"],
    $c["db"],
    $c["port"],
);
$cn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
foreach (
    $cn->query(
        "SELECT sede,codigo,fisicas,reservas, fisicas-reservas AS no_reservadas FROM lotes ORDER BY sede,codigo",
    )
    as $r
) {
    echo json_encode($r) . "\n";
}
$cn->commit();

