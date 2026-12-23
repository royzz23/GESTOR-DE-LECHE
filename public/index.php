<?php
use Despacho\{RepositorioPDO, ServicioPedido, ReporteCSV, ReporteHTML};
// Controlador HTTP. Solo se exponen los archivos compilados y la API.
$path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
if ($path !== "/api") {
    $dist = __DIR__ . "/../frontend/dist/frontend/browser/";
    $file = $path === "/" ? "index.html" : basename($path);
    $mime = [
        "js" => "text/javascript",
        "html" => "text/html",
        "css" => "text/css",
        "ico" => "image/x-icon",
        "svg" => "image/svg+xml",
    ];
    $type = $mime[pathinfo($file, PATHINFO_EXTENSION)] ?? null;
    if (!$type || !is_file($dist . $file)) {
        http_response_code(404);
        exit();
    }
    header("Content-Type: $type");
    readfile($dist . $file);
    exit();
}
ini_set("display_errors", "0");
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
session_name("YOGURSESSID");
session_start([
    "cookie_httponly" => true,
    "cookie_samesite" => "Strict",
    "use_strict_mode" => true,
]);
try {
    require __DIR__ . "/../config/db.php";
    $r = new RepositorioPDO($db);
    $a = $_GET["a"] ?? "panel";
    $post = $_SERVER["REQUEST_METHOD"] === "POST";
    // Una cabecera personalizada obliga a solicitudes externas a pasar por CORS.
    if ($post) {
        if (($_SERVER["HTTP_X_TALLER"] ?? "") !== "1") {
            throw new DomainException("Origen inválido", 403);
        }
        $d = json_decode(file_get_contents("php://input"), true);
        if (!is_array($d)) {
            throw new DomainException("Solicitud inválida", 422);
        }
        if ($a === "login") {
            $u = $r->uno("SELECT * FROM cuentas WHERE usuario=?", [
                $d["usuario"] ?? "",
            ]);
            if (!$u || !password_verify($d["clave"] ?? "", $u["clave"])) {
                throw new DomainException(
                    "Usuario o contraseña incorrectos",
                    401,
                );
            }
            session_regenerate_id(true);
            $_SESSION["id"] = $u["id"];
        }
        if ($a === "salir") {
            session_destroy();
            exit("{}");
        }
    } elseif ($_SERVER["REQUEST_METHOD"] !== "GET") {
        throw new DomainException("Método inválido", 405);
    }
    $s = new ServicioPedido($r, $_SESSION["id"] ?? 0);
    session_write_close();
    if ($post && $a !== "login") {
        $id = $s->operar($a, $d);
        header("Location: /api?a=detalle&id=$id", true, 303);
        exit();
    }
    if (in_array($a, ["html", "csv"], true)) {
        $rep = $a === "csv" ? new ReporteCSV($r) : new ReporteHTML($r);
        $rep->renderizar($rep->filtrar($s->cuenta(), $_GET));
        exit();
    }
    echo json_encode(
        $a === "detalle"
            ? $s->expediente((int) ($_GET["id"] ?? 0))
            : $s->panel(),
    );
} catch (Throwable $e) {
    $status =
        $e instanceof DomainException
            ? $e->getCode()
            : ($e->getCode() === "23000"
                ? 409
                : 500);
    if ($status === 500) {
        error_log($e);
    }
    http_response_code($status);
    echo json_encode([
        "error" =>
            $status === 500
                ? "Error interno. Operación cancelada."
                : ($e instanceof DomainException
                    ? $e->getMessage()
                    : "Conflicto de datos"),
    ]);
}
