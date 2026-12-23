<?php
namespace Despacho;
class ReporteCSV extends Reporte
{
    public function renderizar(array $rows): void
    {
        header("Content-Type: text/csv; charset=utf-8");
        header('Content-Disposition: attachment; filename="despachos.csv"');
        $out = fopen("php://output", "w");
        fputcsv($out, ["Lote", "Cajas", "Asignaciones"], ",", '"', "");
        foreach ($rows as $row) {
            fputcsv($out, $row, ",", '"', "");
        }
    }
}
