# Infraestructura Docker — MedAlarma

Configuración base de servicios de datos para desarrollo local de **MedAlarma**.

## Servicios incluidos

| Servicio | Imagen oficial | Puerto local (`127.0.0.1`) | Volumen persistente |
| :--- | :--- | :--- | :--- |
| PostgreSQL | `postgres:18.7` | `${POSTGRES_PORT:-5432}` | `postgres_data:/var/lib/postgresql` |
| Redis | `redis:8.12.2` | `${REDIS_PORT:-6379}` | `redis_data:/data` |

> **Nota sobre PostgreSQL 18:** A partir de PostgreSQL 18, la imagen oficial movió el punto de montaje recomendado a `/var/lib/postgresql` porque `PGDATA` utiliza un subdirectorio versionado (`/var/lib/postgresql/18/docker`) para facilitar futuras actualizaciones mayores.

## Configuración inicial

1. Crea tu archivo `.env` local (ignorado por Git) a partir de la plantilla:

```powershell
Copy-Item infrastructure/docker/.env.example infrastructure/docker/.env
```

2. Edita `infrastructure/docker/.env` y define contraseñas locales seguras para `POSTGRES_PASSWORD` y `REDIS_PASSWORD`.

## Comandos útiles

Ejecutar desde la raíz del monorepo (o dentro de `infrastructure/docker/` omitiendo `-f` y `--env-file`):

```powershell
# Validar configuración sin levantar contenedores
docker compose --env-file infrastructure/docker/.env -f infrastructure/docker/compose.yaml config

# Levantar servicios en segundo plano
docker compose --env-file infrastructure/docker/.env -f infrastructure/docker/compose.yaml up -d

# Ver estado y healthchecks
docker compose --env-file infrastructure/docker/.env -f infrastructure/docker/compose.yaml ps

# Ver logs
docker compose --env-file infrastructure/docker/.env -f infrastructure/docker/compose.yaml logs -f

# Detener servicios conservando volúmenes
docker compose --env-file infrastructure/docker/.env -f infrastructure/docker/compose.yaml down
```

> **Seguridad:** Los puertos se publican únicamente en `127.0.0.1` (no expuestos a la red local) y Redis exige autenticación mediante `--requirepass`. No ejecutes `down -v` salvo que quieras borrar los volúmenes persistentes.
