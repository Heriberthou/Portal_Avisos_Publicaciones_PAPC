# Muestra de eventos de la bitácora (actividades 11, 12, 14 y 15, entregable E4)

Filas **reales** de la tabla `auditoria` de la base de pruebas desechable, tras ejecutar
`php tests/ejecutar-pruebas.php todas` el 12/12/2026 (103/103). Cuentas ficticias. Se muestran tal como quedaron
guardadas, salvo la huella HMAC, que se recorta. No contienen contraseñas, hashes, tokens ni cookies:
`RegistroAplicacion::filtrarContexto()` descarta cualquier clave con `contrasena`, `token`, `sesion`, `hash`, `clave`,
`password` o `cookie`. El actor es el id interno de la cuenta (no el correo). La IP (`origen`) se guarda en la bitácora
para investigar incidentes; en `intento_acceso` solo hay su huella.

| Fecha | Actor | Acción | Detalle guardado | Prueba |
|---|---|---|---|---|
| 2026-12-12 20:58:34 | 4 | `ACCESO_DENEGADO` | `{"permiso":"ver_codigos_recuperacion","rol":"USUARIO","ruta":"/codigos-recuperacion","origen":"127.0.0.1"}` | AUTHZ-05 |
| 2026-12-12 20:58:34 | 4 | `ACCESO_DENEGADO` | `{"permiso":"revisar_solicitudes","rol":"USUARIO","ruta":"/admin/solicitudes/detalle","origen":"127.0.0.1"}` | AUTHZ-05 |
| 2026-12-12 20:58:34 | 4 | `INTENTO_CAMBIO_PRIVILEGIO_DENEGADO` | `{"permiso":"asignar_rol_administrativo","rol":"USUARIO","ruta":"/admin/roles","origen":"127.0.0.1"}` | AUTHZ-05 |
| 2026-12-12 20:58:34 | 4 | `INTENTO_CAMBIO_PRIVILEGIO_DENEGADO` | `{"permiso":"gestionar_estado_cuenta","rol":"USUARIO","ruta":"/admin/usuarios/estado","origen":"127.0.0.1"}` | AUTHZ-04 |
| 2026-12-12 20:58:36 | 5 | `CSRF_INVALIDO` | `{"ruta":"/cuenta/contrasena","origen":"127.0.0.1"}` | CSRF-02..04 |
| 2026-12-12 20:58:39 | 6 | `CSRF_INVALIDO` | `{"ruta":"/cuenta/contrasena","origen":"127.0.0.1"}` | CSRF-06 |
| 2026-12-12 20:58:46 | 7 | `CONTRASENA_CAMBIADA` | `{"origen":"127.0.0.1"}` | PASS-02 |
| 2026-12-12 20:58:50 | 8 | `CAMBIO_CONTRASENA_FALLIDO` | `{"origen":"127.0.0.1"}` | PASS-07 |
| 2026-12-12 20:58:53 | 8 | `CONTRASENA_CAMBIADA` | `{"origen":"127.0.0.1"}` | PASS-07 |
| 2026-12-12 20:58:58 | — (visitante) | `LOGIN_BLOQUEADO` | `{"huellaCorreo":"ea58c034…","origen":"127.0.0.1"}` | RATE-02/03 |
| 2026-12-12 20:59:00 | — (visitante) | `LOGIN_FALLIDO` | `{"huellaCorreo":"ea58c034…","origen":"desconocido"}` | RATE-05 |

`origen: "desconocido"` corresponde a las pruebas RATE-05 que llaman al servicio directamente desde la consola (sin
solicitud HTTP); en el servidor web siempre es `REMOTE_ADDR`.
