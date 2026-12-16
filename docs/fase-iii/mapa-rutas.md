# Mapa de rutas y matriz de permisos (actividad 11, E1 y E2)

Generado el 12/12/2026 con `php herramientas/mapa-rutas.php` a partir de `config/rutas.php` y `config/permisos.php`.
Para regenerarlo en el servidor: `C:\xampp\php\php.exe herramientas\mapa-rutas.php`.

## E1. Mapa de rutas

Generado con `php herramientas/mapa-rutas.php`. Toda ruta POST exige además token CSRF.

| Método | Ruta | Controlador::método | Sesión | Permiso | Roles permitidos |
|---|---|---|---|---|---|
| GET | `/` | PortalController::irAlInicio | No (pública) | — | Cualquiera |
| GET | `/ayuda` | PortalController::mostrarAyuda | No (pública) | — | Cualquiera |
| GET | `/aviso-privacidad` | PortalController::mostrarAvisoPrivacidad | No (pública) | — | Cualquiera |
| GET | `/iniciar-sesion` | AuthController::mostrarFormularioLogin | No (solo sin sesión) | `iniciar_sesion` | INVITADO |
| POST | `/iniciar-sesion` | AuthController::procesarLogin | No (solo sin sesión) | `iniciar_sesion` | INVITADO |
| POST | `/cerrar-sesion` | AuthController::cerrarSesion | Sí | `cerrar_sesion` | USUARIO, ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| GET | `/inicio` | AuthController::mostrarInicio | Sí | `ver_inicio` | USUARIO, ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| GET | `/verificar-segundo-factor` | SegundoFactorController::mostrarVerificacion | No (solo sin sesión) | — | Solo visitantes sin sesión |
| POST | `/verificar-segundo-factor` | SegundoFactorController::procesarVerificacion | No (solo sin sesión) | — | Solo visitantes sin sesión |
| GET | `/configurar-segundo-factor` | SegundoFactorController::mostrarConfiguracion | No (solo sin sesión) | — | Solo visitantes sin sesión |
| POST | `/configurar-segundo-factor` | SegundoFactorController::procesarConfiguracion | No (solo sin sesión) | — | Solo visitantes sin sesión |
| POST | `/configurar-segundo-factor/enlace` | SegundoFactorController::solicitarEnlace | No (solo sin sesión) | — | Solo visitantes sin sesión |
| GET | `/codigos-recuperacion` | SegundoFactorController::mostrarCodigosRecuperacion | Sí | `ver_codigos_recuperacion` | ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| GET | `/registro` | SolicitudAccesoController::redirigirRegistroAnterior | No (pública) | — | Cualquiera |
| GET | `/solicitar-acceso` | SolicitudAccesoController::mostrarFormulario | No (solo sin sesión) | `solicitar_acceso` | INVITADO |
| POST | `/solicitar-acceso` | SolicitudAccesoController::procesarSolicitud | No (solo sin sesión) | `solicitar_acceso` | INVITADO |
| GET | `/solicitud-recibida` | SolicitudAccesoController::mostrarSolicitudRecibida | No (pública) | — | Cualquiera |
| GET | `/verificar-solicitud` | SolicitudAccesoController::mostrarVerificacion | No (pública) | — | Cualquiera |
| POST | `/verificar-solicitud` | SolicitudAccesoController::procesarVerificacion | No (pública) | — | Cualquiera |
| GET | `/reenviar-verificacion` | SolicitudAccesoController::mostrarReenvio | No (solo sin sesión) | `solicitar_acceso` | INVITADO |
| POST | `/reenviar-verificacion` | SolicitudAccesoController::procesarReenvio | No (solo sin sesión) | `solicitar_acceso` | INVITADO |
| GET | `/activar-cuenta` | ActivacionController::mostrarActivacion | No (pública) | — | Cualquiera |
| POST | `/activar-cuenta` | ActivacionController::procesarActivacion | No (pública) | — | Cualquiera |
| GET | `/recuperar-contrasena` | RecuperacionController::mostrarRecuperacion | No (solo sin sesión) | — | Solo visitantes sin sesión |
| POST | `/recuperar-contrasena` | RecuperacionController::procesarRecuperacion | No (solo sin sesión) | — | Solo visitantes sin sesión |
| GET | `/restablecer-contrasena` | RecuperacionController::mostrarRestablecimiento | No (pública) | — | Cualquiera |
| POST | `/restablecer-contrasena` | RecuperacionController::procesarRestablecimiento | No (pública) | — | Cualquiera |
| GET | `/cuenta/contrasena` | CuentaController::mostrarCambioContrasena | Sí | `cambiar_contrasena_propia` | USUARIO, ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| POST | `/cuenta/contrasena` | CuentaController::procesarCambioContrasena | Sí | `cambiar_contrasena_propia` | USUARIO, ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| GET | `/admin/solicitudes` | AdministracionSolicitudesController::listarSolicitudes | Sí | `revisar_solicitudes` | ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| GET | `/admin/solicitudes/detalle` | AdministracionSolicitudesController::mostrarDetalle | Sí | `revisar_solicitudes` | ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| POST | `/admin/solicitudes/aprobar` | AdministracionSolicitudesController::aprobarSolicitud | Sí | `resolver_solicitud` | ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| POST | `/admin/solicitudes/rechazar` | AdministracionSolicitudesController::rechazarSolicitud | Sí | `resolver_solicitud` | ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| POST | `/admin/solicitudes/reenviar-invitacion` | AdministracionSolicitudesController::reenviarInvitacion | Sí | `resolver_solicitud` | ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| GET | `/admin/usuarios` | AdminUsuarioController::listarUsuarios | Sí | `administrar_cuentas` | ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| POST | `/admin/usuarios/estado` | AdminUsuarioController::cambiarEstado | Sí | `gestionar_estado_cuenta` | ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| POST | `/admin/usuarios/verificacion` | AdminUsuarioController::resolverVerificacion | Sí | `verificar_clasificacion` | ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| GET | `/admin/bitacora` | AdminUsuarioController::mostrarBitacora | Sí | `consultar_bitacora` | ADMINISTRADOR, ADMINISTRADOR_PRINCIPAL |
| GET | `/admin/roles` | AdminUsuarioController::listarRoles | Sí | `asignar_rol_administrativo` | ADMINISTRADOR_PRINCIPAL |
| POST | `/admin/roles/cambiar` | AdminUsuarioController::cambiarRol | Sí | `asignar_rol_administrativo` | ADMINISTRADOR_PRINCIPAL |
| POST | `/admin/roles/restablecer-segundo-factor` | AdminUsuarioController::restablecerSegundoFactor | Sí | `asignar_rol_administrativo` | ADMINISTRADOR_PRINCIPAL |

## E2. Matriz de permisos (rol × permiso)

Lo que no aparece marcado se deniega (denegación por defecto). "En ruta" indica si alguna ruta actual usa el permiso;
los demás están reservados para módulos futuros del portal.

| Permiso | INVITADO | USUARIO | ADMINISTRADOR | ADMINISTRADOR_PRINCIPAL | En ruta |
|---|---|---|---|---|---|
| `leer_publicaciones` | Sí | Sí | Sí | Sí | No |
| `buscar_publicaciones` | Sí | Sí | Sí | Sí | No |
| `solicitar_acceso` | Sí | — | — | — | Sí |
| `iniciar_sesion` | Sí | — | — | — | Sí |
| `cerrar_sesion` | — | Sí | Sí | Sí | Sí |
| `ver_inicio` | — | Sí | Sí | Sí | Sí |
| `cambiar_contrasena_propia` | — | Sí | Sí | Sí | Sí |
| `administrar_perfil_propio` | — | Sí | Sí | Sí | No |
| `gestionar_comentario_propio` | — | Sí | Sí | Sí | No |
| `gestionar_favorito_propio` | — | Sí | Sí | Sí | No |
| `enviar_propuesta` | — | Sí | Sí | Sí | No |
| `consultar_propuesta_propia` | — | Sí | Sí | Sí | No |
| `gestionar_aviso_oficial` | — | — | Sí | Sí | No |
| `resolver_propuesta` | — | — | Sí | Sí | No |
| `moderar_comentario` | — | — | Sí | Sí | No |
| `administrar_cuentas` | — | — | Sí | Sí | Sí |
| `revisar_solicitudes` | — | — | Sí | Sí | Sí |
| `resolver_solicitud` | — | — | Sí | Sí | Sí |
| `gestionar_estado_cuenta` | — | — | Sí | Sí | Sí |
| `verificar_clasificacion` | — | — | Sí | Sí | Sí |
| `consultar_bitacora` | — | — | Sí | Sí | Sí |
| `ver_codigos_recuperacion` | — | — | Sí | Sí | Sí |
| `asignar_rol_administrativo` | — | — | — | Sí | Sí |
