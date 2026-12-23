<?php
require_once __DIR__ . "/../vendor/autoload.php";
$c = require __DIR__ . "/conexion.php";
$db = new PDO(
    "mysql:host={$c["host"]};port={$c["port"]};charset=utf8mb4",
    $c["user"],
    $c["password"],
    [
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ],
);
$db->exec("SET time_zone='-05:00'");
if (!defined("INSTALAR")) {
    $db->exec("USE `{$c["db"]}`");
}

