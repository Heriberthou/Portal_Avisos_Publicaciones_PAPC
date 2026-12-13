<?php

declare(strict_types=1);

/**
 * Activación de cuentas INVITADA y recuperación de contraseña.
 *
 * Reglas (especificación 1.3, 4.6, 5.6, 5.7 y SEG-03/SEG-14):
 *  - El administrador nunca establece ni conoce la contraseña: la crea el
 *    titular con un enlace de un solo uso.
 *  - Tokens con finalidad separada (ACTIVACION / RECUPERACION), guardados
 *    como hash, con caducidad, uno vigente por cuenta y consumo atómico.
 *  - Consumir el enlace NO inicia sesión: se exige un login separado.
 *  - Recuperar no reactiva cuentas SUSPENDIDA o BAJA.
 *  - Al restablecer se cierran todas las sesiones (version_sesion_usuario)
 *    y se invalidan los demás enlaces pendientes.
 *  - La solicitud de recuperación responde igual exista o no la cuenta.
 */
final class ServicioCredenciales
{
    public const RESULTADO_EXITO = 'EXITO';
    public const RESULTADO_ENLACE_INVALIDO = 'ENLACE_INVALIDO';
    public const RESULTADO_CONTRASENA_RECHAZADA = 'CONTRASENA_RECHAZADA';
    public const RESULTADO_RECIBIDA = 'RECIBIDA';
    public const RESULTADO_LIMITE_ALCANZADO = 'LIMITE_ALCANZADO';
    public const RESULTADO_CONTRASENA_ACTUAL_INCORRECTA = 'CONTRASENA_ACTUAL_INCORRECTA';

    /** La contraseña nueva no puede ser la misma que la actual. */
    public const MENSAJE_MISMA_CONTRASENA = 'La contraseña nueva debe ser distinta de la actual.';

    /** Ámbito del límite de intentos al cambiar la contraseña con sesión. */
    private const AMBITO_CAMBIO = 'cambio-contrasena';

    private const AMBITO_LIMITE = 'recuperacion';

    /**
     * @param PDO $conexion Conexión para transacciones.
     * @param UsuarioModel $usuarioModel Cuentas.
     * @param TokenCuentaModel $tokenCuentaModel Enlaces de cuenta.
     * @param AuditoriaModel $auditoriaModel Bitácora.
     * @param LimitadorIntentos $limitadorIntentos Antiautomatización.
     * @param ServicioCorreo $servicioCorreo Notificaciones.
     */
    public function __construct(
        private readonly PDO $conexion,
        private readonly UsuarioModel $usuarioModel,
        private readonly TokenCuentaModel $tokenCuentaModel,
        private readonly AuditoriaModel $auditoriaModel,
        private readonly LimitadorIntentos $limitadorIntentos,
        private readonly ServicioCorreo $servicioCorreo
    ) {
    }

    /**
     * Devuelve la cuenta a la que pertenece un enlace vigente (para mostrar
     * el formulario), sin consumirlo.
     *
     * @param string $token Token en claro.
     * @param string $finalidad ACTIVACION o RECUPERACION.
     * @return array<string, mixed>|null Cuenta en el estado esperado, o null.
     */
    public function obtenerCuentaDeEnlace(string $token, string $finalidad): ?array
    {
        $tokenVigente = $this->tokenCuentaModel->obtenerTokenVigente(GeneradorTokens::calcularHashToken($token), $finalidad);
        if ($tokenVigente === null) {
            return null;
        }
        $usuario = $this->usuarioModel->obtenerUsuarioPorId((int) $tokenVigente['id_usuario_destinatario']);
        $estadoEsperado = $finalidad === TokenCuentaModel::FINALIDAD_ACTIVACION ? UsuarioModel::ESTADO_INVITADA : UsuarioModel::ESTADO_ACTIVA;
        return $usuario !== null && $usuario['estado_cuenta_usuario'] === $estadoEsperado ? $usuario : null;
    }

    /**
     * INVITADA -> ACTIVA con la contraseña elegida.
     *
     * @param string $token Token de activación.
     * @param string|null $contrasena Contraseña nueva.
     * @return array{resultado: string, error: string|null}
     */
    public function activarCuenta(string $token, ?string $contrasena): array
    {
        return $this->aplicarContrasenaConEnlace($token, $contrasena, TokenCuentaModel::FINALIDAD_ACTIVACION);
    }

    /**
     * Cambia la contraseña de una cuenta ACTIVA con un enlace de recuperación.
     *
     * @param string $token Token de recuperación.
     * @param string|null $contrasena Contraseña nueva.
     * @return array{resultado: string, error: string|null}
     */
    public function restablecerContrasena(string $token, ?string $contrasena): array
    {
        return $this->aplicarContrasenaConEnlace($token, $contrasena, TokenCuentaModel::FINALIDAD_RECUPERACION);
    }

    /**
     * "¿Olvidaste tu contraseña?". Siempre responde RECIBIDA (salvo límite):
     *  - Cuenta ACTIVA: enlace de recuperación (30 min).
     *  - Cuenta INVITADA: enlace de activación nuevo (el titular controla el
     *    buzón verificado; así se resuelve un enlace de activación vencido).
     *  - SUSPENDIDA, BAJA o inexistente: no se envía nada.
     *
     * @param string $correo Correo normalizado.
     * @param string $origen IP del cliente.
     * @return string RESULTADO_RECIBIDA o RESULTADO_LIMITE_ALCANZADO.
     */
    public function solicitarRecuperacion(string $correo, string $origen): string
    {
        // Se reserva el envío antes de procesarlo (R-06): cuenta aunque lleguen varios a la vez.
        if ($this->limitadorIntentos->reservarIntento(self::AMBITO_LIMITE, $correo, $origen, MAX_ENVIOS_FORMULARIO_CORREO, MAX_ENVIOS_FORMULARIO_ORIGEN) === null) {
            return self::RESULTADO_LIMITE_ALCANZADO;
        }

        $usuario = $this->usuarioModel->obtenerUsuarioPorCorreo($correo);
        $estado = $usuario['estado_cuenta_usuario'] ?? null;
        $this->auditoriaModel->registrarEventoAuditoria(null, AuditoriaModel::ACCION_RECUPERACION_SOLICITADA, 'usuario', $usuario !== null ? (int) $usuario['id_usuario'] : null, [
            'huellaCorreo' => $this->limitadorIntentos->calcularHuella($correo),
        ]);
        if ($usuario === null || !in_array($estado, [UsuarioModel::ESTADO_ACTIVA, UsuarioModel::ESTADO_INVITADA], true)) {
            return self::RESULTADO_RECIBIDA;
        }

        $idUsuario = (int) $usuario['id_usuario'];
        $token = GeneradorTokens::generarToken();
        if ($estado === UsuarioModel::ESTADO_ACTIVA) {
            $this->tokenCuentaModel->crearToken($idUsuario, TokenCuentaModel::FINALIDAD_RECUPERACION, GeneradorTokens::calcularHashToken($token), VIGENCIA_TOKEN_RECUPERACION_SEGUNDOS);
            $enviado = $this->servicioCorreo->enviarRecuperacion($correo, $token);
        } else {
            $this->tokenCuentaModel->crearToken($idUsuario, TokenCuentaModel::FINALIDAD_ACTIVACION, GeneradorTokens::calcularHashToken($token), VIGENCIA_TOKEN_ACTIVACION_SEGUNDOS);
            $enviado = $this->servicioCorreo->enviarInvitacionActivacion($correo, (string) $usuario['nombres_usuario'], $token);
        }
        if (!$enviado) {
            $this->auditoriaModel->registrarEventoAuditoria(null, AuditoriaModel::ACCION_ENVIO_CORREO_FALLIDO, 'usuario', $idUsuario, ['tipoCorreo' => 'RECUPERACION']);
        }
        return self::RESULTADO_RECIBIDA;
    }

    /**
     * Valida la contraseña, consume el enlace y aplica el cambio en una
     * transacción. Si dos peticiones usan el mismo enlace a la vez, el
     * UPDATE condicional deja pasar solo a una.
     *
     * @param string $token Token en claro.
     * @param string|null $contrasena Contraseña nueva.
     * @param string $finalidad ACTIVACION o RECUPERACION.
     * @return array{resultado: string, error: string|null}
     */
    private function aplicarContrasenaConEnlace(string $token, ?string $contrasena, string $finalidad): array
    {
        $usuario = $this->obtenerCuentaDeEnlace($token, $finalidad);
        if ($usuario === null) {
            $this->auditoriaModel->registrarEventoAuditoria(null, AuditoriaModel::ACCION_ENLACE_INVALIDO, 'token_cuenta', null, ['finalidad' => $finalidad]);
            return ['resultado' => self::RESULTADO_ENLACE_INVALIDO, 'error' => null];
        }

        $errorContrasena = PoliticaContrasenas::validarNuevaContrasena($contrasena, [
            $usuario['correo_electronico_usuario'],
            $usuario['nombres_usuario'],
            $usuario['apellido_paterno_usuario'],
            $usuario['apellido_materno_usuario'],
            $usuario['identificador_institucional_usuario'],
        ]);
        if ($errorContrasena !== null) {
            return ['resultado' => self::RESULTADO_CONTRASENA_RECHAZADA, 'error' => $errorContrasena];
        }

        // El hash (lento a propósito) se calcula fuera de la transacción.
        $hashContrasena = GestorContrasenas::generarHash((string) $contrasena);
        $idUsuario = (int) $usuario['id_usuario'];

        $this->conexion->beginTransaction();
        try {
            $tokenVigente = $this->tokenCuentaModel->obtenerTokenVigente(GeneradorTokens::calcularHashToken($token), $finalidad);
            $aplicado = $tokenVigente !== null
                && (int) $tokenVigente['id_usuario_destinatario'] === $idUsuario
                && $this->tokenCuentaModel->consumirToken((int) $tokenVigente['id_token_cuenta'], $idUsuario)
                && ($finalidad === TokenCuentaModel::FINALIDAD_ACTIVACION
                    ? $this->usuarioModel->activarCuenta($idUsuario, $hashContrasena)
                    : $this->usuarioModel->restablecerContrasena($idUsuario, $hashContrasena));
            if (!$aplicado) {
                $this->conexion->rollBack();
                $this->auditoriaModel->registrarEventoAuditoria(null, AuditoriaModel::ACCION_ENLACE_INVALIDO, 'token_cuenta', null, ['finalidad' => $finalidad]);
                return ['resultado' => self::RESULTADO_ENLACE_INVALIDO, 'error' => null];
            }
            // Los demás enlaces de contraseña pendientes dejan de servir. Al
            // ACTIVAR se conserva el de configurar el segundo factor (la
            // consola entrega ambos al primer principal); al RESTABLECER se
            // invalida todo y, si hace falta, la persona pide otro.
            if ($finalidad === TokenCuentaModel::FINALIDAD_ACTIVACION) {
                $this->tokenCuentaModel->invalidarTokens($idUsuario, TokenCuentaModel::FINALIDAD_ACTIVACION);
                $this->tokenCuentaModel->invalidarTokens($idUsuario, TokenCuentaModel::FINALIDAD_RECUPERACION);
            } else {
                $this->tokenCuentaModel->invalidarTokens($idUsuario);
            }
            $this->auditoriaModel->registrarEventoAuditoria(
                $idUsuario,
                $finalidad === TokenCuentaModel::FINALIDAD_ACTIVACION ? AuditoriaModel::ACCION_CUENTA_ACTIVADA : AuditoriaModel::ACCION_CONTRASENA_RESTABLECIDA,
                'usuario',
                $idUsuario
            );
            $this->conexion->commit();
        } catch (Throwable $excepcion) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $excepcion;
        }
        return ['resultado' => self::RESULTADO_EXITO, 'error' => null];
    }
    /**
     * Segundos que debe esperar quien recibió RESULTADO_LIMITE_ALCANZADO
     * (retraso progresivo o bloqueo temporal; para el encabezado Retry-After).
     *
     * @return int Segundos.
     */
    public function segundosParaReintentar(): int
    {
        return $this->limitadorIntentos->segundosParaReintentar();
    }
    /**
     * Cambio de contraseña con la sesión iniciada (Fase III, actividad 14,
     * prueba PASS-07).
     *
     * Orden: límite de intentos (se reserva antes de comprobar, R-06) ->
     * contraseña actual -> política de la nueva -> guardar el hash nuevo,
     * cerrar las demás sesiones (versión de sesión + 1) e invalidar enlaces
     * de recuperación pendientes. Un error en la contraseña NUEVA no cuenta
     * como intento fallido: no es adivinar un secreto.
     *
     * @param int $idUsuario Cuenta de la sesión actual (nunca un id del formulario).
     * @param string|null $contrasenaActual Contraseña actual.
     * @param string|null $contrasenaNueva Contraseña nueva.
     * @param string $origen IP del cliente.
     * @return array{resultado: string, error: string|null, usuario: array<string, mixed>|null}
     */
    public function cambiarContrasena(int $idUsuario, ?string $contrasenaActual, ?string $contrasenaNueva, string $origen): array
    {
        $usuario = $this->usuarioModel->obtenerUsuarioPorId($idUsuario);
        if ($usuario === null || !UsuarioModel::puedeIniciarSesion($usuario)) {
            return ['resultado' => self::RESULTADO_CONTRASENA_ACTUAL_INCORRECTA, 'error' => null, 'usuario' => null];
        }
        $reserva = $this->limitadorIntentos->reservarIntento(self::AMBITO_CAMBIO, (string) $idUsuario, $origen, MAX_INTENTOS_REAUTENTICACION, MAX_INTENTOS_LOGIN_ORIGEN, true);
        if ($reserva === null) {
            $this->auditoriaModel->registrarEventoAuditoria($idUsuario, AuditoriaModel::ACCION_LOGIN_BLOQUEADO, 'usuario', $idUsuario, ['etapa' => 'CAMBIO_CONTRASENA']);
            return ['resultado' => self::RESULTADO_LIMITE_ALCANZADO, 'error' => null, 'usuario' => null];
        }
        $hashActual = $this->usuarioModel->obtenerHashContrasena($idUsuario);
        if (!is_string($hashActual) || $hashActual === '' || !GestorContrasenas::verificar((string) $contrasenaActual, $hashActual)) {
            // La reserva queda como intento fallido.
            $this->auditoriaModel->registrarEventoAuditoria($idUsuario, AuditoriaModel::ACCION_CAMBIO_CONTRASENA_FALLIDO, 'usuario', $idUsuario);
            return ['resultado' => self::RESULTADO_CONTRASENA_ACTUAL_INCORRECTA, 'error' => null, 'usuario' => null];
        }
        $this->limitadorIntentos->liberarReserva($reserva);

        $errorContrasena = PoliticaContrasenas::validarNuevaContrasena($contrasenaNueva, [
            $usuario['correo_electronico_usuario'],
            $usuario['nombres_usuario'],
            $usuario['apellido_paterno_usuario'],
            $usuario['apellido_materno_usuario'],
            $usuario['identificador_institucional_usuario'],
        ]) ?? (GestorContrasenas::verificar((string) $contrasenaNueva, $hashActual) ? self::MENSAJE_MISMA_CONTRASENA : null);
        if ($errorContrasena !== null) {
            return ['resultado' => self::RESULTADO_CONTRASENA_RECHAZADA, 'error' => $errorContrasena, 'usuario' => null];
        }

        $hashNuevo = GestorContrasenas::generarHash((string) $contrasenaNueva);
        $this->conexion->beginTransaction();
        try {
            if (!$this->usuarioModel->restablecerContrasena($idUsuario, $hashNuevo)) {
                $this->conexion->rollBack();
                return ['resultado' => self::RESULTADO_CONTRASENA_ACTUAL_INCORRECTA, 'error' => null, 'usuario' => null];
            }
            $this->tokenCuentaModel->invalidarTokens($idUsuario, TokenCuentaModel::FINALIDAD_RECUPERACION);
            $this->auditoriaModel->registrarEventoAuditoria($idUsuario, AuditoriaModel::ACCION_CONTRASENA_CAMBIADA, 'usuario', $idUsuario);
            $this->conexion->commit();
        } catch (Throwable $excepcion) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $excepcion;
        }
        return ['resultado' => self::RESULTADO_EXITO, 'error' => null, 'usuario' => $this->usuarioModel->obtenerUsuarioPorId($idUsuario)];
    }
}
