# Actividad 12 · Protección contra CSRF

## 1. Amenaza y componente

Una página ajena hace que el navegador de alguien con sesión abierta envíe un POST al portal (cambiar contraseña,
aprobar una solicitud, suspender una cuenta); el navegador adjunta la cookie y el servidor creería que fue esa
persona. Componente: `Enrutador::despachar()` (validación central) y `ProtectorCsrf` (generación y comparación).

## 2. Decisión

- **Token sincronizado por sesión** (OWASP CSRF Prevention Cheat Sheet, "Synchronizer Token Pattern"):
  `bin2hex(random_bytes(32))` = 256 bits, guardado en `$_SESSION`, nunca en la URL ni en una cookie legible.
- **Validación central y antes de la acción:** `Enrutador::despachar()` exige el token en **toda** solicitud POST,
  después de la autorización y antes de llamar al controlador. Ningún controlador puede olvidarlo.
- **Comparación de tiempo constante** con `hash_equals()`. Se rechaza ausente, vacío, de otro tipo, alterado o de
  otra sesión (400, se registra `CSRF_INVALIDO` sin el valor).
- **Renovación:** al iniciar sesión `GestorSesion::crearSesion()` regenera el id y vacía `$_SESSION` (token nuevo);
  al cerrarla, `destruirSesion()` lo elimina.
- **AJAX (nuevo):** también se acepta el encabezado `X-CSRF-Token` (`ProtectorCsrf::obtenerTokenRecibido()`); hoy el
  portal no usa fetch, pero queda listo y probado (CSRF-06). Un sitio ajeno no puede añadir encabezados propios a una
  petición entre sitios sin un permiso CORS que este portal no concede.
- **GET no cambia estado:** todas las acciones son POST; los GET con token de enlace (`/activar-cuenta?token=`) solo
  guardan el token en la sesión y redirigen a la URL limpia, sin tocar la BD.
- **Defensas complementarias:** cookie `HttpOnly` y `SameSite=Lax`; CSP con `form-action 'self'` (el navegador no
  envía formularios del portal a otros sitios) y `frame-ancestors 'none'` (sin clickjacking); re-autenticación con
  contraseña para cambiar roles y estados de cuenta.
- **Por qué no se comprueba `Origin`/`Referer`:** el portal envía `Referrer-Policy: no-referrer` para que los enlaces
  con token no se filtren; con esa política los navegadores mandan `Origin: null` incluso en envíos legítimos del
  propio sitio. Comprobarlo rechazaría a usuarios reales; el token es el control principal.

## 3. Implementación

| Paso | Archivo · método |
|---|---|
| Generación y almacenamiento | `app/nucleo/ProtectorCsrf.php` · `generarTokenCsrf()` |
| Inclusión en cada formulario | `app/nucleo/Vista.php` · `campoTokenCsrf()` (campo oculto `token_csrf`) |
| Lectura (campo o encabezado) | `app/nucleo/ProtectorCsrf.php` · `obtenerTokenRecibido()` |
| Validación antes de la acción | `app/nucleo/Enrutador.php` · `despachar()` → `ProtectorCsrf::validarTokenCsrf()` |
| Renovación en login/logout | `app/nucleo/GestorSesion.php` · `crearSesion()`, `destruirSesion()` |
| Cookie | `app/nucleo/GestorSesion.php` · `iniciarSesionPhp()` (HttpOnly, SameSite=Lax, Secure en producción) |

## 4. Matriz de formularios (E1)

Todos son POST y todos exigen el token (la validación es central, no por formulario).

| Formulario | Endpoint | ¿Sesión? | Token |
|---|---|---|---|
| Iniciar sesión / cerrar sesión | `/iniciar-sesion`, `/cerrar-sesion` | No / Sí | Sí |
| Verificación en dos pasos (código, configurar, pedir enlace) | `/verificar-segundo-factor`, `/configurar-segundo-factor`, `/configurar-segundo-factor/enlace` | Pendiente | Sí |
| Solicitar acceso, reenviar verificación, confirmar correo | `/solicitar-acceso`, `/reenviar-verificacion`, `/verificar-solicitud` | No | Sí |
| Activar cuenta, recuperar y restablecer contraseña | `/activar-cuenta`, `/recuperar-contrasena`, `/restablecer-contrasena` | No | Sí |
| Cambiar mi contraseña | `/cuenta/contrasena` | Sí | Sí |
| Aprobar, rechazar, reenviar invitación | `/admin/solicitudes/aprobar`, `/rechazar`, `/reenviar-invitacion` | Sí (admin) | Sí |
| Estado de cuenta, verificación de profesor | `/admin/usuarios/estado`, `/admin/usuarios/verificacion` | Sí (admin) | Sí + contraseña |
| Cambiar rol, restablecer verificación en dos pasos | `/admin/roles/cambiar`, `/admin/roles/restablecer-segundo-factor` | Sí (principal) | Sí + contraseña |

## 5. Pruebas (`tests/pruebas-fase3.php`)

| ID | Prueba (sobre "Cambiar mi contraseña") | Esperado | Obtenido |
|---|---|---|---|
| CSRF-01 | POST con el token de la sesión | Se procesa | 303 a `/inicio`; el hash cambió |
| CSRF-02 | POST sin token | Rechazo, sin cambios | 400; hash igual |
| CSRF-03 | Token alterado (último carácter) | Rechazo | 400; hash igual |
| CSRF-04 | Token de otra sesión válida | Rechazo | 400; hash igual |
| CSRF-05 | GET con los mismos campos en la URL | No modifica | 200 (solo el formulario); hash igual |
| CSRF-06 | Encabezado `X-CSRF-Token` incorrecto / correcto, sin campo | Valida el encabezado | 400 / 303 |
| CSRF-07 | Atributos de la cookie de sesión | Revisados | `HttpOnly`, `SameSite=Lax`; sin `Secure` por HTTP (desarrollo) |

**Mutación:** quitar la validación central hace fallar CSRF-01..05; ignorar el encabezado hace fallar CSRF-06.

## 6. En el servidor (prueba manual, sin mostrar el token)

1. Iniciar sesión con una cuenta ficticia y abrir "Cambiar mi contraseña".
2. Con las herramientas del navegador (F12 → Elementos), borrar el valor del campo oculto `token_csrf` y enviar →
   "La solicitud no es válida" (400). En phpMyAdmin, el hash de esa cuenta no cambió.
3. Cambiar un carácter del token y enviar → mismo resultado.
4. Recargar la página (token correcto) y enviar → se guarda.

## 7. Límites

- **HTTPS no está configurado en el laboratorio:** la cookie no lleva `Secure` y el token viaja sin cifrar; en
  producción el código usa `__Host-`/`__Secure-` y `Secure` automáticamente (`APP_ENTORNO=produccion`).
- Un XSS en el propio sitio podría leer el token del formulario; por eso la actividad 13 es complementaria.
- `SameSite=Lax` es complemento, no sustituto: permite navegaciones GET de nivel superior, y por eso ningún GET
  cambia datos.

## 8. Defensa oral

- **Condición para CSRF:** sesión basada en cookie que el navegador adjunta sola, más una acción que cambia estado
  sin un secreto que el sitio atacante no pueda conocer.
- **Por qué en el servidor:** un token generado o revisado en JavaScript lo puede imitar o saltar el atacante; solo
  el servidor conoce el valor de la sesión.
- **Si se elimina el token:** cualquier página podría cambiar la contraseña de quien la visite con sesión abierta
  (la mutación M2 lo demuestra en las pruebas).
- **Por qué no en la URL:** quedaría en el historial, en las bitácoras del servidor y en el encabezado Referer.
