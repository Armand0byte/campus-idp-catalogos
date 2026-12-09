<?php

namespace App\Services;

use App\Exceptions\ActivacionNoEnviadaException;
use App\Exceptions\GestionUsuarioException;
use App\Repositories\BitacoraRepository;
use App\Repositories\UsuarioRepository;
use App\Support\ActorBitacora;
use App\Support\ReglasUsuario;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * CU-04, carga masiva. Primero valida el archivo completo (estructura, límites y CSV injection) y,
 * si es aceptable, da de alta cada fila por separado con UsuarioService::darDeAlta(): una fila con
 * errores no detiene a las demás.
 *
 * No envolver procesar() en una transacción externa: en PostgreSQL un error en una fila abortaría
 * toda la transacción y las altas siguientes fallarían.
 */
class ImportacionUsuariosService
{
    public const TAMANO_MAXIMO_KB = 2048;

    public const FILAS_MAXIMAS = 5000;

    private const COLUMNAS_OBLIGATORIAS = ['codigo', 'nombres', 'apellidos', 'correo'];

    private const COLUMNAS_OPCIONALES = ['unidad_id'];

    /** Separador de varios roles dentro de la celda `roles`. */
    private const SEPARADOR_ROLES = '|';

    /** Inicios de celda que una hoja de cálculo interpretaría como fórmula (CSV injection). */
    private const INICIOS_PELIGROSOS = ['=', '+', '-', '@', "\t", "\r", "\n"];

    public function __construct(
        private readonly UsuarioService $usuarios,
        private readonly UsuarioRepository $repositorio,
        private readonly BitacoraRepository $bitacora,
    ) {}

    /**
     * `avisos` lista las filas creadas con alguna incidencia (p. ej. el correo de activación no salió).
     *
     * @return array{total_filas: int, creados: int, fallidos: int, correos_encolados: int, errores: list<array{fila: int, correo: string, motivo: string}>, avisos: list<array{fila: int, correo: string, motivo: string}>}
     */
    public function procesar(string $contenido, string $nombreArchivo, ActorBitacora $actor): array
    {
        [$encabezado, $filas] = $this->leer($contenido);
        $this->rechazarInyeccion($filas);

        @set_time_limit(300);

        $creados = 0;
        $encolados = 0;
        $errores = [];
        $avisos = [];

        foreach ($filas as $numero => $celdas) {
            $correo = $this->celda($encabezado, $celdas, 'correo') ?? '';

            if (count($celdas) !== count($encabezado)) {
                $errores[] = $this->error($numero, $correo, 'La fila tiene '.count($celdas).' columnas y el encabezado '.count($encabezado).'.');

                continue;
            }

            $datos = $this->datosFila($encabezado, $celdas);
            $validador = Validator::make($datos, ReglasUsuario::alta(), ReglasUsuario::mensajes());

            if ($validador->fails()) {
                $errores[] = $this->error($numero, $correo, implode(' ', array_unique($validador->errors()->all())));

                continue;
            }

            try {
                $this->usuarios->darDeAlta(
                    collect($datos)->except('roles')->all(),
                    $datos['roles'],
                    $actor,
                    'CSV',
                );
                $creados++;
                $encolados++;
            } catch (GestionUsuarioException $e) {
                $errores[] = $this->error($numero, $correo, $e->getMessage());
            } catch (ActivacionNoEnviadaException) {
                $creados++;
                $avisos[] = $this->error($numero, $correo, 'Usuario creado en PENDIENTE, pero no se pudo enviar el correo de activación. Usa "Reenviar activación".');
            } catch (Throwable $e) {
                // Con QUEUE_CONNECTION=sync el correo se envía al confirmar la fila: si el envío falla,
                // el usuario ya existe. Se informa y se sigue con las demás filas.
                Log::error('Importación CSV: fallo inesperado en una fila.', ['fila' => $numero, 'excepcion' => $e]);

                if ($this->repositorio->existeCorreo($datos['correo'])) {
                    $creados++;
                    $avisos[] = $this->error($numero, $correo, 'Usuario creado en PENDIENTE, pero no se pudo enviar el correo de activación. Reporta la fila a soporte técnico.');
                } else {
                    $errores[] = $this->error($numero, $correo, 'Error inesperado al crear el usuario. Intenta de nuevo.');
                }
            }
        }

        $resultado = [
            'total_filas' => count($filas),
            'creados' => $creados,
            'fallidos' => count($errores),
            'correos_encolados' => $encolados,
            'errores' => $errores,
            'avisos' => $avisos,
        ];

        $this->bitacora->registrar($actor, 'IMPORTACION_CSV', 'importacion', null, [
            'archivo' => mb_substr(basename($nombreArchivo), 0, 150),
            'sha256' => hash('sha256', $contenido),
            'total_filas' => $resultado['total_filas'],
            'creados' => $creados,
            'fallidos' => $resultado['fallidos'],
        ]);

        return $resultado;
    }

    /**
     * @return array{0: list<string>, 1: array<int, list<string>>} Encabezado normalizado y filas indexadas por su número en el archivo.
     */
    private function leer(string $contenido): array
    {
        $contenido = $this->aUtf8($contenido);

        $primeraLinea = strtok($contenido, "\r\n") ?: '';
        // Excel con configuración regional en español separa con punto y coma.
        $separador = substr_count($primeraLinea, ';') > substr_count($primeraLinea, ',') ? ';' : ',';

        $flujo = fopen('php://temp', 'r+');
        fwrite($flujo, $contenido);
        rewind($flujo);

        $encabezado = null;
        $filas = [];
        $numero = 0;

        while (($celdas = fgetcsv($flujo, null, $separador, '"', '')) !== false) {
            $numero++;

            if ($celdas === [null] || trim(implode('', $celdas)) === '') {
                continue; // Línea en blanco
            }

            if ($encabezado === null) {
                $encabezado = $this->validarEncabezado($celdas);

                continue;
            }

            if (count($filas) >= self::FILAS_MAXIMAS) {
                fclose($flujo);
                throw GestionUsuarioException::csvEstructura('El archivo supera el máximo de '.self::FILAS_MAXIMAS.' filas. Divídelo en varias cargas.');
            }

            $filas[$numero] = array_map(fn ($c) => trim((string) $c), $celdas);
        }

        fclose($flujo);

        if ($encabezado === null || $filas === []) {
            throw GestionUsuarioException::csvEstructura('El archivo CSV debe incluir el encabezado y al menos una fila de datos.');
        }

        return [$encabezado, $filas];
    }

    /**
     * Acepta UTF-8 (con o sin BOM) y Windows-1252, que es como Excel en Windows guarda los CSV si no se
     * elige UTF-8. Un archivo que mezcla ambos se rechaza: convertirlo dañaría los acentos sin avisar.
     */
    private function aUtf8(string $contenido): string
    {
        $conBom = str_starts_with($contenido, "\xEF\xBB\xBF");
        if ($conBom) {
            $contenido = substr($contenido, 3);
        }

        if (mb_check_encoding($contenido, 'UTF-8')) {
            return $contenido;
        }

        $tieneUtf8Multibyte = preg_match('/[\xC2-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF4][\x80-\xBF]{3}/', $contenido) === 1;

        if ($conBom || $tieneUtf8Multibyte) {
            throw GestionUsuarioException::csvEstructura('El archivo mezcla codificaciones de texto. Guárdalo de nuevo como "CSV UTF-8" y vuelve a cargarlo.');
        }

        return mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
    }

    /**
     * @param  list<?string>  $celdas
     * @return list<string>
     */
    private function validarEncabezado(array $celdas): array
    {
        $columnas = array_map(fn ($c) => mb_strtolower(trim((string) $c)), $celdas);
        $permitidas = [...self::COLUMNAS_OBLIGATORIAS, ...self::COLUMNAS_OPCIONALES, 'roles', 'rol'];

        $faltantes = array_values(array_diff(self::COLUMNAS_OBLIGATORIAS, $columnas));
        $desconocidas = array_values(array_diff($columnas, $permitidas));
        $repetidas = array_values(array_unique(array_diff_assoc($columnas, array_unique($columnas))));
        $columnaRoles = array_values(array_intersect(['roles', 'rol'], $columnas));

        if ($faltantes !== [] || $desconocidas !== [] || $repetidas !== [] || count($columnaRoles) !== 1) {
            throw GestionUsuarioException::csvEstructura(
                'El encabezado debe ser: codigo,nombres,apellidos,correo,roles y, opcionalmente, unidad_id.',
                array_filter([
                    'faltantes' => $faltantes,
                    'desconocidas' => $desconocidas,
                    'repetidas' => $repetidas,
                    'roles' => count($columnaRoles) === 1 ? [] : ['Incluye una sola columna: roles (o rol).'],
                ])
            );
        }

        return $columnas;
    }

    /**
     * @param  array<int, list<string>>  $filas
     */
    private function rechazarInyeccion(array $filas): void
    {
        $sospechosas = [];

        foreach ($filas as $numero => $celdas) {
            foreach ($celdas as $celda) {
                // Se revisa también tras los espacios iniciales: algunas hojas de cálculo los ignoran.
                $inicio = mb_substr(ltrim($celda, ' '), 0, 1);
                if ($inicio !== '' && in_array($inicio, self::INICIOS_PELIGROSOS, true)) {
                    $sospechosas[] = $numero;
                    break;
                }
            }
        }

        if ($sospechosas !== []) {
            throw GestionUsuarioException::csvInyeccion(array_slice($sospechosas, 0, 50));
        }
    }

    /**
     * @param  list<string>  $encabezado
     * @param  list<string>  $celdas
     */
    private function datosFila(array $encabezado, array $celdas): array
    {
        $fila = array_combine($encabezado, $celdas);
        $roles = $fila['roles'] ?? $fila['rol'];

        return [
            'codigo' => $fila['codigo'],
            'nombres' => $fila['nombres'],
            'apellidos' => $fila['apellidos'],
            'correo' => $fila['correo'],
            'unidad_id' => ($fila['unidad_id'] ?? '') === '' ? null : $fila['unidad_id'],
            'roles' => array_values(array_filter(
                array_map('trim', explode(self::SEPARADOR_ROLES, $roles)),
                fn (string $rol) => $rol !== ''
            )),
        ];
    }

    private function celda(array $encabezado, array $celdas, string $columna): ?string
    {
        $indice = array_search($columna, $encabezado, true);

        return $indice === false ? null : ($celdas[$indice] ?? null);
    }

    private function error(int $fila, string $correo, string $motivo): array
    {
        return ['fila' => $fila, 'correo' => $correo === '' ? '-' : $correo, 'motivo' => $motivo];
    }
}
