# Actividad 15 · Protección contra fuerza bruta y automatización

## 1. Amenaza y componente

- **Fuerza bruta:** muchas contraseñas contra una cuenta.
- **Password spraying:** pocas contraseñas comunes contra muchas cuentas.
- **Credential stuffing:** pares correo/contraseña filtrados de otros servicios.

Endpoints sensibles: inicio de sesión, verificación en dos pasos, confirmación con contraseña en administración y
cambio de contraseña (comprueban un secreto); solicitar acceso, reenviar verificación, recuperar contraseña y pedir
un enlace de configuración (envían correos). Componente: `LimitadorIntentos` + `IntentoAccesoModel` (tabla
`intento_acceso` en MariaDB).

## 2. Política (E1)

| Parámetro | Valor | Dónde |
|---|---|---|
| Ventana deslizante | 15 min (`VENTANA_INTENTOS_SEGUNDOS = 900`) | `config/aplicacion.php` |
| Umbral por cuenta (login) | 5 fallos (`MAX_INTENTOS_LOGIN`) | ídem |
| Umbral por origen (IP) | 20 fallos (`MAX_INTENTOS_LOGIN_ORIGEN`), complementario | ídem |
| Verificación en dos pasos / confirmación / cambio | 5 fallos por cuenta | `MAX_INTENTOS_SEGUNDO_FACTOR`, `MAX_INTENTOS_REAUTENTICACION` |
| Formularios que envían correo | 3 por correo y 30 por IP | `MAX_ENVIOS_FORMULARIO_*` |
| **Retraso progresivo (nuevo)** | Desde el último intento: 1.º y 2.º sin espera; 3.º, 2 s; 4.º, 4 s; 5.º, 8 s; después, 16 s (`RETRASOS_PROGRESIVOS_SEGUNDOS`) | ídem |
| Bloqueo temporal | Al llegar al umbral, hasta que el intento más antiguo sale de la ventana (como máximo 15 min). **Nunca permanente**: la cuenta no se suspende | `LimitadorIntentos::reservarIntento()` |
| Respuesta | **429** con `Retry-After` en segundos; el mensaje dice cuántos segundos esperar o, si es un bloqueo, ofrece "¿Olvidó su contraseña?" | `AuthController::vistaLimite()` |
| Recuperación | Automática al vencer la ventana; un acceso correcto retira solo su propio intento (R-06) | — |
| Retención de registros | 24 h (`RETENCION_INTENTOS_SEGUNDOS`), luego se purgan | — |

## 3. Implementación (E2)

| Paso | Archivo · método |
|---|---|
| Registro **antes** de comprobar (reserva atómica, R-06) | `app/servicios/LimitadorIntentos.php` · `reservarIntento()` → `IntentoAccesoModel::reservarIntento()` |
| Conteo por cuenta y por origen en la ventana | `IntentoAccesoModel::contarIntentosPorCorreo()`, `contarIntentosPorOrigen()` |
| **Retraso progresivo** (solo comprobaciones de secretos y solo por cuenta) | `LimitadorIntentos::reservarIntento(..., conRetraso: true)`, `calcularRetraso()`; `IntentoAccesoModel::resumirIntentosPorCorreo()` |
| `Retry-After` | `Respuesta::conReintentoEn()`; `AuthController::vistaLimite()`, `CuentaController` |
| Éxito: retira solo su reserva | `LimitadorIntentos::liberarReserva()` |
| Origen fiable | `Solicitud::obtenerOrigen()` usa solo `REMOTE_ADDR`; **nunca** `X-Forwarded-For` |

Decisiones:
- **Qué se guarda:** solo huellas HMAC-SHA256 (con `CLAVE_HUELLAS`) del correo y de la IP, y la fecha. **Nunca** la
  contraseña, su hash, tokens ni cookies.
- **Respuesta neutral:** se cuenta igual exista o no el correo, y la respuesta no revela si la cuenta existe.
- **Por cuenta y por IP:** por cuenta, contra la fuerza bruta aunque cambie la IP; por IP, contra el spraying. El
  retraso progresivo es **solo por cuenta**, para no castigar a todo un laboratorio que comparte red.
- **Sin `sleep()`:** el retraso no deja hilos del servidor esperando (eso sería una denegación de servicio
  autoinfligida). Se responde de inmediato con 429 y `Retry-After`, y no se comprueba la contraseña.
- **Varias instancias:** los contadores y las fechas viven en MariaDB (`NOW()` del servidor de BD), compartidos por
  todos los procesos PHP.

## 4. Pruebas (E4)

| ID | Prueba | Esperado | Obtenido |
|---|---|---|---|
| RATE-01 | 2 fallos seguidos | Registrados, respuesta controlada | 401 y 401; 2 filas en `intento_acceso` |
| RATE-02 | 3.er intento inmediato, con la contraseña **correcta** | Retraso | 429, `Retry-After` de 1–2 s; no se comprueba y no cuenta como otro fallo |
| RATE-03 | Tras 5 fallos (respetando los retrasos), intento con la contraseña correcta | Bloqueo sin verificar | 429, `Retry-After` > 60 s, ofrece recuperar; la cuenta sigue ACTIVA |
| RATE-04 | Al vencer la ventana | Recuperación | 303: entra normalmente |
| RATE-05 | 5 fallos desde 5 IP distintas y una 6.ª IP con la contraseña correcta | Sigue el límite por cuenta | `LIMITE_ALCANZADO` |
| RATE-06 | 20 fallos de una misma IP en 20 cuentas distintas | Control por IP sin bloquear al resto | Esa IP queda limitada; otra IP del laboratorio no |
| RATE-07 | Revisión de `auditoria`, `storage/logs/app.log` e `intento_acceso` | Sin secretos | Ninguna contraseña ni hash; `intento_acceso` solo tiene id, dos huellas y fecha |
| RATE-08 | Dos instancias (conexiones independientes) alternando intentos | No se evade | La segunda instancia ve el límite alcanzado |

Además, R06 y R06b: las peticiones simultáneas no superan el máximo y un éxito no borra los intentos ajenos.
**Mutación:** desactivar el retraso hace fallar RATE-02.

## 5. Auditoría (E5): hallazgos, falsos positivos y mitigaciones

- **Hallazgo previo corregido (R-06):** un acceso correcto borraba todos los intentos de la cuenta, incluidos los de
  otras peticiones en curso. Ahora retira solo el suyo.
- **Falsos positivos posibles:**
  - Una persona que se equivoca varias veces espera unos segundos o, tras 5 fallos, hasta 15 min.
  - Un atacante puede provocar esa espera a una cuenta ajena; está acotada (nunca permanente) y se puede usar
    "¿Olvidó su contraseña?".
  - Una IP compartida (NAT) con más de 20 fallos en 15 min queda limitada; en el laboratorio cada equipo tiene su
    propia IP de la red local.
- **Mitigaciones pendientes:** no hay CAPTCHA ni detección de credenciales filtradas (requerirían servicios externos).

## 6. En el servidor (prueba manual con cuenta ficticia)

1. Escribir mal la contraseña 2 veces seguidas → "No fue posible iniciar sesión…" (401).
2. Inmediatamente, una 3.ª vez → "Por seguridad, espere 2 segundos…" (429). En F12 → Red, la respuesta trae
   `Retry-After`.
3. Esperar lo indicado y completar 5 fallos → "espere unos minutos… ¿Olvidó su contraseña?", aun con la contraseña
   correcta.
4. En phpMyAdmin, `intento_acceso` solo muestra huellas y fechas. Pasados 15 minutos, la cuenta vuelve a entrar.

## 7. Defensa oral

- **Solo por IP es insuficiente:** el atacante cambia de IP (proxies, redes móviles); el límite por cuenta lo
  detiene igual (RATE-05).
- **Si el contador se reiniciara en cada solicitud:** el límite nunca se alcanzaría. Aquí cada intento queda
  registrado antes de comprobarse y solo se retira el propio en caso de éxito.
- **No se bloquea permanentemente:** el bloqueo dura lo que tarda en vencer la ventana; la cuenta nunca cambia de
  estado por intentos fallidos.
- **Dos instancias:** comparten la tabla y el reloj de MariaDB, así que cambiar de instancia no evade el límite
  (RATE-08).
