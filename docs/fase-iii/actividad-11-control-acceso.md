# Actividad 11 · Middleware y control de acceso

## 1. Amenaza y componente

**Broken Access Control** (OWASP Top 10:2025, A01): alcanzar datos o funciones ajenas invocando la ruta directamente,
cambiando el método o manipulando un identificador. Componentes: `public/index.php` → `Aplicacion::ejecutar()` →
`Enrutador::despachar()` → `AuthMiddleware` (AuthN) → `RoleMiddleware` (AuthZ) → controlador.

## 2. Decisión

- **AuthN y AuthZ separadas.** `AuthMiddleware::verificarAutenticacion()` comprueba la sesión en el servidor
  (identificador regenerado al entrar, inactividad, duración máxima y versión de sesión contra la BD).
  `RoleMiddleware::verificarPermiso()` decide con la matriz `config/permisos.php`. El rol **se lee de la BD**, nunca
  de GET/POST: `obtenerUsuarioActual()` relee la cuenta en cada solicitud.
- **Denegar por defecto, en dos niveles.**
  1. En ejecución: ruta no registrada → 404; método no registrado → 405; permiso desconocido o rol fuera de la
     matriz → 403.
  2. **Nuevo en esta fase**, al registrar la ruta: `Enrutador::agregarRuta()` lanza `LogicException` si el nivel de
     acceso no existe, si una ruta autenticada **no declara permiso** o si el permiso no está en la matriz. La
     aplicación no arranca con una regla olvidada. Antes, `/inicio` y `/codigos-recuperacion` dejaban entrar a
     cualquier sesión, y un nivel mal escrito se habría tratado como público.
- **Ámbito (IDOR/BOLA).** No existe ninguna ruta que reciba el id de la propia cuenta: "mi contraseña" usa siempre
  la cuenta de la sesión. En administración, `ServicioAdministracionUsuarios` vuelve a comprobar, dentro de la
  transacción, quién es el actor, qué cuenta es el objetivo y si está en su ámbito: un ADMINISTRADOR solo cambia
  cuentas USUARIO, nadie se cambia a sí mismo y siempre queda un principal (R-01).
- **Respuestas.** 401 sin sesión (en GET se redirige a `/iniciar-sesion` y se recuerda la ruta interna), 403 sin
  permiso, 404 ruta inexistente, 405 método no admitido, 400 CSRF o campos inesperados.
- **R-11 (hallazgo de Codex).** Con una sesión abierta, el login ya no cambia de cuenta en silencio: no procesa
  credenciales, redirige a `/inicio` y avisa con qué cuenta sigue (`AuthMiddleware::avisarSesionAbierta()`).

## 3. Implementación

| Control | Archivo · método |
|---|---|
| Orden de controles por solicitud | `app/nucleo/Enrutador.php` · `despachar()` |
| Denegar por defecto al registrar | `app/nucleo/Enrutador.php` · `agregarRuta()` |
| Sesión válida (AuthN) | `app/middleware/AuthMiddleware.php` · `obtenerUsuarioActual()`, `verificarAutenticacion()` |
| Permiso por rol (AuthZ) y registro de la denegación | `app/middleware/RoleMiddleware.php` · `verificarPermiso()`, `denegar()` |
| Ámbito en administración | `app/servicios/ServicioAdministracionUsuarios.php` · `bloquearYRevalidarActor()`, `cambiarEstadoCuenta()` |
| Inventario de rutas (E1, E2) | `herramientas/mapa-rutas.php` · usa `Enrutador::listarRutas()` |

## 4. Pruebas (`tests/pruebas-fase3.php`, servidor `php -S`, sin JavaScript)

| ID | Prueba | Esperado | Obtenido |
|---|---|---|---|
| AUTHZ-01 | GET y POST a `/admin/usuarios` sin sesión | Rechazo; nada cambia | GET → 303 a `/iniciar-sesion`; POST → 401; estado de la cuenta sin cambios |
| AUTHZ-02 | USUARIO en `/admin/usuarios` | 403 y registro | 403; +1 `ACCESO_DENEGADO` en la bitácora |
| AUTHZ-03 | Principal y USUARIO en lo permitido | Acceso solo a lo suyo | Principal 200 en cuentas; USUARIO 200 en `/inicio` y `/cuenta/contrasena`, 403 en solicitudes |
| AUTHZ-04 | USUARIO intenta suspender a otra cuenta (`id_usuario` manipulado); agrega `id_usuario` al cambio de contraseña | Sin datos ajenos ni cambios | 403 + `INTENTO_CAMBIO_PRIVILEGIO_DENEGADO`; 400 por campo inesperado; ninguna cuenta ajena cambió |
| AUTHZ-05 | URL sin enlace en el menú (`/admin/bitacora`, `/admin/roles`, detalle, códigos) | Rechazo | 403 en las cuatro |
| AUTHZ-06 | Ruta inexistente, método no registrado, GET a acción POST y registro de rutas sin regla | Denegar por defecto | 404, 405, 405, y `LogicException` en los tres casos de registro |
| R-11 | Con sesión de USUARIO, enviar el login de otra cuenta | No cambia de identidad | 303 a `/inicio`, aviso con la cuenta actual, sin opciones administrativas |

**Mutación:** quitar la regla "ruta autenticada sin permiso" hace fallar AUTHZ-06, y quitar el aviso hace fallar R-11
(ver `evidencia-mutaciones.txt`).

## 5. Entregables

- **E1 Mapa de rutas** y **E2 Matriz de permisos:** [mapa-rutas.md](mapa-rutas.md), generado con
  `php herramientas/mapa-rutas.php` a partir de las reglas que aplica el servidor.
- **E3 Middleware:** archivos de la sección 3 y pruebas de la sección 4.
- **E4 Eventos:** muestra real y anonimizada de la bitácora de la base de pruebas en
  [eventos-muestra.md](eventos-muestra.md). Se guarda el id interno, nunca el correo, la contraseña, la cookie ni el token
  (`RegistroAplicacion::filtrarContexto()` descarta las claves sensibles).
- **E5 Informe:** este documento. **E6 Evidencias:** `docs/evidencia-pruebas.txt` (sin secretos).

## 6. En el servidor (prueba manual)

1. Sin sesión, abrir `http://192.168.20.132/papc/admin/usuarios` → debe llevar a "Iniciar sesión".
2. Con una cuenta ficticia de USUARIO, abrir `/papc/admin/bitacora` y `/papc/admin/roles` → "No tiene permiso" (403).
3. Con esa sesión abierta, volver a `/papc/iniciar-sesion` → regresa a Inicio con el aviso de sesión abierta.
4. Como principal, en Bitácora, comprobar que aparecen las denegaciones sin datos sensibles.

## 7. Límites

- La matriz incluye permisos de módulos futuros (avisos, comentarios) que aún no tienen ruta; el mapa los marca
  "En ruta: No".
- Las rutas públicas de enlace (`/activar-cuenta`, `/restablecer-contrasena`) no exigen sesión por diseño: el control
  es el token de un solo uso.

## 8. Defensa oral

- **AuthN vs AuthZ:** AuthN responde "¿quién es y su sesión sigue siendo válida?" (`AuthMiddleware`); AuthZ, "¿puede
  hacer esta acción sobre este recurso?" (`RoleMiddleware` y las comprobaciones de ámbito en el servicio).
- **Ocultar un botón no protege:** cualquiera puede escribir la URL o enviar el POST con curl. AUTHZ-05 lo prueba
  sin enlaces visibles.
- **Denegar por defecto aquí:** ninguna ruta autenticada existe sin permiso declarado (lo impide `agregarRuta()`), y
  lo que no está en la matriz se rechaza.
- **Si se elimina el middleware:** fallan AUTHZ-01 a AUTHZ-05; la mutación lo demuestra.
- **Identificadores manipulados:** la cuenta propia sale de la sesión, no del formulario; en administración se
  revalida al actor y el ámbito dentro de la transacción.
