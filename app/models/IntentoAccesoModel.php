<?php

declare(strict_types=1);

/**
 * Acceso a la tabla intento_acceso (migración 002).
 *
 * Solo almacena huellas HMAC, nunca correos ni IP en claro. Los cálculos de
 * tiempo se hacen con NOW() de MariaDB para no depender del reloj de PHP.
 */
final class IntentoAccesoModel
{
    /**
     * @param PDO $conexion Conexión de config/database.php.
     */
    public function __construct(private readonly PDO $conexion)
    {
    }

    /**
     * Inserta un intento ANTES de comprobar la credencial (reserva de cupo,
     * hallazgo R-06) y devuelve su id para poder retirarlo después.
     *
     * @param string $huellaCorreo HMAC del identificador.
     * @param string $huellaOrigen HMAC de la IP.
     * @return int Id del intento reservado.
     */
    public function reservarIntento(string $huellaCorreo, string $huellaOrigen): int
    {
        $sentencia = $this->conexion->prepare(
            'INSERT INTO intento_acceso (huella_correo_intento_acceso, huella_origen_intento_acceso)
             VALUES (:huellaCorreo, :huellaOrigen)'
        );
        $sentencia->execute(['huellaCorreo' => $huellaCorreo, 'huellaOrigen' => $huellaOrigen]);
        return (int) $this->conexion->lastInsertId();
    }

    /**
     * @param int $idIntento Intento reservado que no debe contar.
     * @return void
     */
    public function eliminarIntento(int $idIntento): void
    {
        $sentencia = $this->conexion->prepare('DELETE FROM intento_acceso WHERE id_intento_acceso = :idIntento');
        $sentencia->execute(['idIntento' => $idIntento]);
    }

    /**
     * @param string $huellaCorreo HMAC del correo.
     * @param int $ventanaSegundos Antigüedad máxima considerada.
     * @return int Intentos fallidos recientes contra esa cuenta.
     */
    public function contarIntentosPorCorreo(string $huellaCorreo, int $ventanaSegundos): int
    {
        $sentencia = $this->conexion->prepare(
            'SELECT COUNT(*) FROM intento_acceso
             WHERE huella_correo_intento_acceso = :huellaCorreo
               AND fecha_intento_acceso > NOW() - INTERVAL :ventanaSegundos SECOND'
        );
        $sentencia->execute(['huellaCorreo' => $huellaCorreo, 'ventanaSegundos' => $ventanaSegundos]);
        return (int) $sentencia->fetchColumn();
    }

    /**
     * Resumen de los intentos de un identificador en la ventana, sin contar
     * una reserva concreta (la de la petición en curso). Los tiempos se
     * calculan con NOW() de MariaDB, igual para todas las instancias.
     *
     * @param string $huellaCorreo HMAC del identificador.
     * @param int $ventanaSegundos Ventana.
     * @param int $idExcluido Reserva propia.
     * @return array{intentos: int, segundosDesdeUltimo: int|null, segundosHastaLiberar: int|null}
     */
    public function resumirIntentosPorCorreo(string $huellaCorreo, int $ventanaSegundos, int $idExcluido): array
    {
        $sentencia = $this->conexion->prepare(
            'SELECT COUNT(*) AS intentos,
                    TIMESTAMPDIFF(SECOND, MAX(fecha_intento_acceso), NOW()) AS desde_ultimo,
                    :ventanaSegundos - TIMESTAMPDIFF(SECOND, MIN(fecha_intento_acceso), NOW()) AS hasta_liberar
             FROM intento_acceso
             WHERE huella_correo_intento_acceso = :huellaCorreo AND id_intento_acceso <> :idExcluido
               AND fecha_intento_acceso > NOW() - INTERVAL :ventanaSegundos2 SECOND'
        );
        $sentencia->execute(['huellaCorreo' => $huellaCorreo, 'ventanaSegundos' => $ventanaSegundos, 'ventanaSegundos2' => $ventanaSegundos, 'idExcluido' => $idExcluido]);
        $fila = (array) $sentencia->fetch();
        $intentos = (int) ($fila['intentos'] ?? 0);
        return [
            'intentos'             => $intentos,
            'segundosDesdeUltimo'  => $intentos > 0 ? (int) $fila['desde_ultimo'] : null,
            'segundosHastaLiberar' => $intentos > 0 ? (int) $fila['hasta_liberar'] : null,
        ];
    }

    /**
     * @param string $huellaOrigen HMAC de la IP.
     * @param int $ventanaSegundos Antigüedad máxima considerada.
     * @return int Intentos fallidos recientes desde ese origen.
     */
    public function contarIntentosPorOrigen(string $huellaOrigen, int $ventanaSegundos): int
    {
        $sentencia = $this->conexion->prepare(
            'SELECT COUNT(*) FROM intento_acceso
             WHERE huella_origen_intento_acceso = :huellaOrigen
               AND fecha_intento_acceso > NOW() - INTERVAL :ventanaSegundos SECOND'
        );
        $sentencia->execute(['huellaOrigen' => $huellaOrigen, 'ventanaSegundos' => $ventanaSegundos]);
        return (int) $sentencia->fetchColumn();
    }

    /**
     * Elimina intentos más antiguos que la retención configurada.
     *
     * @param int $retencionSegundos Antigüedad máxima a conservar.
     * @return void
     */
    public function purgarIntentosAntiguos(int $retencionSegundos): void
    {
        $sentencia = $this->conexion->prepare(
            'DELETE FROM intento_acceso WHERE fecha_intento_acceso < NOW() - INTERVAL :retencionSegundos SECOND'
        );
        $sentencia->execute(['retencionSegundos' => $retencionSegundos]);
    }
}
