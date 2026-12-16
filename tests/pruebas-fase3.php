<?php

/**
 * Pruebas de la Fase III (actividades 11 a 15) con los MISMOS identificadores
 * del documento del docente: AUTHZ-01..06, CSRF-01..07, XSS-01..06,
 * PASS-01..07 y RATE-01..08. Cada informe de docs/fase-iii/ remite a ellas.
 *
 * Se ejecutan dentro de la suite HTTP (servidor php -S real, sin JavaScript:
 * el cliente envía las solicitudes tal cual, como haría un atacante que no
 * usa el formulario). Las cuentas son ficticias y la base es desechable.
 */

declare(strict_types=1);

/**
 * @param MarcoPruebas $marco Marco de pruebas.
 * @param array<string, mixed> $contexto Ayudantes de pruebas-http.php.
 * @return void
 */
return static function (MarcoPruebas $marco, array $contexto): void {
    /** @var BaseDatosPruebas $baseDatos */
    $baseDatos = $contexto['baseDatos'];
    /** @var callable(): ClienteHttp $nuevoCliente */
    $nuevoCliente = $contexto['nuevoCliente'];
    $obtenerUbicacion = $contexto['obtenerUbicacion'];
    $solicitarPorHttp = $contexto['solicitarPorHttp'];
    $verificarPorHttp = $contexto['verificarPorHttp'];
    /** @var ClienteHttp $clientePrincipal Sesión administrativa (creada en H05). */
    $clientePrincipal = $contexto['clientePrincipal'];
    $correoPrincipal = 'paula@http.mx';

    $conexion = $baseDatos->obtenerConexionAdministrativa();
    $contrasenaFase3 = 'el cangrejo azul cruza la arena';

    /** Cuenta USUARIO activa y validada, creada directamente (preparación del escenario). */
    $crearCuenta = static function (string $correo, string $nombre, ?string $contrasena = null) use ($conexion, $contrasenaFase3): int {
        $conexion->prepare("INSERT INTO usuario (nombres_usuario, apellido_paterno_usuario, correo_electronico_usuario, hash_contrasena_usuario,
                rol_usuario, estado_cuenta_usuario, tipo_integrante_usuario, fecha_validacion_institucional_usuario)
            VALUES (?, 'Ficticia', ?, ?, 'USUARIO', 'ACTIVA', 'ALUMNO', NOW())")
            ->execute([$nombre, $correo, GestorContrasenas::generarHash($contrasena ?? $contrasenaFase3)]);
        return (int) $conexion->lastInsertId();
    };

    /** Inicio de sesión inmediato (sin simular el paso del tiempo). */
    $entrar = static function (string $correo, string $contrasena) use ($nuevoCliente): array {
        $cliente = $nuevoCliente();
        $respuesta = $cliente->enviar('/iniciar-sesion', [
            'token_csrf' => $cliente->obtenerTokenDe('/iniciar-sesion'),
            'correo_electronico' => $correo,
            'contrasena' => $contrasena,
        ]);
        return [$cliente, $respuesta];
    };
    $hashDe = static fn (string $correo): string => (string) $baseDatos->obtenerFilaUsuario($correo)['hash_contrasena_usuario'];
    $eventos = static fn (string $accion): int => $baseDatos->contarEventos($accion);

    $idLuisa = $crearCuenta('luisa@fase3.mx', 'Luisa');
    $idPrincipal = (int) $baseDatos->obtenerFilaUsuario($correoPrincipal)['id_usuario'];
    $baseDatos->limpiarIntentos();
    [$clienteLuisa] = $entrar('luisa@fase3.mx', $contrasenaFase3);

    /* ===================== Actividad 11: control de acceso ===================== */

    $marco->probar('AUTHZ-01', 'Sin sesión a ruta protegida: se rechaza y no se ejecuta la acción', static function () use ($nuevoCliente, $obtenerUbicacion, $baseDatos, $correoPrincipal, $idPrincipal): void {
        $anonimo = $nuevoCliente();
        MarcoPruebas::afirmarIgual('/iniciar-sesion', $obtenerUbicacion($anonimo->obtener('/admin/usuarios')), 'GET sin sesión lleva al login');
        $respuesta = $anonimo->enviar('/admin/usuarios/estado', ['token_csrf' => $anonimo->obtenerTokenDe('/iniciar-sesion'), 'id_usuario' => $idPrincipal, 'estado_nuevo' => 'SUSPENDIDA', 'contrasena_confirmacion' => 'x']);
        MarcoPruebas::afirmarIgual(401, $respuesta['codigo'], 'POST sin sesión: 401');
        MarcoPruebas::afirmarIgual('ACTIVA', $baseDatos->obtenerFilaUsuario($correoPrincipal)['estado_cuenta_usuario'], 'No cambió nada');
    });

    $marco->probar('AUTHZ-02', 'Sesión con rol no permitido: 403 y denegación registrada', static function () use ($clienteLuisa, $eventos): void {
        $antes = $eventos('ACCESO_DENEGADO');
        MarcoPruebas::afirmarIgual(403, $clienteLuisa->obtener('/admin/usuarios')['codigo'], 'USUARIO en /admin/usuarios');
        MarcoPruebas::afirmarIgual($antes + 1, $eventos('ACCESO_DENEGADO'), 'Queda en la bitácora');
    });

    $marco->probar('AUTHZ-03', 'Rol autorizado accede solo a lo permitido', static function () use ($clientePrincipal, $clienteLuisa): void {
        MarcoPruebas::afirmarIgual(200, $clientePrincipal->obtener('/admin/usuarios')['codigo'], 'Principal en /admin/usuarios');
        MarcoPruebas::afirmarIgual(200, $clienteLuisa->obtener('/inicio')['codigo'], 'USUARIO en su inicio');
        MarcoPruebas::afirmarIgual(200, $clienteLuisa->obtener('/cuenta/contrasena')['codigo'], 'USUARIO en su propia contraseña');
        MarcoPruebas::afirmarIgual(403, $clienteLuisa->obtener('/admin/solicitudes')['codigo'], 'Pero no en la bandeja');
    });

    $marco->probar('AUTHZ-04', 'Cambiar IdUsuario/IdRecurso no da acceso a datos ajenos ni saca de su ámbito', static function () use ($clienteLuisa, $baseDatos, $correoPrincipal, $idPrincipal, $hashDe, $eventos): void {
        $antes = $eventos('INTENTO_CAMBIO_PRIVILEGIO_DENEGADO');
        $respuesta = $clienteLuisa->enviar('/admin/usuarios/estado', ['token_csrf' => $clienteLuisa->obtenerTokenDe('/inicio'), 'id_usuario' => $idPrincipal, 'estado_nuevo' => 'SUSPENDIDA', 'contrasena_confirmacion' => 'x']);
        MarcoPruebas::afirmarIgual(403, $respuesta['codigo'], 'Suspender a otra cuenta: 403');
        MarcoPruebas::afirmarIgual($antes + 1, $eventos('INTENTO_CAMBIO_PRIVILEGIO_DENEGADO'), 'Intento de privilegio registrado');
        MarcoPruebas::afirmarIgual('ACTIVA', $baseDatos->obtenerFilaUsuario($correoPrincipal)['estado_cuenta_usuario'], 'Sin cambios');
        // El cambio de contraseña usa SIEMPRE la cuenta de la sesión: un id agregado al formulario se rechaza.
        $hashPrincipal = $hashDe($correoPrincipal);
        $manipulado = $clienteLuisa->enviar('/cuenta/contrasena', ['token_csrf' => $clienteLuisa->obtenerTokenDe('/cuenta/contrasena'), 'id_usuario' => $idPrincipal, 'contrasena_actual' => 'x', 'contrasena' => 'una frase nueva para otra cuenta']);
        MarcoPruebas::afirmarIgual(400, $manipulado['codigo'], 'Campo id_usuario inesperado: 400');
        MarcoPruebas::afirmarIgual($hashPrincipal, $hashDe($correoPrincipal), 'La contraseña del principal no cambió');
    });

    $marco->probar('AUTHZ-05', 'URL no visible en el menú: el servidor rechaza si no hay permiso', static function () use ($clienteLuisa): void {
        foreach (['/admin/bitacora', '/admin/roles', '/admin/solicitudes/detalle?id=1', '/codigos-recuperacion'] as $ruta) {
            MarcoPruebas::afirmarIgual(403, $clienteLuisa->obtener($ruta)['codigo'], "USUARIO en {$ruta}");
        }
    });

    $marco->probar('AUTHZ-06', 'Ruta sin regla explícita: se deniega por defecto', static function () use ($nuevoCliente, $clienteLuisa): void {
        MarcoPruebas::afirmarIgual(404, $nuevoCliente()->obtener('/admin/exportar-usuarios')['codigo'], 'Ruta no registrada: 404');
        MarcoPruebas::afirmarIgual(405, $clienteLuisa->solicitar('DELETE', '/inicio')['codigo'], 'Método no registrado: 405');
        MarcoPruebas::afirmarIgual(405, $clienteLuisa->obtener('/cerrar-sesion')['codigo'], 'GET a una acción POST: 405');
        $dependencias = Aplicacion::construirDependencias(obtenerConexionBaseDatos());
        $enrutador = new Enrutador($dependencias['authMiddleware'], $dependencias['roleMiddleware'], $dependencias['auditoriaModel']);
        $accion = static fn (): Respuesta => Respuesta::redireccion('/');
        foreach ([
            'autenticada sin permiso' => [Enrutador::ACCESO_AUTENTICADO, null],
            'acceso desconocido'      => ['administradores', 'administrar_cuentas'],
            'permiso inexistente'     => [Enrutador::ACCESO_AUTENTICADO, 'exportar_todo'],
        ] as $caso => [$acceso, $permiso]) {
            $rechazada = false;
            try {
                $enrutador->agregarRuta('GET', '/prueba', $accion, $acceso, $permiso);
            } catch (LogicException) {
                $rechazada = true;
            }
            MarcoPruebas::afirmar($rechazada, "La aplicación no admite una ruta {$caso}");
        }
    });

    $marco->probar('R-11', 'Con una sesión abierta, el login no cambia de cuenta en silencio: avisa y conserva la identidad', static function () use ($clienteLuisa, $obtenerUbicacion, $correoPrincipal): void {
        $respuesta = $clienteLuisa->enviar('/iniciar-sesion', ['token_csrf' => $clienteLuisa->obtenerTokenDe('/inicio'), 'correo_electronico' => $correoPrincipal, 'contrasena' => 'la marea sube despacio por la tarde']);
        MarcoPruebas::afirmarIgual('/inicio', $obtenerUbicacion($respuesta), 'No procesa otro inicio de sesión');
        $inicio = $clienteLuisa->obtener('/inicio')['cuerpo'];
        MarcoPruebas::afirmar(str_contains($inicio, 'Ya hay una sesión abierta') && str_contains($inicio, 'luisa@fase3.mx'), 'Avisa con qué cuenta sigue');
        MarcoPruebas::afirmar(str_contains($inicio, 'Luisa') && !str_contains($inicio, '/admin/'), 'Sigue siendo Luisa, sin opciones administrativas');
    });

    /* ===================== Actividad 12: CSRF ===================== */

    $marco->probar('CSRF-01..05', 'POST válido se procesa; sin token, alterado, de otra sesión o por GET no cambian datos', static function () use ($crearCuenta, $entrar, $nuevoCliente, $hashDe, $contrasenaFase3, $obtenerUbicacion): void {
        $crearCuenta('carlos@fase3.mx', 'Carlos');
        [$cliente] = $entrar('carlos@fase3.mx', $contrasenaFase3);
        $hashInicial = $hashDe('carlos@fase3.mx');
        $campos = ['contrasena_actual' => $contrasenaFase3, 'contrasena' => 'la gaviota duerme sobre el muelle'];
        $tokenValido = $cliente->obtenerTokenDe('/cuenta/contrasena');

        MarcoPruebas::afirmarIgual(400, $cliente->enviar('/cuenta/contrasena', $campos)['codigo'], 'CSRF-02 sin token: 400');
        $alterado = substr($tokenValido, 0, -1) . ($tokenValido[-1] === 'a' ? 'b' : 'a');
        MarcoPruebas::afirmarIgual(400, $cliente->enviar('/cuenta/contrasena', $campos + ['token_csrf' => $alterado])['codigo'], 'CSRF-03 alterado: 400');
        $otraSesion = $nuevoCliente()->obtenerTokenDe('/iniciar-sesion');
        MarcoPruebas::afirmarIgual(400, $cliente->enviar('/cuenta/contrasena', $campos + ['token_csrf' => $otraSesion])['codigo'], 'CSRF-04 de otra sesión: 400');
        MarcoPruebas::afirmarIgual(200, $cliente->obtener('/cuenta/contrasena?' . http_build_query($campos))['codigo'], 'CSRF-05 GET solo muestra el formulario');
        MarcoPruebas::afirmarIgual($hashInicial, $hashDe('carlos@fase3.mx'), 'Ninguna de las anteriores cambió la contraseña');

        $valida = $cliente->enviar('/cuenta/contrasena', $campos + ['token_csrf' => $tokenValido]);
        MarcoPruebas::afirmarIgual('/inicio', $obtenerUbicacion($valida), 'CSRF-01 con token válido se procesa');
        MarcoPruebas::afirmar($hashInicial !== $hashDe('carlos@fase3.mx'), 'Y sí cambió');
    });

    $marco->probar('CSRF-06', 'Solicitud tipo AJAX: el servidor valida el token del encabezado X-CSRF-Token', static function () use ($crearCuenta, $entrar, $contrasenaFase3, $hashDe): void {
        $crearCuenta('celia@fase3.mx', 'Celia');
        [$cliente] = $entrar('celia@fase3.mx', $contrasenaFase3);
        $token = $cliente->obtenerTokenDe('/cuenta/contrasena');
        $hashInicial = $hashDe('celia@fase3.mx');
        $campos = ['contrasena_actual' => $contrasenaFase3, 'contrasena' => 'el faro gira despacio toda la noche'];
        MarcoPruebas::afirmarIgual(400, $cliente->enviar('/cuenta/contrasena', $campos, ['X-CSRF-Token: ' . str_repeat('0', 64)])['codigo'], 'Encabezado incorrecto: 400');
        MarcoPruebas::afirmarIgual($hashInicial, $hashDe('celia@fase3.mx'), 'Sin cambios');
        MarcoPruebas::afirmarIgual(303, $cliente->enviar('/cuenta/contrasena', $campos, ['X-CSRF-Token: ' . $token])['codigo'], 'Encabezado correcto: se procesa');
    });

    $marco->probar('CSRF-07', 'Cookie de sesión: HttpOnly y SameSite=Lax; Secure solo con HTTPS (documentado)', static function () use ($nuevoCliente): void {
        $respuesta = $nuevoCliente()->obtener('/iniciar-sesion');
        MarcoPruebas::afirmar(preg_match('/^Set-Cookie: papc_sesion=[^\r\n]*/mi', $respuesta['encabezados'], $cookie) === 1, 'Se crea la cookie de sesión');
        MarcoPruebas::afirmar(stripos($cookie[0], 'HttpOnly') !== false, 'HttpOnly');
        MarcoPruebas::afirmar(stripos($cookie[0], 'SameSite=Lax') !== false, 'SameSite=Lax');
        MarcoPruebas::afirmar(stripos($cookie[0], 'Secure') === false, 'Sin Secure en desarrollo por HTTP (en producción con HTTPS: __Host- y Secure)');
        MarcoPruebas::afirmar(!str_contains($respuesta['cuerpo'], 'token_csrf=') && preg_match('/name="token_csrf" value="[a-f0-9]{64}"/', $respuesta['cuerpo']) === 1, 'Token de 256 bits en campo oculto, nunca en la URL');
    });

    /* ===================== Actividad 13: XSS ===================== */

    $carga = '"><script>alert(1)</script><img src=x onerror=alert(2)>';
    $marco->probar('XSS-01/03/05', 'Caracteres HTML reflejados en cuerpo y atributo se muestran como texto', static function () use ($nuevoCliente, $carga): void {
        $cliente = $nuevoCliente();
        $respuesta = $cliente->enviar('/iniciar-sesion', ['token_csrf' => $cliente->obtenerTokenDe('/iniciar-sesion'), 'correo_electronico' => $carga, 'contrasena' => 'x']);
        MarcoPruebas::afirmar(!str_contains($respuesta['cuerpo'], '<script>alert(1)</script>') && !str_contains($respuesta['cuerpo'], '<img src=x'), 'No se refleja activo');
        MarcoPruebas::afirmar(str_contains($respuesta['cuerpo'], 'value="&quot;&gt;&lt;script&gt;'), 'XSS-05: en el atributo value queda codificado y entrecomillado');
    });

    $marco->probar('XSS-02', 'Dato almacenado y mostrado después en otra sesión: no ejecuta contenido', static function () use ($solicitarPorHttp, $verificarPorHttp, $baseDatos, $clientePrincipal, $carga): void {
        $solicitarPorHttp('Xavier', 'Prueba', 'xavier@fase3.mx', 'ALUMNO', 'X9001');
        $verificarPorHttp('xavier@fase3.mx');
        $idSolicitud = (int) $baseDatos->obtenerFilaSolicitud('xavier@fase3.mx')['id_solicitud_acceso'];
        $token = $clientePrincipal->obtenerTokenDe('/admin/solicitudes/detalle?id=' . $idSolicitud);
        $clientePrincipal->enviar('/admin/solicitudes/rechazar', ['token_csrf' => $token, 'id_solicitud' => $idSolicitud, 'motivo_rechazo' => 'Motivo de prueba ' . $carga]);
        $guardado = (string) $baseDatos->obtenerFilaSolicitud('xavier@fase3.mx')['motivo_resolucion_solicitud'];
        MarcoPruebas::afirmar(str_contains($guardado, '<script>'), 'Se guardó tal cual (la codificación es al mostrar)');
        $detalle = $clientePrincipal->obtener('/admin/solicitudes/detalle?id=' . $idSolicitud)['cuerpo'];
        MarcoPruebas::afirmar(!str_contains($detalle, '<script>alert(1)</script>') && str_contains($detalle, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Se muestra como texto');
    });

    $marco->probar('XSS-04/06', 'DOM y revisión de sinks: sin innerHTML/eval y ninguna salida de datos sin codificar', static function (): void {
        $javascript = (string) file_get_contents(RUTA_RAIZ . '/public/js/validacion-formularios.js');
        MarcoPruebas::afirmar(preg_match('/\.(innerHTML|outerHTML)\s*=|insertAdjacentHTML|document\.write|\beval\s*\(|new Function/', $javascript) !== 1, 'XSS-04: el JavaScript usa textContent, no sinks peligrosos');
        $sinCodificar = [];
        $vistas = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(RUTA_RAIZ . '/app/views', FilesystemIterator::SKIP_DOTS));
        foreach ($vistas as $archivo) {
            preg_match_all('/<\?=(.*?)\?>/s', (string) file_get_contents($archivo->getPathname()), $salidas);
            foreach ($salidas[1] as $salida) {
                $usaDatos = preg_match('/\$datosVista\[|\$_(GET|POST|SERVER|COOKIE|REQUEST)|\[\'/', $salida) === 1;
                // Una comparación que solo imprime textos fijos (p. ej. 'selected') no saca datos.
                $soloTextoFijo = preg_match("/\\?\\s*'[^']*'\\s*:\\s*'[^']*'\\s*$/", trim($salida)) === 1;
                if ($usaDatos && !$soloTextoFijo && !str_contains($salida, 'Vista::escapar(') && !str_contains($salida, '(int)')) {
                    $sinCodificar[] = basename($archivo->getPathname()) . ': ' . trim($salida);
                }
            }
        }
        MarcoPruebas::afirmarIgual([], $sinCodificar, 'XSS-06: toda salida de datos pasa por Vista::escapar() o es un entero');
    });

    /* ===================== Actividad 14: política de contraseñas ===================== */

    $crearCuenta('pedro@fase3.mx', 'Pedro');
    $marco->probar('PASS-01..05', 'Corta, frase larga, común, con espacios y más larga que el máximo (sin truncar)', static function () use ($entrar, $hashDe, $contrasenaFase3, $baseDatos): void {
        $baseDatos->limpiarIntentos();
        [$cliente] = $entrar('pedro@fase3.mx', $contrasenaFase3);
        $cambiar = static function (string $actual, string $nueva) use ($cliente): array {
            return $cliente->enviar('/cuenta/contrasena', ['token_csrf' => $cliente->obtenerTokenDe('/cuenta/contrasena'), 'contrasena_actual' => $actual, 'contrasena' => $nueva]);
        };
        $hashInicial = $hashDe('pedro@fase3.mx');
        $corta = $cambiar($contrasenaFase3, 'corta123');
        MarcoPruebas::afirmar($corta['codigo'] === 422 && str_contains($corta['cuerpo'], 'al menos 15 caracteres'), 'PASS-01: menos de 15, mensaje claro');
        $comun = $cambiar($contrasenaFase3, 'Password12345678');
        MarcoPruebas::afirmar($comun['codigo'] === 422 && str_contains($comun['cuerpo'], 'muy común o fácil de adivinar'), 'PASS-03: común/bloqueada');
        $larga = $cambiar($contrasenaFase3, str_repeat('mar azul ', 15));
        MarcoPruebas::afirmar($larga['codigo'] === 422 && str_contains($larga['cuerpo'], 'más de ' . LONGITUD_MAXIMA_CONTRASENA), 'PASS-05: más de 128 se rechaza');
        MarcoPruebas::afirmarIgual($hashInicial, $hashDe('pedro@fase3.mx'), 'Los rechazos no guardaron nada');

        // PASS-02/04: frase larga con espacios, justo en el máximo (128): se acepta completa.
        $frase = substr('las olas llegan lentas a la playa de zicatela mientras los pescadores reparan sus redes y el sol cae detras del faro viejo del puerto escondido', 0, LONGITUD_MAXIMA_CONTRASENA);
        MarcoPruebas::afirmarIgual(LONGITUD_MAXIMA_CONTRASENA, strlen($frase), 'Frase de 128 caracteres');
        MarcoPruebas::afirmarIgual(303, $cambiar($contrasenaFase3, $frase)['codigo'], 'PASS-02/04: frase larga con espacios aceptada');
        $baseDatos->simularPasoDelTiempo(30);
        MarcoPruebas::afirmarIgual(401, $entrar('pedro@fase3.mx', substr($frase, 0, -1))[1]['codigo'], 'PASS-05: sin truncamiento (127 caracteres no sirven)');
        $baseDatos->simularPasoDelTiempo(30);
        MarcoPruebas::afirmarIgual(303, $entrar('pedro@fase3.mx', $frase)[1]['codigo'], 'Los 128 completos sí');
    });

    $marco->probar('PASS-06', 'El formulario permite pegar y autocompletar (gestores de contraseñas)', static function () use ($baseDatos, $nuevoCliente): void {
        $baseDatos->limpiarIntentos();
        $paginas = [$nuevoCliente()->obtener('/iniciar-sesion')['cuerpo']];
        foreach ($paginas as $pagina) {
            MarcoPruebas::afirmar(str_contains($pagina, 'autocomplete="current-password"') && str_contains($pagina, 'autocomplete="username"'), 'Login con autocomplete');
            MarcoPruebas::afirmar(preg_match('/onpaste|oncopy|autocomplete="off"[^>]*type="password"/i', $pagina) !== 1, 'No bloquea pegar');
        }
        $formulario = (string) file_get_contents(RUTA_RAIZ . '/app/views/cambiar-contrasena.php');
        MarcoPruebas::afirmar(str_contains($formulario, 'autocomplete="new-password"') && str_contains($formulario, 'autocomplete="current-password"'), 'Cambio de contraseña con autocomplete');
        MarcoPruebas::afirmar(LONGITUD_MAXIMA_CONTRASENA >= 64, 'Máximo de al menos 64 caracteres');
    });

    $marco->probar('PASS-07', 'Cambio de contraseña: aplica la política, guarda solo el hash y cierra las otras sesiones', static function () use ($crearCuenta, $entrar, $hashDe, $contrasenaFase3, $baseDatos, $obtenerUbicacion, $eventos): void {
        $baseDatos->limpiarIntentos();
        $crearCuenta('paola@fase3.mx', 'Paola');
        [$clienteA] = $entrar('paola@fase3.mx', $contrasenaFase3);
        [$clienteB] = $entrar('paola@fase3.mx', $contrasenaFase3);
        $nueva = 'mi abuela teje redes junto al mar';
        $antes = $eventos('CONTRASENA_CAMBIADA');
        $incorrecta = $clienteA->enviar('/cuenta/contrasena', ['token_csrf' => $clienteA->obtenerTokenDe('/cuenta/contrasena'), 'contrasena_actual' => 'no es la actual de nadie', 'contrasena' => $nueva]);
        MarcoPruebas::afirmar($incorrecta['codigo'] === 422 && str_contains($incorrecta['cuerpo'], 'actual no es correcta'), 'Exige la contraseña actual');
        $baseDatos->simularPasoDelTiempo(30);
        $igual = $clienteA->enviar('/cuenta/contrasena', ['token_csrf' => $clienteA->obtenerTokenDe('/cuenta/contrasena'), 'contrasena_actual' => $contrasenaFase3, 'contrasena' => $contrasenaFase3]);
        MarcoPruebas::afirmar($igual['codigo'] === 422 && str_contains($igual['cuerpo'], 'distinta de la actual'), 'La nueva debe ser distinta');
        $baseDatos->simularPasoDelTiempo(30);
        $exito = $clienteA->enviar('/cuenta/contrasena', ['token_csrf' => $clienteA->obtenerTokenDe('/cuenta/contrasena'), 'contrasena_actual' => $contrasenaFase3, 'contrasena' => $nueva]);
        MarcoPruebas::afirmarIgual('/inicio', $obtenerUbicacion($exito), 'Cambiada');
        $hash = $hashDe('paola@fase3.mx');
        MarcoPruebas::afirmar((str_starts_with($hash, '$argon2id$') || str_starts_with($hash, '$2y$')) && !str_contains($hash, $nueva), 'En la BD solo hay hash (Argon2id o bcrypt)');
        MarcoPruebas::afirmarIgual($antes + 1, $eventos('CONTRASENA_CAMBIADA'), 'Auditado');
        MarcoPruebas::afirmarIgual(200, $clienteA->obtener('/inicio')['codigo'], 'La sesión actual sigue abierta');
        MarcoPruebas::afirmarIgual('/iniciar-sesion', $obtenerUbicacion($clienteB->obtener('/inicio')), 'La otra sesión se cerró');
        $baseDatos->simularPasoDelTiempo(30);
        MarcoPruebas::afirmarIgual(401, $entrar('paola@fase3.mx', $contrasenaFase3)[1]['codigo'], 'La anterior ya no sirve');
        $baseDatos->simularPasoDelTiempo(30);
        MarcoPruebas::afirmarIgual(303, $entrar('paola@fase3.mx', $nueva)[1]['codigo'], 'La nueva sí');
    });

    /* ===================== Actividad 15: fuerza bruta ===================== */

    $crearCuenta('rita@fase3.mx', 'Rita');
    $marco->probar('RATE-01..04', 'Bajo el umbral responde 401; luego retraso progresivo (429 + Retry-After), bloqueo temporal y recuperación', static function () use ($entrar, $baseDatos, $contrasenaFase3, $conexion): void {
        $baseDatos->limpiarIntentos();
        $retryAfter = static fn (array $respuesta): int => preg_match('/^Retry-After:\s*(\d+)/mi', $respuesta['encabezados'], $c) === 1 ? (int) $c[1] : 0;

        // RATE-01: dos fallos seguidos, sin espera.
        foreach ([1, 2] as $fallo) {
            MarcoPruebas::afirmarIgual(401, $entrar('rita@fase3.mx', "contraseña falsa numero {$fallo}")[1]['codigo'], "RATE-01 fallo {$fallo}: 401");
        }
        MarcoPruebas::afirmarIgual(2, $baseDatos->contar('SELECT COUNT(*) FROM intento_acceso'), 'RATE-01 se registraron');

        // RATE-02: el tercero en el mismo instante debe esperar, aunque la contraseña sea correcta.
        [, $demasiadoPronto] = $entrar('rita@fase3.mx', $contrasenaFase3);
        MarcoPruebas::afirmarIgual(429, $demasiadoPronto['codigo'], 'RATE-02 retraso: 429');
        MarcoPruebas::afirmar($retryAfter($demasiadoPronto) >= 1 && $retryAfter($demasiadoPronto) <= RETRASOS_PROGRESIVOS_SEGUNDOS[2], 'RATE-02 Retry-After con la espera del retraso');
        MarcoPruebas::afirmarIgual(2, $baseDatos->contar('SELECT COUNT(*) FROM intento_acceso'), 'Esperar no cuenta como otro fallo');

        // Tras la espera se permite otro intento; se llega al umbral.
        foreach ([3, 4, 5] as $fallo) {
            $baseDatos->simularPasoDelTiempo(RETRASOS_PROGRESIVOS_SEGUNDOS[$fallo - 1] + 1);
            MarcoPruebas::afirmarIgual(401, $entrar('rita@fase3.mx', "contraseña falsa numero {$fallo}")[1]['codigo'], "Fallo {$fallo} tras esperar: 401");
        }

        // RATE-03: durante el bloqueo no se verifica ni con la contraseña correcta.
        $baseDatos->simularPasoDelTiempo(30);
        [, $bloqueado] = $entrar('rita@fase3.mx', $contrasenaFase3);
        MarcoPruebas::afirmar($bloqueado['codigo'] === 429 && $retryAfter($bloqueado) > 60, 'RATE-03 bloqueo temporal: 429 con Retry-After largo');
        MarcoPruebas::afirmar(str_contains($bloqueado['cuerpo'], '¿Olvidó su contraseña?'), 'Ofrece la recuperación');
        MarcoPruebas::afirmarIgual('ACTIVA', $baseDatos->obtenerFilaUsuario('rita@fase3.mx')['estado_cuenta_usuario'], 'La cuenta no se suspende (no es permanente)');

        // RATE-04: al vencer la ventana, vuelve a entrar.
        $baseDatos->simularPasoDelTiempo(VENTANA_INTENTOS_SEGUNDOS);
        MarcoPruebas::afirmarIgual(303, $entrar('rita@fase3.mx', $contrasenaFase3)[1]['codigo'], 'RATE-04 recuperación al terminar el bloqueo');
        $baseDatos->limpiarIntentos();
    });

    $marco->probar('RATE-05/06/08', 'Otra IP no evade el límite por cuenta; una IP con muchas cuentas tiene su propio límite; dos instancias comparten contadores', static function () use ($baseDatos, $contrasenaFase3): void {
        $baseDatos->limpiarIntentos();
        // Cada "instancia" abre su propia conexión, como dos servidores web distintos.
        $abrirConexion = static fn (): PDO => new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', getenv('DB_SERVIDOR'), (int) getenv('DB_PUERTO'), getenv('DB_NOMBRE')),
            (string) getenv('DB_USUARIO'),
            (string) getenv('DB_CONTRASENA'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        $nuevoLimitador = static fn (): LimitadorIntentos => new LimitadorIntentos(new IntentoAccesoModel($abrirConexion()), (string) getenv('CLAVE_HUELLAS'));
        $autenticacion = Aplicacion::construirDependencias(obtenerConexionBaseDatos())['servicioAutenticacion'];

        // RATE-05: 5 fallos desde 5 IP distintas; la sexta IP no puede ni con la contraseña correcta.
        for ($fallo = 1; $fallo <= MAX_INTENTOS_LOGIN; $fallo++) {
            $baseDatos->simularPasoDelTiempo(30);
            $autenticacion->iniciarSesion('rita@fase3.mx', 'falsa ' . $fallo, '198.51.100.' . $fallo);
        }
        $baseDatos->simularPasoDelTiempo(30);
        MarcoPruebas::afirmarIgual(ServicioAutenticacion::RESULTADO_LIMITE_ALCANZADO, $autenticacion->iniciarSesion('rita@fase3.mx', $contrasenaFase3, '198.51.100.99'), 'RATE-05 el límite por cuenta sigue aunque cambie la IP');

        // RATE-06: una IP de laboratorio con fallos repartidos en muchas cuentas.
        $baseDatos->limpiarIntentos();
        $limitador = $nuevoLimitador();
        for ($intento = 1; $intento <= MAX_INTENTOS_LOGIN_ORIGEN; $intento++) {
            $limitador->reservarIntento(LimitadorIntentos::AMBITO_LOGIN, "cuenta{$intento}@fase3.mx", '203.0.113.7', MAX_INTENTOS_LOGIN, MAX_INTENTOS_LOGIN_ORIGEN);
        }
        MarcoPruebas::afirmarIgual(null, $limitador->reservarIntento(LimitadorIntentos::AMBITO_LOGIN, 'otra@fase3.mx', '203.0.113.7', MAX_INTENTOS_LOGIN, MAX_INTENTOS_LOGIN_ORIGEN), 'RATE-06 esa IP alcanza su límite (20 en 15 min)');
        MarcoPruebas::afirmar($limitador->reservarIntento(LimitadorIntentos::AMBITO_LOGIN, 'otra@fase3.mx', '203.0.113.8', MAX_INTENTOS_LOGIN, MAX_INTENTOS_LOGIN_ORIGEN) !== null, 'RATE-06 las demás computadoras del laboratorio no se bloquean');

        // RATE-08: dos instancias (dos conexiones independientes) comparten los contadores en MariaDB.
        $baseDatos->limpiarIntentos();
        $instanciaA = $nuevoLimitador();
        $instanciaB = $nuevoLimitador();
        for ($intento = 1; $intento <= MAX_INTENTOS_LOGIN; $intento++) {
            ($intento % 2 === 0 ? $instanciaA : $instanciaB)->reservarIntento(LimitadorIntentos::AMBITO_LOGIN, 'rita@fase3.mx', '198.51.100.' . $intento, MAX_INTENTOS_LOGIN, MAX_INTENTOS_LOGIN_ORIGEN);
        }
        MarcoPruebas::afirmarIgual(null, $instanciaA->reservarIntento(LimitadorIntentos::AMBITO_LOGIN, 'rita@fase3.mx', '198.51.100.50', MAX_INTENTOS_LOGIN, MAX_INTENTOS_LOGIN_ORIGEN), 'RATE-08 cambiar de instancia no evade el límite');
        $baseDatos->limpiarIntentos();
    });

    $marco->probar('RATE-07', 'Revisión de registros: no aparecen contraseñas, hashes ni tokens', static function () use ($baseDatos, $contrasenaFase3): void {
        $conexion = $baseDatos->obtenerConexionAdministrativa();
        $detalles = implode("\n", $conexion->query('SELECT COALESCE(detalle_auditoria, \'\') FROM auditoria')->fetchAll(PDO::FETCH_COLUMN));
        $bitacoraArchivo = is_file(RUTA_RAIZ . '/storage/logs/app.log') ? (string) file_get_contents(RUTA_RAIZ . '/storage/logs/app.log') : '';
        foreach ([$contrasenaFase3, 'contraseña falsa numero 3', 'la gaviota duerme sobre el muelle', '$argon2id$'] as $secreto) {
            MarcoPruebas::afirmar(!str_contains($detalles, $secreto) && !str_contains($bitacoraArchivo, $secreto), 'No aparece: ' . substr($secreto, 0, 12) . '…');
        }
        $columnas = $conexion->query('SHOW COLUMNS FROM intento_acceso')->fetchAll(PDO::FETCH_COLUMN);
        MarcoPruebas::afirmarIgual(['id_intento_acceso', 'huella_correo_intento_acceso', 'huella_origen_intento_acceso', 'fecha_intento_acceso'], $columnas, 'intento_acceso solo guarda huellas HMAC y fecha');
    });
};
