# Catálogo académico del Grupo 01

## Datos y decisiones

Facultad → plan de estudio → materias. Cada escuela activa tiene un plan asignado por código. Un plan conserva el código y nombre de la carrera, el año y la modalidad tal como aparecen en la hoja **Planes**. El código de facultad que devuelve la API se genera del nombre, ya que el Excel carece de un código para esa entidad.

La hoja **Materias** aporta el código, el nombre, las UV, el ciclo, el tipo y los requisitos en texto. La hoja **Requisitos** queda como fuente de detalle para una futura consulta específica de relaciones. La importación conserva cada fila original, incluso si se repite un código, y reemplaza la malla de cada plan importado en una transacción. En la API, para efectos de carga, identifica una materia por plan, código y ciclo. Confirma con el responsable del plan los casos en que el Excel trae varias filas para la misma combinación.

El Excel reúne 470 planes y 17 007 filas de materias. Carece de una columna para la escuela y de una indicación del plan vigente para cada escuela. Asigna el plan explícitamente antes de habilitar la consulta de una escuela. La muestra usa `EISI` y el plan presencial 4124 de Sistemas Informáticos, año 2025. Conserva la advertencia de la fuente y requiere confirmación académica antes de usarse como plan oficial. La consulta `par` o `impar` usa el número de ciclo de cada materia. Los ciclos especiales `0` y `100` aparecen al consultar `todos`.

Fuente declarada en la hoja Notas del Excel entregado. [Planes de estudio de la UES](https://academica.ues.edu.sv/estudiantes/planes)

## Prueba rápida en Windows

Desde la raíz de Laravel, con `.env` local y Docker Desktop en ejecución, ejecuta estos comandos en orden. Si ya tienes el servidor de Laravel iniciado en `8010`, puedes reutilizarlo.

```powershell
docker compose up -d --wait
php artisan migrate
php artisan catalogos:importar
php artisan catalogos:escuela EISI --nombre="Escuela de Ingeniería de Sistemas Informáticos" --plan=4124
php artisan serve --host=127.0.0.1 --port=8010
```

Abre [la pantalla de Catálogos](http://127.0.0.1:8010/catalogos). Alterna entre ciclos impar y par. Para administrar otra escuela desde la consola, usa su código y el ID de un plan con materias. Para dejar de ofrecer una escuela, ejecuta `php artisan catalogos:escuela EISI --inactivar`. Puedes reactivarla asignándole nuevamente su plan. La administración operativa de esta entrega se hace desde la terminal del servidor. La gestión web por roles depende del IdP de la aplicación.

### Cargar el Excel completo

Con el archivo `catalogo-ues.json.gz` ya convertido, ejecuta `php artisan catalogos:importar "C:\ruta\catalogo-ues.json.gz"`. Luego registra el plan confirmado de cada escuela con `catalogos:escuela`. Los planes con cero materias se conservan como referencia y se excluyen de la asignación a escuelas.

Para convertir otra versión del Excel, instala `openpyxl` en Python y genera un archivo normalizado. El parámetro opcional `--plan 4124` permite preparar un solo plan.

```powershell
py -m pip install openpyxl
py scripts/preparar-catalogos.py "C:\ruta\catalogo_ues_completo.xlsx" catalogo-ues.json.gz
php artisan catalogos:importar catalogo-ues.json.gz
```

## Contrato para Asignación de Carga

Dentro de la API `/api/v1`, envía `X-API-Key` desde el backend del sistema consumidor. Obtén los códigos mediante `GET /catalogos/escuelas` y usa el código de escuela para consultar el plan o sus materias.

| Operación | Solicitud |
|---|---|
| Listar unidades organizativas | `GET /catalogos/unidades?tipo=ESCUELA&unidad_padre_id=<UUID>` |
| Listar carreras | `GET /catalogos/carreras?unidad_id=<UUID>` |
| Listar planes de una carrera | `GET /catalogos/carreras/<UUID>/planes` |
| Listar facultades | `GET /catalogos/facultades` |
| Listar escuelas activas | `GET /catalogos/escuelas` |
| Ver plan y advertencias | `GET /catalogos/escuelas/EISI/plan` |
| Materias para ciclo impar | `GET /catalogos/escuelas/EISI/materias?ciclo=impar&pagina=1&por_pagina=25` |
| Materias para ciclo par | `GET /catalogos/escuelas/EISI/materias?ciclo=par&pagina=1&por_pagina=25` |

El listado devuelve `data` y `meta`. El de materias agrega `plan` y `ciclo`. Usa `meta.ultima_pagina` para recorrer el listado completo. `401` indica llave ausente o inválida, `404` escuela inexistente o inactiva y `422` filtros inválidos. [Contrato OpenAPI](openapi.yaml)

Las unidades organizativas tienen un UUID estable, código, nombre, tipo, estado y un `unidad_padre_id` opcional. Los tipos iniciales son `FACULTAD` y `ESCUELA`; el comando de terminal permite registrar otras unidades, por ejemplo `ADMINISTRATIVA`, `DECANATO` o `COLECTURIA`. `unidad_padre_id` y `unidad_id` son UUID obtenidos de la respuesta de `/catalogos/unidades`. Las carreras y sus planes se consultan por separado; cada plan importado queda relacionado con su carrera.

El API de Catálogos permanece de solo lectura y todas estas rutas requieren `X-API-Key`. La gestión de unidades adicionales se hace en la terminal confiable del servidor:

```powershell
php artisan catalogos:unidad RECTORIA --tipo=ADMINISTRATIVA --nombre="Rectoría"
php artisan catalogos:unidad COLECTURIA --tipo=COLECTURIA --nombre="Colecturía" --padre=<UUID_DE_RECTORIA>
php artisan catalogos:unidad COLECTURIA --tipo=COLECTURIA --inactivar
php artisan catalogos:carrera I00515 --nombre="Ingeniería de Sistemas Informáticos" --unidad=<UUID_DE_ESCUELA>
php artisan catalogos:carrera I00515 --unidad=<UUID_DE_ESCUELA> --desasociar
```

`--padre` recibe el UUID de una unidad activa. Si se omite al actualizar una unidad, conserva la relación actual; usa `--raiz` para quitarla. El comando impide crear ciclos y no permite inactivar una unidad mientras tenga descendientes activos. Facultades y escuelas continúan sincronizándose con los comandos existentes `catalogos:importar` y `catalogos:escuela`.

`catalogos:carrera` permite vincular varias carreras a una escuela; `--unidad` recibe su UUID. La importación de planes crea o actualiza las carreras por código, y `catalogos:escuela` conserva la relación entre la escuela y la carrera del plan asignado. Estos comandos de escritura solo están disponibles en la terminal del servidor.

### Registrar una llave de lectura

Ejecuta `php artisan catalogos:llave` desde una terminal privada y entrega la llave de prueba al responsable del sistema consumidor por un canal privado. Guarda **el hash** en `CATALOGOS_LLAVES_SHA256` del `.env` del servidor y ejecuta `php artisan config:clear`. Puedes registrar varias llaves separando los hashes por comas. Para revocar una, quita su hash y vuelve a cargar la configuración. Las llaves tienen permiso de lectura en este módulo.

Para probar desde PowerShell, configura `$env:CATALOGOS_API_KEY` con la llave de prueba mediante el diálogo enmascarado (`Read-Host -MaskInput` en PowerShell 7) o en tu sesión local. Guarda las llaves de integración en el backend consumidor. Usa HTTPS para enviarlas fuera de tu propio equipo.

```powershell
Invoke-RestMethod -Uri 'http://127.0.0.1:8010/api/v1/catalogos/escuelas/EISI/materias?ciclo=impar' -Headers @{ 'X-API-Key' = $env:CATALOGOS_API_KEY }
```

## Mostrar la consulta por SoftEther y Apache

La especificación de Etapa 1 del grupo indica SoftEther para la integración entre grupos (RESTR-07). La guía de Etapa 2, sección 3.2.4, pide representar la VPN en la topología cuando se use para acceso remoto y usar certificados de una CA interna en la variante intranet. La dirección del sitio depende de la asignación del laboratorio.

Para la demostración del laboratorio, conecta la máquina que sirve el Grupo 01 a la VPN y confirma su dirección de integración. En el `.env` de esa instalación de Laravel, habilita `CATALOGOS_DEMO=true` y ejecuta `php artisan config:clear`. Mantén Laravel escuchando en `127.0.0.1:8010`. El visor ofrece solamente los datos académicos de consulta.

En el Apache de la máquina servidora, habilita `mod_proxy` y `mod_proxy_http`. Dentro del servidor virtual que ya atiende `:8080`, agrega esta ruta. Después de comprobar la sintaxis (`httpd -t`), recarga Apache.

```apache
ProxyRequests Off
ProxyPassMatch "^/grupo01/catalogos$" "http://127.0.0.1:8010/catalogos"
ProxyPassReverse "/grupo01/catalogos" "http://127.0.0.1:8010/catalogos"
```

Con la VPN conectada, el docente y los compañeros pueden abrir `http://IP_VPN_GRUPO_01:8080/grupo01/catalogos` (sustituye `IP_VPN_GRUPO_01` por la dirección asignada) si su conexión tiene acceso a ese host. El `index.html` de `/grupo01/` puede enlazar la vista con `<a href="catalogos">Catálogo académico</a>`. En la máquina servidora deben estar en ejecución la conexión VPN, Apache, Laravel y PostgreSQL. La URL completa del sitio y su alcance dependen de las reglas del hub del laboratorio.

Para integrar otros sistemas en una prueba con Apache y Laravel en la misma máquina, agrega estas directivas al servidor virtual **HTTPS** del grupo. Usa un certificado confiado por los clientes y comparte la URL base al equipo de Asignación de Carga.

```apache
ProxyRequests Off
ProxyPass "/grupo01/api/v1/catalogos/" "http://127.0.0.1:8010/api/v1/catalogos/"
ProxyPassReverse "/grupo01/api/v1/catalogos/" "http://127.0.0.1:8010/api/v1/catalogos/"
```

El ejemplo de Apache en `8080` sirve para una demostración de lectura sin llaves. Para el despliegue distribuido final, aplica la topología de la Etapa 2 con frontal, nodos de aplicación y base de datos centralizada. [Configuración oficial de proxy de Apache](https://httpd.apache.org/docs/2.4/mod/mod_proxy.html)
