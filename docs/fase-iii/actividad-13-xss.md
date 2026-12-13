# Actividad 13 · Protección contra XSS

## 1. Amenaza y componente

Un valor no confiable (formulario, URL, dato guardado en la BD) que se muestra como HTML o JavaScript puede ejecutar
código en el navegador de otra persona, por ejemplo un administrador que revisa una solicitud. Componentes: todas las
plantillas de `app/views/` (salida), `app/nucleo/Vista.php` (codificación) y `public/js/validacion-formularios.js` (DOM).

## 2. Decisión

- **Codificar al mostrar, según el contexto** (OWASP XSS Prevention Cheat Sheet, regla de codificación de salida):
  `Vista::escapar()` = `htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8')` en cuerpo HTML y en
  atributos **siempre entrecomillados**. Los datos se guardan tal como llegan (la validación de la actividad 9 limita
  formato y longitud, pero no sustituye la codificación).
- **URL:** las rutas internas se arman con `Vista::url()` y se codifican con `Vista::escapar()`; los identificadores
  van como enteros (`(int)`). Las redirecciones solo aceptan rutas internas (`Respuesta::esRutaInternaSegura()`).
- **DOM:** el JavaScript solo usa `textContent`; no hay `innerHTML`, `document.write`, `eval` ni `new Function`.
- **No se admite HTML del usuario** en ningún campo, así que no hace falta un sanitizador.
- **CSP como defensa adicional** (no sustituta): `default-src 'self'; script-src 'self'; style-src 'self';
  object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'`, sin scripts en línea.
- **La cookie de sesión es `HttpOnly`:** aunque ocurriera un XSS, no podría leerla.

## 3. Mapa de entradas y salidas (E1)

| Fuente no confiable | Variable | Dónde se muestra (archivo) | Contexto | Defensa |
|---|---|---|---|---|
| Login: correo escrito | `correo_electronico` → `correoPrevio` | `login.php` | Atributo `value` | `Vista::escapar` |
| Solicitud: nombre, apellidos, identificador, correo | `nombres`, `apellido_*`, `identificador_institucional`, `correo_electronico` | `solicitar-acceso.php` (reflejo con error); `admin/solicitudes.php`, `admin/solicitud-detalle.php` (guardado) | Atributo `value` / cuerpo | `Vista::escapar` |
| Administrador: método de verificación y motivo de rechazo | `metodo_verificacion`, `motivo_rechazo` | `admin/solicitud-detalle.php` (otra sesión, después) | Cuerpo | `Vista::escapar` |
| Búsqueda en la bandeja (URL) | `?busqueda=` | `admin/solicitudes.php` | Atributo `value` | `Vista::escapar` |
| Identificadores de la URL | `?id=` | `admin/solicitud-detalle.php`, formularios ocultos | Atributo / URL | `(int)` |
| Bitácora (BD) | `detalle_auditoria` (JSON) | `admin/bitacora.php` | Cuerpo | `Vista::escapar` por clave y valor |
| Cuenta (BD) | nombre, correo, identificador | `inicio.php`, `admin/usuarios.php`, `admin/roles.php` | Cuerpo | `Vista::escapar` (identificador enmascarado) |
| Mensajes flash y errores | textos del servidor con datos | `parciales/mensajes-flash.php`, errores por campo | Cuerpo | `Vista::escapar` |
| Mensajes de validación en el navegador | textos fijos | `validacion-formularios.js` | DOM | `textContent` |

## 4. Pruebas (`tests/pruebas-fase3.php`; carga inocua `"><script>alert(1)</script><img src=x onerror=alert(2)>`)

| ID | Prueba | Esperado | Obtenido |
|---|---|---|---|
| XSS-01 | Caracteres HTML en el cuerpo de la respuesta | Se ven como texto | No aparece `<script>` ni `<img` activos |
| XSS-02 | Motivo de rechazo guardado y visto luego por el administrador | No se ejecuta | Se guardó tal cual; en el detalle aparece `&lt;script&gt;…` |
| XSS-03 | Parámetro reflejado (correo del login) | Codificado | Codificado |
| XSS-04 | Datos en el DOM | `textContent` | Revisión del JS: sin `innerHTML`, `outerHTML`, `insertAdjacentHTML`, `document.write`, `eval`, `new Function` |
| XSS-05 | Valor en atributo | Codificado y entrecomillado | `value="&quot;&gt;&lt;script&gt;…"` |
| XSS-06 | Revisión de sinks en todas las vistas | Ninguna salida de datos sin codificar | Revisión automática: toda salida con `$datosVista[...]`, superglobales o campos de la BD pasa por `Vista::escapar()` o es un entero |

También siguen las pruebas anteriores P14c (XSS reflejado y SQL por formulario). **Mutación:** quitar
`Vista::escapar()` del motivo en `solicitud-detalle.php` hace fallar XSS-02.

## 5. Correcciones (E3)

No se encontraron salidas sin codificar: el diseño ya pasaba todo por `Vista::escapar()` desde la Fase II. Lo nuevo de
esta actividad es la **regresión automática**: XSS-06 recorre las vistas y falla si alguien agrega una salida de
datos sin codificar, y XSS-04 falla si el JavaScript empieza a usar un sink peligroso.

## 6. En el servidor (prueba manual)

1. En "Iniciar sesión", escribir como correo `"><b>prueba</b>` y enviar → se ve el texto tal cual, sin negritas.
2. Como administrador, rechazar una solicitud ficticia con el motivo `<i>prueba</i>` y abrir su detalle → se ve el
   texto con los signos `<` y `>`, sin cursivas.
3. Ver el código fuente (Ctrl+U): aparece `&lt;i&gt;`.

## 7. Límites

- La CSP prohíbe scripts en línea; si en el futuro se agrega uno, habrá que usar un *nonce* y no relajar la política.
- Si algún día se permite HTML del usuario (avisos con formato), habrá que usar un sanitizador mantenido con una lista
  de etiquetas permitidas; `htmlspecialchars` no sirve para eso.

## 8. Defensa oral

- **Reflejado, almacenado y DOM:** el reflejado vuelve en la misma respuesta (correo del login), el almacenado se
  guarda y aparece después a otra persona (motivo de rechazo), y el DOM ocurre en el navegador cuando el JavaScript
  inserta datos (aquí solo `textContent`).
- **Escapar al recibir no basta:** el mismo dato se usa en HTML, en atributos, en URL o en correos, y cada contexto
  necesita su codificación; por eso se codifica al mostrar.
- **CSP no sustituye corregir el código:** depende del navegador y de que la política no se relaje; la codificación
  evita el problema en su origen.
