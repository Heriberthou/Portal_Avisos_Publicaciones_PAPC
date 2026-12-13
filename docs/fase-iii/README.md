# Fase III · Fortalecimiento de seguridad (actividades 11 a 15)

Equipo 7 · Portal de Avisos y Publicaciones de la Comunidad (PAPC) · Universidad del Mar, campus Puerto Escondido.

Este directorio es la entrega de la Fase III. Cada informe sigue el ciclo del documento del docente: amenaza y
componente, decisión, implementación (archivo y método), pruebas con resultado esperado y obtenido, entregables,
límites y respuestas para la defensa oral. **No contienen contraseñas, hashes, tokens, cookies ni identificadores de
sesión.**

| Actividad | Informe | Pruebas automáticas (mismo identificador que el documento) |
|---|---|---|
| 11. Middleware y control de acceso | [actividad-11-control-acceso.md](actividad-11-control-acceso.md) | AUTHZ-01 a AUTHZ-06, R-11 |
| 12. Protección contra CSRF | [actividad-12-csrf.md](actividad-12-csrf.md) | CSRF-01 a CSRF-07 |
| 13. Protección contra XSS | [actividad-13-xss.md](actividad-13-xss.md) | XSS-01 a XSS-06 |
| 14. Política moderna de contraseñas | [actividad-14-contrasenas.md](actividad-14-contrasenas.md) | PASS-01 a PASS-07, U07, U07b, R10 |
| 15. Fuerza bruta y automatización | [actividad-15-fuerza-bruta.md](actividad-15-fuerza-bruta.md) | RATE-01 a RATE-08, R06, R06b |

## Cómo reproducir las pruebas

Las pruebas AUTHZ, CSRF, XSS, PASS y RATE están en `tests/pruebas-fase3.php` y se ejecutan con la suite HTTP:
levantan el servidor real (`php -S`, DocumentRoot = `public/`) y envían las solicitudes **sin JavaScript**, igual
que haría alguien que no usa el formulario. Usan una base de datos **desechable** y cuentas ficticias:

```
php tests/ejecutar-pruebas.php todas
```

Variables: `PAPC_PRUEBAS_DB_PUERTO` (por omisión 3306), `PAPC_PRUEBAS_DB_USUARIO` (root), `PAPC_PRUEBAS_PUERTO_HTTP`.
Necesitan una cuenta de MariaDB que pueda crear bases; **no se ejecutan contra la base `equipo_7` del servidor**.
Resultado de la última ejecución: `docs/evidencia-pruebas.txt`. Mutaciones (defectos reintroducidos a propósito para
comprobar que las pruebas los detectan): `docs/fase-iii/evidencia-mutaciones.txt`.

## Práctica en el servidor del laboratorio

El servidor compartido no permite crear bases de prueba. Allí se hacen las comprobaciones manuales de cada informe
(sección "En el servidor"), con cuentas ficticias autorizadas y sin capturar secretos. Antes de desplegar:
respaldar `equipo_7` (phpMyAdmin → Exportar), `git pull` en `C:\xampp\htdocs\papc` y abrir el portal.
**Esta fase no requiere migraciones.**

## Alcance honesto

- Las pruebas automáticas se ejecutaron en Windows 11 con PHP 8.3.30 y MariaDB 11.5 locales. El servidor del
  laboratorio usa XAMPP (PHP 8.2, MariaDB 10.4) y **HTTP sin TLS**: no se demuestra HTTPS ni la cookie `Secure`.
- Se citan requisitos concretos de OWASP y NIST SP 800-63B-4; pasar estas pruebas **no** equivale a certificar el
  cumplimiento de esas guías ni de ninguna norma ISO.
