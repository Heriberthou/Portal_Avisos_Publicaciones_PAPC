<?php

declare(strict_types=1);

/**
 * Opciones de la propia cuenta con la sesión iniciada.
 *
 * Cambio de contraseña (Fase III, actividad 14, prueba PASS-07):
 *  - La cuenta es SIEMPRE la de la sesión; el formulario no envía ningún
 *    identificador de usuario que pueda manipularse (IDOR, actividad 11).
 *  - Pide la contraseña actual, aplica la misma política que la activación
 *    y el restablecimiento, y limita los intentos.
 *  - Al guardar se cierran las demás sesiones de la cuenta; esta se renueva
 *    con un identificador nuevo para que siga abierta.
 *  - Las contraseñas no se recortan: los espacios cuentan (NIST permite espacios).
 */
final class CuentaController
{
    use ControlFormulario;

    /** Campos aceptados en el formulario (lista blanca). */
    private const CAMPOS_CAMBIO_CONTRASENA = ['token_csrf', 'contrasena_actual', 'contrasena'];

    /**
     * @param ServicioCredenciales $servicioCredenciales Cambio de contraseña.
     * @param GestorSesion $gestorSesion Mensajes y renovación de la sesión.
     * @param AuditoriaModel $auditoriaModel Campos inesperados.
     */
    public function __construct(
        private readonly ServicioCredenciales $servicioCredenciales,
        private readonly GestorSesion $gestorSesion,
        private readonly AuditoriaModel $auditoriaModel
    ) {
    }

    /**
     * GET /cuenta/contrasena
     *
     * @param array<string, mixed>|null $usuarioActual Usuario autenticado.
     * @param array<mixed> $datosFormulario No se usan.
     * @return Respuesta Formulario.
     */
    public function mostrarCambioContrasena(?array $usuarioActual, array $datosFormulario): Respuesta
    {
        return $this->vistaCambio($usuarioActual, []);
    }

    /**
     * POST /cuenta/contrasena
     *
     * @param array<string, mixed>|null $usuarioActual Usuario autenticado.
     * @param array<mixed> $datosFormulario Contraseña actual y nueva.
     * @return Respuesta Redirección a /inicio o el formulario con errores.
     */
    public function procesarCambioContrasena(?array $usuarioActual, array $datosFormulario): Respuesta
    {
        $this->exigirCamposPermitidos($datosFormulario, self::CAMPOS_CAMBIO_CONTRASENA, 'cambiar-contrasena', $this->auditoriaModel);
        $resultado = $this->servicioCredenciales->cambiarContrasena(
            (int) $usuarioActual['id_usuario'],
            ValidadorEntrada::obtenerTexto($datosFormulario, 'contrasena_actual', false),
            ValidadorEntrada::obtenerTexto($datosFormulario, 'contrasena', false),
            Solicitud::obtenerOrigen()
        );

        return match ($resultado['resultado']) {
            ServicioCredenciales::RESULTADO_EXITO => $this->confirmarCambio((array) $resultado['usuario']),
            ServicioCredenciales::RESULTADO_CONTRASENA_RECHAZADA => $this->vistaCambio($usuarioActual, ['contrasena' => (string) $resultado['error']], 422),
            ServicioCredenciales::RESULTADO_LIMITE_ALCANZADO => $this->vistaCambio($usuarioActual, ['contrasena_actual' => 'Por seguridad, espere unos momentos antes de volver a intentarlo.'], 429)
                ->conReintentoEn($this->servicioCredenciales->segundosParaReintentar()),
            default => $this->vistaCambio($usuarioActual, ['contrasena_actual' => 'La contraseña actual no es correcta.'], 422),
        };
    }

    /**
     * Renueva la sesión actual (la versión de sesión cambió) y avisa.
     *
     * @param array<string, mixed> $usuario Cuenta con los datos nuevos.
     * @return Respuesta Redirección a /inicio.
     */
    private function confirmarCambio(array $usuario): Respuesta
    {
        // Si la sesión ya era administrativa, el segundo factor se superó al entrar.
        $this->gestorSesion->crearSesion($usuario, in_array($usuario['rol_usuario'], UsuarioModel::ROLES_CON_SEGUNDO_FACTOR, true));
        return $this->redirigirConMensaje('/inicio', 'exito', 'Su contraseña se cambió correctamente. Se cerraron sus sesiones abiertas en otros dispositivos.');
    }

    /**
     * @param array<string, mixed>|null $usuarioActual Usuario autenticado.
     * @param array<string, string> $errores Errores por campo.
     * @param int $codigoEstado Código HTTP.
     * @return Respuesta Formulario.
     */
    private function vistaCambio(?array $usuarioActual, array $errores, int $codigoEstado = 200): Respuesta
    {
        return Respuesta::vista('cambiar-contrasena', [
            'tituloPagina' => 'Cambiar mi contraseña',
            'correoCuenta' => (string) ($usuarioActual['correo_electronico_usuario'] ?? ''),
            'errores'      => $errores,
        ], $codigoEstado);
    }
}
