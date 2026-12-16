# Actividad 14 · Política moderna de contraseñas

## 1. Amenaza y componente

Contraseñas cortas, comunes o predecibles que se adivinan en pocos intentos, y almacenamiento o truncamiento inseguro.
Componentes: `PoliticaContrasenas` (reglas), `ListaBloqueoContrasenas` y `PatronesContrasena` (lista y patrones),
`GestorContrasenas` (hash) y los tres flujos que crean o cambian contraseña: activar cuenta, restablecer contraseña
y, **nuevo en esta fase**, cambiar la contraseña con la sesión iniciada.

## 2. Política (E1)

| Aspecto | Decisión | Referencia |
|---|---|---|
| Modelo real | **Usuarios: contraseña como único factor. Administradores: contraseña + verificación en dos pasos (TOTP)**, obligatoria para entrar a funciones administrativas | NIST SP 800-63B-4 §3.1.1.2 |
| Mínimo | **15 caracteres para todos.** Para los administradores NIST permitiría 8 por usar dos factores, pero se mantiene 15 para que la contraseña no dependa de que el segundo factor siga activo | §3.1.1.2 |
| Máximo | **128 caracteres** (al menos 64); se rechaza más largo con mensaje, nunca se trunca. Si el servidor usara bcrypt (límite de 72 bytes), se rechaza lo que exceda ese límite | §3.1.1.2 |
| Caracteres | Espacios y Unicode permitidos; cada carácter visible cuenta uno; los invisibles de formato (espacio de ancho cero) no cuentan; NFKC solo para evaluar | §3.1.1.2 |
| Composición | **No** se exigen mayúsculas, números ni símbolos | §3.1.1.2 |
| Lista de bloqueo | Lista local de contraseñas comunes, términos del servicio y la institución, palabras base, más patrones (series, repeticiones, teclado, progresiones) y variantes (relleno, sustituciones como `@`→a, números al final). No se distribuye ninguna lista filtrada privada | §3.1.1.2 |
| Datos personales | Se rechaza la contraseña que contenga el nombre, los apellidos, la parte local del correo o la matrícula | §3.1.1.2 (palabras del contexto) |
| Almacenamiento | `password_hash()` con **Argon2id** (bcrypt si el PHP del servidor no lo trae) y `password_verify()`; rehash automático al entrar | OWASP Password Storage |
| Usabilidad | Pegar y gestores de contraseñas permitidos (`autocomplete`), botón Mostrar/Ocultar, sin caducidad periódica | §3.1.1.2 |
| Mensajes | Claros sin revelar la lista: "al menos 15 caracteres", "muy común o fácil de adivinar…", "use al menos 8 letras o números…" | — |

## 3. Implementación (E2)

| Control | Archivo · método |
|---|---|
| Reglas en el orden de evaluación | `app/nucleo/PoliticaContrasenas.php` · `validarNuevaContrasena()` |
| Lista, variantes y contenido mínimo | `app/nucleo/ListaBloqueoContrasenas.php` · `esContrasenaDebil()`, `tieneContenidoInsuficiente()` |
| Patrones | `app/nucleo/PatronesContrasena.php` · `esPredecible()` |
| Hash, verificación y límite de bytes | `app/nucleo/GestorContrasenas.php` · `generarHash()`, `verificar()`, `obtenerLimiteBytes()` |
| Activar / restablecer | `app/servicios/ServicioCredenciales.php` · `aplicarContrasenaConEnlace()` |
| **Cambiar con sesión (nuevo)** | `app/servicios/ServicioCredenciales.php` · `cambiarContrasena()`; `app/controllers/CuentaController.php`; vista `app/views/cambiar-contrasena.php`; ruta `GET/POST /cuenta/contrasena` |

El cambio con sesión pide la **contraseña actual**, con límite de 5 intentos y retraso progresivo (actividad 15). La
cuenta sale siempre de la sesión, no del formulario. Aplica la misma política, exige que la nueva sea distinta, guarda
solo el hash, cierra las demás sesiones (versión de sesión + 1), renueva la actual, invalida los enlaces de
recuperación pendientes y registra `CONTRASENA_CAMBIADA`.

## 4. Lista de bloqueo de prueba (E3)

`config/contrasenas-comunes.txt` (fuera de `public/`). Criterio: contraseñas de 15 o más caracteres frecuentes en
listas públicas, términos del portal y de la UMAR, y palabras base cortas que se comparan con las variantes. Ejemplos
**ficticios** que se rechazan: `passwordpassword`, `Password12345678`, `P@ssw0rd2024!!!!`, `universidaddelmar2026`,
`hola!!!!!!!!!!!`, `1234567891011121314`, `1qaz2wsx3edc4rf`. La comparación es con la contraseña **completa**: una
frase que contenga "password" en medio sigue siendo válida.

## 5. Matriz de pruebas (E4)

| ID | Prueba | Esperado | Obtenido |
|---|---|---|---|
| PASS-01 | `corta123` | Rechazo con mensaje claro | 422 "al menos 15 caracteres" |
| PASS-02 | Frase de 128 caracteres, sin bloquear | Se acepta | 303 y entra con ella |
| PASS-03 | `Password12345678` | Rechazo por lista | 422 "muy común o fácil de adivinar" |
| PASS-04 | Frase con espacios | Se acepta | Aceptada (la misma de PASS-02) |
| PASS-05 | 135 caracteres; luego entrar con 127 de los 128 | Rechazo sin truncar | 422 "no puede tener más de 128"; con 127 caracteres → 401 (no hay truncamiento) |
| PASS-06 | Pegar y autocompletar | Permitido | `autocomplete="current-password"`/`"new-password"`/`"username"`; sin `onpaste` |
| PASS-07 | Cambio con sesión en dos navegadores | Política aplicada, solo hash, otras sesiones cerradas | Actual incorrecta → 422; igual a la actual → 422; correcta → 303. Hash Argon2id, la sesión actual sigue y la otra se cierra, la anterior ya no sirve y la nueva sí |

Además: **U07 y U07b** (contraseñas predecibles rechazadas y 13 frases de control aceptadas, incluidas en griego y chino),
**H04 y H08** (activación y restablecimiento por HTTP) y **R10** (las cuentas del registro anterior deben crear una
contraseña nueva). Reproducción completa antes y después: `docs/evidencia-politica-contrasenas.txt`.

## 6. Justificación (E5)

Se siguió NIST SP 800-63B-4 §3.1.1.2 en lo que la sección pide: longitud mínima según el modelo, máximo de al menos
64, sin reglas de composición, lista de valores comunes, esperados o comprometidos, Unicode, y pegar y gestores
permitidos. Lo que va **más allá** y es decisión del proyecto: el contenido mínimo de 8 letras o dígitos sin contar el
relleno, y los patrones y variantes, que surgieron de una reproducción real en la que el relleno con signos completaba
la longitud. No se consulta un corpus completo de contraseñas filtradas (como Have I Been Pwned) para no enviar datos
a un servicio externo; es una limitación documentada.

## 7. En el servidor (prueba manual)

1. Iniciar sesión con una cuenta ficticia → "Cambiar mi contraseña".
2. Probar `corta123`, `Password12345678` y una de 129 caracteres → tres mensajes de rechazo.
3. Probar una frase larga con espacios → se guarda. En phpMyAdmin, la columna `hash_contrasena_usuario` empieza con
   `$argon2id$` y no contiene la frase (no se captura el hash completo en la evidencia).

## 8. Defensa oral

- **¿Contraseña única o MFA?** Usuarios: contraseña como único factor (mínimo 15). Administradores: contraseña más
  TOTP; se demuestra iniciando sesión como principal, que pide el código de 6 dígitos.
- **Por qué la composición no garantiza fortaleza:** `Password1!` cumple "mayúscula, número y símbolo" y está entre
  las más usadas; la longitud y la lista de bloqueo son las que cuentan.
- **Si se truncara:** dos contraseñas distintas que comparten el principio servirían igual, y el usuario creería
  tener una más larga de la que realmente protege. PASS-05 lo comprueba.
- **Por qué permitir pegar:** los gestores generan y pegan contraseñas largas y únicas; bloquearlo empuja a usar
  contraseñas cortas y repetidas.
