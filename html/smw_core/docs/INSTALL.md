# Instalación mediante SFTP dentro de `html/` (Piensa Solutions)

## Pasos de despliegue
1. **No elimines ni modifiques** las carpetas originales de la raíz del hosting (`cgi-bin`, `data`, `errors`, `html`, `logs`, `tmp`).
2. **Sube todo el contenido de la carpeta `html/`** del paquete directamente dentro de la carpeta `html/` del servidor mediante SFTP:
   - `html/index.php`
   - `html/.htaccess`
   - `html/assets/`
   - `html/smw_core/`
3. **Edita `html/smw_core/config/config.local.php`** con las credenciales reales de tu base de datos MySQL 8 y asegúrate de mantener `'env' => 'production'` y `'debug' => false`.
4. **Permisos recomendados por SFTP:** Carpetas en `0755` y archivos en `0644`.
5. **Prueba obligatoria de aislamiento HTTP tras subir:**
   - Visita `https://www.super-marta-world.com/smw_core/config/config.local.php` -> debe devolver **403 Forbidden** (nunca el contenido del archivo).
   - Visita `https://www.super-marta-world.com/` -> debe mostrar la pantalla inicial de la Fase 1.
   - Visita `https://www.super-marta-world.com/infra/salud` -> debe devolver JSON con `"database_connected": true`.
