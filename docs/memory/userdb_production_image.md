---
name: UserDB produkční image
description: Co se dostane do image z Dockerfile, jak ho ověřit s demo daty bez produkčních služeb a proč nejde vypsat příkazy konzole.
metadata:
  type: project
---

# Produkční image: nástrahy

Ověřeno 29. 12. 2026 sestavením a během image na Dockeru 29.10.2 (arm64) s MariaDB 10.11.19. Na produkčním
serveru ověřeno nebylo.

- Balíčky v image kontroluje `scripts/userdb_production_image_check.sh`, pouští ho i CI (`docker-build.yml`).
  `vendor/` s vývojovými balíčky má 214 MB, bez nich 117 MB.
- `.dockerignore` vyřazuje jen `.git`, `.idea` a `vendor`. `COPY .` z pracovního checkoutu proto do image přenese
  i `.flox/cache` s lokálními databázemi, `temp/` a `app/config/config.local.neon`, který přepíše prázdný soubor
  z `Dockerfile`. Image pro ověření stav z čistého checkoutu.
- `bin/console list` bez klíčů k Digisignu skončí chybou, protože kvůli popisům vytvoří všechny příkazy. Klíče
  nenastavuj; jeden příkaz ověří `bin/console <příkaz> --help`.
- Migrace a web s demo daty: síť `docker network create --internal`, v ní MariaDB s `sql_mode`
  z [konfigurace serveru](userdb_database_server.md) a image s proměnnými podle `git-hooks/post-receive.sample`
  (smyšlené hodnoty, bez Digisignu). Demo data zapne `withDummyData: true` v `config.local.neon`. Místo
  Shibbolethu pošli hlavičky `UID`, `GIVENNAME` a `INITIALS`. Požadavek z `127.0.0.1` zapne ladicí režim, stránky
  proto načítej z jiného kontejneru.

**How to apply:** Po změně `Dockerfile`, `.dockerignore` nebo produkčních závislostí sestav image a pusť skript.
Mění-li se závislosti používané za běhu, projdi i migrace a web s demo daty.
