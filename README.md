# Citas Médicas

Aplicación de gestión de citas médicas con capas `Presentation` (Angular),
`Business` (API Slim y reglas de negocio), `Data` (API Slim y persistencia) y
MySQL.

## Requisitos

- Docker Desktop con Docker Compose.
- Node.js y pnpm, únicamente para ejecutar Presentation fuera de Docker.

## Configuración local

Desde la raíz del repositorio, crea los archivos de entorno a partir de los
ejemplos:

```powershell
Copy-Item Business\.env.example Business\.env
Copy-Item Data\.env.example Data\.env
```

Configura `Business\.env` con claves JWT distintas y aleatorias para `KEY` y
`KEY_REF`. En `Data\.env`, establece `DB_PASSW` con la misma contraseña local
que colocarás en `db_password.txt`; el archivo de contraseña es un secreto
local y está excluido de Git.

En PowerShell, puedes generar una contraseña para desarrollo y escribirla en
ambos lugares sin imprimir su valor:

```powershell
$DbPassword = [Guid]::NewGuid().ToString('N') + [Guid]::NewGuid().ToString('N')
Set-Content -NoNewline -Encoding Ascii db_password.txt $DbPassword
$DataEnv = (Get-Content Data\.env) -replace '^DB_PASSW=.*$', "DB_PASSW=$DbPassword"
Set-Content -Encoding Ascii Data\.env $DataEnv
$JwtKey = [Guid]::NewGuid().ToString('N') + [Guid]::NewGuid().ToString('N')
$JwtRefKey = [Guid]::NewGuid().ToString('N') + [Guid]::NewGuid().ToString('N')
$BusinessEnv = (Get-Content Business\.env) -replace '^KEY=.*$', "KEY=$JwtKey"
$BusinessEnv = $BusinessEnv -replace '^KEY_REF=.*$', "KEY_REF=$JwtRefKey"
Set-Content -Encoding Ascii Business\.env $BusinessEnv
```

Los contenedores de Business y Data copian sus respectivos `.env` durante el
build, por lo que estos archivos deben existir antes de construir las imágenes.
Los `.env` reales y `db_password.txt` no deben añadirse al repositorio.

## Levantar con Docker

```powershell
docker compose up -d --build
docker compose ps
```

La API de Business queda disponible en `http://localhost:9090`; MySQL publica
el puerto `3307`. Data solo es accesible dentro de la red de Docker y se consume
a través de Business. El servicio inicializa `db_dump/scripts.sql` cuando MySQL
crea una base nueva. La carpeta `mysql/` es un montaje local persistente, por
lo que `docker compose down` no reinicia ni vacía la base existente.

Para consultar logs:

```powershell
docker compose logs -f webnegocio webdatos db
```

Para detener los contenedores:

```powershell
docker compose down
```

## Pruebas

Ejecuta PHPUnit dentro del contenedor Business:

```powershell
docker compose exec webnegocio vendor/bin/phpunit
```

El servicio Compose se llama `webnegocio` (no `business`). Presentation se
puede compilar desde su directorio con:

```powershell
Set-Location Presentation
pnpm install
pnpm run build
```

## Cuentas de demostración

| Rol | Usuario | Contraseña |
| --- | --- | --- |
| Admin (`rol_id=1`) | `admin_demo` | `password` |
| Médico (`rol_id=2`) | `medico_demo` | `password` |
| Paciente (`rol_id=3`) | `paciente_demo` | `password` |

Son cuentas locales para desarrollo, no para producción. Más detalles de
cancelación, RBAC, contraseñas y decisiones de persistencia están en
[`SUPUESTOS.md`](./SUPUESTOS.md).
