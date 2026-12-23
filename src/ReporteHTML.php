<?php
namespace Despacho;
class ReporteHTML extends Reporte
{
    public function renderizar(array $rows): void
    {
        header("Content-Type: text/html; charset=utf-8");
        require __DIR__ . "/../vistas/resumen.php";
    }
}
