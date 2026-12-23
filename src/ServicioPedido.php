<?php
namespace Despacho;
use DomainException;

final class ServicioPedido
{
    public function __construct(private Repositorio $r, private int $cuenta) {}

    public static function fecha(mixed $f): string
    {
        if (
            !is_string($f) ||
            !preg_match('/^[1-9]\d{3}-\d\d-\d\d$/D', $f) ||
            !checkdate(substr($f, 5, 2), substr($f, 8, 2), substr($f, 0, 4))
        ) {
            throw new DomainException("Fecha inválida", 422);
        }
        return $f;
    }
    private function texto(mixed $v, int $max): string
    {
        if (!is_string($v) || trim($v) === "" || strlen(trim($v)) > $max) {
            throw new DomainException(
                "Revisa los campos obligatorios y su longitud",
                422,
            );
        }
        return trim($v);
    }
    public function cuenta(bool $bloquear = false): array
    {
        return $this->r->uno(
            "SELECT id,usuario,rol,sede FROM cuentas WHERE id=?" .
                ($bloquear ? " FOR SHARE" : ""),
            [$this->cuenta],
        ) ?? throw new DomainException("Inicia sesión", 401);
    }
    // Todo acceso directo contrasta la sede persistida con la de la cuenta.
    private function pedido(int $id, array $u, bool $bloquear = false): array
    {
        return $this->r->uno(
            "SELECT * FROM pedidos WHERE id=? AND sede=?" .
                ($bloquear ? " FOR UPDATE" : ""),
            [$id, $u["sede"]],
        ) ?? throw new DomainException("Pedido fuera de tu sede", 403);
    }
    public function panel(): array
    {
        $u = $this->cuenta();
        $args = [$u["sede"]];
        return [
            "usuario" => $u,
            "lotes" => $this->r->filas(
                "SELECT * FROM lotes WHERE sede=? ORDER BY retiro,codigo",
                $args,
            ),
            "pedidos" => $this->r->filas(
                "SELECT p.*,d.fecha,d.cliente,d.cajas,d.documento,c.usuario FROM pedidos p
      JOIN cuentas c ON c.id=p.autor JOIN detalles d ON d.pedido=p.id AND d.revision=p.version-(p.estado='Confirmado')
      WHERE p.sede=? ORDER BY p.id DESC",
                $args,
            ),
        ];
    }
    public function expediente(int $id): array
    {
        $p = $this->pedido($id, $this->cuenta());
        return [
            "pedido" => $p,
            "versiones" => $this->r->filas(
                "SELECT * FROM detalles WHERE pedido=? ORDER BY revision DESC",
                [$id],
            ),
            "historial" => $this->r->filas(
                "SELECT h.*,c.usuario FROM historial h JOIN cuentas c ON c.id=h.cuenta WHERE pedido=? ORDER BY h.id DESC",
                [$id],
            ),
            "movimientos" => $this->r->filas(
                "SELECT codigo,cajas,saldo FROM movimientos JOIN lotes ON lote=id WHERE pedido=? ORDER BY retiro,codigo",
                [$id],
            ),
        ];
    }
    public function operar(string $accion, array $datos): int
    {
        return $this->r->transaccion(function () use ($accion, $datos) {
            $u = $this->cuenta(true);
            $enviar = $accion === "enviar";
            if (
                !in_array($accion, ["enviar", "devolver", "confirmar"], true) ||
                $u["rol"] !== ($enviar ? "Almacén" : "Despacho")
            ) {
                throw new DomainException("Rol sin permiso", 403);
            }
            $id = $datos["id"] ?? 0;
            if (!is_int($id) || $id < 0 || (!$enviar && !$id)) {
                throw new DomainException("Pedido inválido", 422);
            }
            $motivo = null;
            $v = 1;
            if ($id) {
                $p = $this->pedido($id, $u, true);
                if (($p["autor"] === $this->cuenta) !== $enviar) {
                    throw new DomainException("Autor sin permiso", 403);
                }
                if ($accion === "confirmar") {
                    $clave = $datos["clave"] ?? "";
                    if (
                        !is_string($clave) ||
                        !preg_match('/^[a-zA-Z0-9-]{8,80}$/D', $clave)
                    ) {
                        throw new DomainException("Clave inválida", 422);
                    }
                    ksort($datos);
                    $huella = hash("sha256", json_encode($datos));
                    // El reintento legítimo conserva la versión anterior. Resolverlo primero.
                    $prev = $this->r->uno(
                        "SELECT * FROM confirmaciones WHERE clave=?",
                        [$clave],
                    );
                    if ($prev) {
                        if (
                            $prev["cuenta"] === $this->cuenta &&
                            $prev["pedido"] === $id &&
                            $prev["huella"] === $huella
                        ) {
                            return $id;
                        }
                        throw new DomainException(
                            "Clave reutilizada con cambios",
                            409,
                        );
                    }
                }
                if (
                    $p["version"] !== ($datos["version"] ?? null) ||
                    $p["estado"] !== ($enviar ? "Devuelto" : "En revisión")
                ) {
                    throw new DomainException(
                        "El pedido cambió. Actualiza el expediente.",
                        409,
                    );
                }
                $v = $p["version"] + 1;
            }
            if ($enviar) {
                $estado = "En revisión";
                $n = $datos["cajas"] ?? null;
                if (!is_int($n) || $n < 1 || $n > 2147483647) {
                    throw new DomainException("Cantidad inválida", 422);
                }
                if (!$id) {
                    $id = $this->r->escribir(
                        "INSERT INTO pedidos(sede,autor) VALUES (?,?)",
                        [$u["sede"], $this->cuenta],
                    );
                }
                $this->r->escribir("INSERT INTO detalles VALUES(?,?,?,?,?,?)", [
                    $id,
                    $v,
                    $this->texto($datos["cliente"] ?? "", 90),
                    $this->texto($datos["documento"] ?? "", 60),
                    self::fecha($datos["fecha"] ?? ""),
                    $n,
                ]);
            } elseif ($accion === "devolver") {
                $estado = "Devuelto";
                $motivo = $this->texto($datos["motivo"] ?? "", 300);
                --$v; // La corrección creará la siguiente versión.
            } else {
                $estado = "Confirmado";
                $this->asignar($p, $clave, $huella);
            }
            $this->r->escribir(
                "UPDATE pedidos SET estado=?,version=? WHERE id=?",
                [$estado, $v, $id],
            );
            $this->r->escribir(
                "INSERT INTO historial(pedido,cuenta,accion,version,motivo) VALUES(?,?,?,?,?)",
                [$id, $this->cuenta, $estado, $v, $motivo],
            );
            return $id;
        });
    }
    // Bloquea existencias compartidas. Si falta una caja, la transacción revierte incluso la clave.
    private function asignar(array $p, string $clave, string $huella): void
    {
        $id = $p["id"];
        $d = $this->r->uno(
            "SELECT * FROM detalles WHERE pedido=? AND revision=? FOR UPDATE",
            [$id, $p["version"]],
        );
        $lotes = $this->r->filas(
            "SELECT * FROM lotes WHERE sede=? AND bloqueado=0 AND retiro>? ORDER BY retiro,codigo FOR UPDATE",
            [$p["sede"], $d["fecha"]],
        );
        $this->r->escribir(
            "INSERT INTO confirmaciones(pedido,clave,huella,cuenta) VALUES(?,?,?,?)",
            [$id, $clave, $huella, $this->cuenta],
        );
        $faltan = $d["cajas"];
        foreach ($lotes as $l) {
            $n = min($faltan, $l["fisicas"] - $l["reservas"]);
            if (!$n) {
                continue;
            }
            $saldo = $l["fisicas"] - $n;
            $this->r->escribir("UPDATE lotes SET fisicas=? WHERE id=?", [
                $saldo,
                $l["id"],
            ]);
            $this->r->escribir("INSERT INTO movimientos VALUES(?,?,?,?)", [
                $id,
                $l["id"],
                $n,
                $saldo,
            ]);
            $faltan -= $n;
            if (!$faltan) {
                return;
            }
        }
        throw new DomainException(
            "Faltan $faltan caja(s). No se descontó inventario.",
            409,
        );
    }
}
