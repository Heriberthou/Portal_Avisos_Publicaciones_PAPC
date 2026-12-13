<?php

/**
 * Mapa de rutas y matriz de permisos (Fase III, actividad 11, entregables E1 y E2).
 *
 * Se genera a partir de config/rutas.php y config/permisos.php, es decir,
 * de las reglas que el servidor aplica de verdad: si alguien cambia una
 * ruta o un permiso, el mapa cambia con ella.
 *
 * Uso (consola, desde la carpeta del proyecto; usa la base del .env solo
 * para construir los controladores, no consulta ni modifica datos):
 *   php herramientas/mapa-rutas.php            -> tablas en Markdown
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/nucleo/arranque.php';

$dependencias = Aplicacion::construirDependencias(obtenerConexionBaseDatos());
/** @var RoleMiddleware $roleMiddleware */
$roleMiddleware = $dependencias['roleMiddleware'];
$enrutador = new Enrutador($dependencias['authMiddleware'], $roleMiddleware, $dependencias['auditoriaModel']);
(require RUTA_RAIZ . '/config/rutas.php')($enrutador, $dependencias);

$descripcionAcceso = [
    Enrutador::ACCESO_PUBLICO       => 'No (pública)',
    Enrutador::ACCESO_SOLO_INVITADO => 'No (solo sin sesión)',
    Enrutador::ACCESO_AUTENTICADO   => 'Sí',
];

$salida = "## E1. Mapa de rutas\n\n"
    . "Generado con `php herramientas/mapa-rutas.php`. Toda ruta POST exige además token CSRF.\n\n"
    . "| Método | Ruta | Controlador::método | Sesión | Permiso | Roles permitidos |\n|---|---|---|---|---|---|\n";
$permisosUsados = [];
foreach ($enrutador->listarRutas() as $ruta) {
    $roles = match (true) {
        $ruta['permiso'] !== null => implode(', ', $roleMiddleware->obtenerRolesConPermiso($ruta['permiso'])),
        $ruta['acceso'] === Enrutador::ACCESO_SOLO_INVITADO => 'Solo visitantes sin sesión',
        default => 'Cualquiera',
    };
    if ($ruta['permiso'] !== null) {
        $permisosUsados[$ruta['permiso']] = true;
    }
    $salida .= sprintf(
        "| %s | `%s` | %s | %s | %s | %s |\n",
        $ruta['metodo'],
        $ruta['ruta'],
        $ruta['accion'],
        $descripcionAcceso[$ruta['acceso']],
        $ruta['permiso'] !== null ? '`' . $ruta['permiso'] . '`' : '—',
        $roles
    );
}

$matriz = require RUTA_RAIZ . '/config/permisos.php';
$roles = array_merge([RoleMiddleware::ROL_INVITADO], UsuarioModel::ROLES);
$salida .= "\n## E2. Matriz de permisos (rol × permiso)\n\n"
    . "Lo que no aparece marcado se deniega (denegación por defecto). \"En ruta\" indica si alguna ruta actual usa el permiso;\n"
    . "los demás están reservados para módulos futuros del portal.\n\n"
    . '| Permiso | ' . implode(' | ', $roles) . " | En ruta |\n|---|" . str_repeat('---|', count($roles)) . "---|\n";
foreach ($matriz as $permiso => $rolesPermitidos) {
    $celdas = array_map(static fn (string $rol): string => in_array($rol, $rolesPermitidos, true) ? 'Sí' : '—', $roles);
    $salida .= '| `' . $permiso . '` | ' . implode(' | ', $celdas) . ' | ' . (isset($permisosUsados[$permiso]) ? 'Sí' : 'No') . " |\n";
}

fwrite(STDOUT, $salida);
