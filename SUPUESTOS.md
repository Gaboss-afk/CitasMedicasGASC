# Supuestos y cuentas de prueba

Las siguientes cuentas se insertan al inicializar una base de datos vacía desde
`db_dump/scripts.sql`. Todas son exclusivamente para desarrollo y demostración;
no deben usarse en producción.

| Rol | Usuario | Contraseña |
| --- | --- | --- |
| Admin (`rol_id=1`) | `admin_demo` | `password` |
| Médico (`rol_id=2`) | `medico_demo` | `password` |
| Paciente (`rol_id=3`) | `paciente_demo` | `password` |

Las contraseñas se guardan en la base como hashes bcrypt compatibles con
`password_verify()` de PHP. El script también crea una cita en cada estado:
`Programada`, `Completada` y `Cancelada`.
La cita programada de demostración se agenda 48 horas después de la hora local
de MySQL para que `paciente_demo` pueda probar la cancelación con el mínimo de
24 horas; está vinculada al paciente cuyo `usuario_id` corresponde a
`paciente_demo`.

Los archivos `.env.example` contienen valores ilustrativos. Copia el ejemplo
correspondiente a `.env` y sustituye los secretos por valores locales. El
archivo raíz `db_password.txt` se mantiene local para Docker Compose y está
excluido de Git; si su valor ya se compartió, debe rotarse.

La tabla `citas` incluye índices únicos para impedir que un mismo médico o
paciente tenga más de una cita `Programada` en la misma fecha y hora, incluso
ante solicitudes simultáneas. El procedimiento `sp_crear_cita` comprueba ambas
reglas antes de insertar. Las bases existentes deben recibir estos índices al
actualizar el esquema; el script de inicialización solo se aplica a una base
nueva.

La anticipación mínima para que un paciente cancele una cita se configura con
`CITAS_HORAS_MIN_CANCELACION` en `Business/.env`; si no se define, se usan 24
horas. Los administradores no están sujetos a este límite. Business, Data y
MySQL interpretan las fechas de citas en `America/Costa_Rica` (UTC-06:00).

## Gestión de pacientes (RF-04)

Las rutas de gestión de pacientes de Business y la ruta de Presentation están
restringidas al rol Admin (`rol_id=1`). El alta y la edición validan cédula,
nombre, fecha de nacimiento en formato `YYYY-MM-DD` y teléfono; el username y
la contraseña solo se solicitan al crear la cuenta. Las credenciales no se
modifican desde el formulario de edición.
El servicio Data no publica un puerto en el host y se consume por la red interna
de Docker a través de Business, para evitar omitir el control RBAC.

No se elimina un paciente con citas `Programada` (HTTP 409). Tampoco se elimina
un paciente con citas históricas `Completada` o `Cancelada`: la FK de `citas`
conserva esos registros y no permite borrar el paciente sin destruir historial.
El registro `paciente_demo` usa cédula y teléfono de ejemplo que cumplen los
formatos validados por el formulario y la API.

## Contraseñas (RF-05)

Cada usuario autenticado puede cambiar su propia contraseña desde
`/changePassw`; Business identifica la cuenta usando el claim `sub` del JWT y
verifica la contraseña actual antes de guardar el nuevo hash. Solo Admin puede
resetear la contraseña de Médicos, Pacientes y Administrativos desde sus
catálogos. La contraseña temporal debe tener al menos 8 caracteres.

Data devuelve el hash únicamente como texto plano a Business para realizar la
verificación con `password_verify`; no lo incluye en respuestas JSON. Los
endpoints de actualización reciben hashes y solo devuelven un mensaje de
resultado, nunca la contraseña ni el hash.

## Pruebas automatizadas

La suite PHPUnit de Business cubre validaciones de los perfiles, citas y
contraseñas; RBAC; la ventana mínima de cancelación por rol; y los estados
permitidos para completar o eliminar citas. Ejecútala con
`docker compose exec webnegocio vendor/bin/phpunit` (el servicio definido en
Compose se llama `webnegocio`, no `business`).

## Levantamiento local

Desde la raíz, crea `Business/.env` y `Data/.env` copiando sus respectivos
`.env.example`, configura claves JWT propias y sincroniza `Data/.env`:
`DB_PASSW` debe coincidir con el contenido del archivo local `db_password.txt`.
Luego ejecuta `docker compose up -d --build`; la API Business se publica en
`http://localhost:9090` y Data solo se expone dentro de la red Docker.
`db_dump/scripts.sql` se ejecuta al inicializar un directorio MySQL vacío; la
carpeta `mysql/` es un montaje local persistente y no se limpia con `down`.
Las instrucciones completas están en [README.md](./README.md).
