<?php
/**
 * Cambiar la contraseña con la sesión iniciada (Fase III, actividad 14).
 *
 * Variables: correoCuenta (string), errores (array: contrasena_actual, contrasena).
 *
 * El campo oculto de usuario y los atributos autocomplete permiten usar
 * gestores de contraseñas y pegar (NIST SP 800-63B-4). Ninguna contraseña
 * se vuelve a mostrar en la página.
 *
 * @var array<string, mixed> $datosVista
 */
declare(strict_types=1);
$errores = $datosVista['errores'] ?? [];
$errorActual = $errores['contrasena_actual'] ?? '';
$errorNueva = $errores['contrasena'] ?? '';
?>
<section class="tarjeta-formulario">
    <h1>Cambiar mi contraseña</h1>
    <p class="texto-secundario">Al guardarla se cerrarán sus sesiones abiertas en otros dispositivos; esta seguirá abierta.</p>

    <form method="post" action="<?= Vista::escapar(Vista::url('/cuenta/contrasena')) ?>" class="rejilla-campos" data-formulario="cambiar-contrasena">
        <?= Vista::campoTokenCsrf() ?>
        <input type="email" autocomplete="username" value="<?= Vista::escapar($datosVista['correoCuenta'] ?? '') ?>" hidden readonly aria-hidden="true" tabindex="-1">

        <div class="campo campo-ancho">
            <label for="contrasena-actual">Contraseña actual</label>
            <div class="control-contrasena">
                <input id="contrasena-actual" name="contrasena_actual" type="password" required
                       maxlength="<?= LONGITUD_MAXIMA_CONTRASENA ?>" autocomplete="current-password"
                       data-validar="requerido" data-mensaje-vacio="Escriba su contraseña actual."
                       aria-describedby="error-contrasena-actual" <?= $errorActual !== '' ? 'aria-invalid="true"' : '' ?>>
                <button type="button" class="boton-mostrar" data-mostrar="contrasena-actual" aria-controls="contrasena-actual" aria-pressed="false" hidden>Mostrar</button>
            </div>
            <p class="error-campo" id="error-contrasena-actual" aria-live="polite"><?= Vista::escapar($errorActual) ?></p>
        </div>

        <div class="campo campo-ancho">
            <label for="contrasena">Contraseña nueva</label>
            <div class="control-contrasena">
                <input id="contrasena" name="contrasena" type="password" required
                       minlength="<?= LONGITUD_MINIMA_CONTRASENA ?>" maxlength="<?= LONGITUD_MAXIMA_CONTRASENA ?>"
                       autocomplete="new-password" data-validar="contrasena-nueva"
                       aria-describedby="ayuda-contrasena contador-contrasena error-contrasena" <?= $errorNueva !== '' ? 'aria-invalid="true"' : '' ?>>
                <button type="button" class="boton-mostrar" data-mostrar="contrasena" aria-controls="contrasena" aria-pressed="false" hidden>Mostrar</button>
            </div>
            <small class="texto-secundario" id="ayuda-contrasena">Use al menos <?= LONGITUD_MINIMA_CONTRASENA ?> caracteres. Una frase fácil de recordar funciona bien; no hace falta combinar mayúsculas, números ni símbolos. Evite series (1234, abcd), repeticiones, palabras comunes y su nombre o correo.</small>
            <small class="contador-contrasena" id="contador-contrasena" data-contador="contrasena" aria-live="polite"></small>
            <p class="error-campo" id="error-contrasena" aria-live="polite"><?= Vista::escapar($errorNueva) ?></p>
        </div>

        <div class="acciones-acceso">
            <button type="submit" class="boton-principal">Guardar contraseña nueva</button>
            <p class="texto-secundario"><a href="<?= Vista::escapar(Vista::url('/inicio')) ?>">Volver al inicio</a></p>
        </div>
    </form>
</section>
<script src="<?= Vista::escapar(Vista::url('/js/validacion-formularios.js')) ?>" defer></script>
