# Arquitectura — Super Marta World (Fase 1, despliegue dentro de `html/`)

Dado que el hosting no permite crear carpetas fuera de `html/`, todo el núcleo privado se encapsula en `html/smw_core/`.

- `html/index.php` carga `html/smw_core/config` y el autoloader `SMW\` desde `html/smw_core/app/`.
- El acceso directo vía navegador a `https://www.super-marta-world.com/smw_core/...` está bloqueado en tres niveles:
  1. `RewriteRule ^smw_core(/|$) - [F,L]` en `html/.htaccess`.
  2. `Require all denied` / `Deny from all` en `html/smw_core/.htaccess` y en cada subcarpeta.
  3. `index.php` con `http_response_code(403)` en `smw_core/` y cada subcarpeta interna.
