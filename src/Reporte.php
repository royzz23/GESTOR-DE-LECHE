<?php
namespace Despacho;
abstract class Reporte
{
    public function __construct(private Repositorio $r) {}
    public function filtrar(array $u, array $q): array
    {
        if (
            $u["rol"] !== "Auditoría" ||
            ($q["sede"] ?? $u["sede"]) !== $u["sede"]
        ) {
            throw new \DomainException("Acceso denegado", 403);
        }
        $a = ServicioPedido::fecha($q["desde"] ?? "");
        $b = ServicioPedido::fecha($q["hasta"] ?? "");
        if ($a > $b) {
            throw new \DomainException("Intervalo inválido", 422);
        }
        $rows = $this->r->filas("CALL resumen(?,?,?)", [$u["sede"], $a, $b]);
        $rows[] = [
            "codigo" => "Total",
            "cajas" => array_sum(array_column($rows, "cajas")),
            "despachos" => array_sum(array_column($rows, "despachos")),
        ];
        return $rows;
    }
    abstract public function renderizar(array $rows): void;
}
