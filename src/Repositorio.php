<?php
namespace Despacho;
interface Repositorio
{
    public function filas(string $sql, array $args = []): array;
    public function uno(string $sql, array $args = []): ?array;
    public function escribir(string $sql, array $args = []): int;
    public function transaccion(callable $fn): mixed;
}
