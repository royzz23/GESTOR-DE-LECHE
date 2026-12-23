<?php
namespace Despacho;
class RepositorioPDO implements Repositorio
{
    public function __construct(private \PDO $db) {}
    private function ejecutar(string $sql, array $args): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($args);
        return $q;
    }
    public function filas(string $sql, array $args = []): array
    {
        $q = $this->ejecutar($sql, $args);
        $rows = $q->fetchAll();
        $q->closeCursor();
        return $rows;
    }
    public function uno(string $sql, array $args = []): ?array
    {
        return $this->filas($sql, $args)[0] ?? null;
    }
    public function escribir(string $sql, array $args = []): int
    {
        $this->ejecutar($sql, $args);
        return (int) $this->db->lastInsertId();
    }
    public function transaccion(callable $fn): mixed
    {
        $this->db->beginTransaction();
        try {
            $resultado = $fn();
            $this->db->commit();
            return $resultado;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
