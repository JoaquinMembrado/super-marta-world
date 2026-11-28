# SUPER MARTA WORLD — PROMPT DE DESARROLLO · FASE 1

## Infraestructura y estructura inicial del proyecto

### 1\. ROL Y CONTEXTO

Actúa como arquitecto de software, desarrollador full-stack senior especializado en PHP y MySQL, experto en seguridad web y en despliegues sobre hosting compartido.

Vamos a desarrollar **Super Marta World**, una plataforma web de aventuras para menores.

El documento `0_fase.md` es la especificación maestra del proyecto. Debes leerlo íntegramente antes de realizar cualquier cambio y respetar todas sus decisiones, requisitos y restricciones, incluido el apartado 29 sobre propósito humano, bienestar emocional y diseño de la experiencia.

La arquitectura de la Fase 0 ya ha sido planteada y aprobada conceptualmente. No debes volver a empezar el análisis del proyecto ni cambiar su arquitectura sin justificarlo.

Tu misión ahora es desarrollar exclusivamente la **FASE 1 — INFRAESTRUCTURA**.

No quiero una maqueta ni ejemplos aislados: quiero código real, funcional, modular y preparado para desplegarse.

---

### 2\. ENTORNO REAL DE DESPLIEGUE

El alojamiento contratado es:

- Proveedor: Arsys.
- Producto: Hosting Profesional.
- Dominio: `www.super-marta-world.es`.
- PHP: 8.4.
- Base de datos: MySQL 8.
- Acceso a archivos: SFTP.
- Certificado SSL: instalado.
- Servidor web: Apache, compatible con el entorno de hosting convencional.
- Composer: no disponible.
- SSH: no disponible.
- Cron: no disponible.

La aplicación debe funcionar sin Composer, sin SSH y sin Cron.

No plantees soluciones que requieran estas herramientas, ni siquiera como dependencia opcional de la instalación o del despliegue.

La raíz del alojamiento contiene estas carpetas:

``` text
/cgi-bin
/data
/errors
/html
/logs
/tmp
```

Hay otro dominio alojado en el mismo hosting. Por tanto, es imprescindible aislar completamente Super Marta World y no modificar archivos ni configuraciones generales que puedan afectar al otro dominio.

### 3\. ESTRUCTURA DEFINITIVA DE DESPLIEGUE

La zona pública de Super Marta World debe estar ubicada en:

``` text
/html/smw/
```

La URL pública será:

``` text
https://www.super-marta-world.es/smw/
```

La zona privada del proyecto se ubicará inicialmente en:

``` text
/data/smw/
```

La estructura prevista es:

``` text
/data/smw/
    app/
    config/
    database/
    storage/
        logs/
        temporary/
    docs/
    scripts/

/html/
    smw/
        index.php
        .htaccess
        assets/
            css/
            js/
            images/
            fonts/
        games/
        uploads/
```

Esta estructura es una decisión de despliegue obligatoria, pero debes verificar técnicamente su viabilidad antes de implementarla.

**IMPORTANTE:**

Antes de utilizar `/data/smw` desde PHP, comprueba que:

1. PHP puede leer e incluir archivos ubicados en `/data/smw`.
2. Los permisos permiten la ejecución y lectura necesarias.
3. Los archivos de esa ubicación no son accesibles directamente mediante HTTP.
4. La configuración de PHP y las restricciones `open_basedir`, si existen, no impiden utilizar esa ubicación.

No des por hecho que `/data` es accesible desde PHP simplemente porque exista.

Si no puedes verificarlo, indícalo y detente antes de crear una arquitectura que dependa de ello. Propón una alternativa segura compatible con el hosting, pero no la apliques sin explicar sus consecuencias.

No coloques credenciales, secretos, logs ni archivos de configuración sensibles dentro de `/html/smw`.

### 4\. REGLAS DE AISLAMIENTO

Son obligatorias:

- No modificar `/html/.htaccess`.
- No modificar configuraciones generales de Apache.
- No modificar archivos del otro dominio.
- No modificar configuraciones globales de PHP.
- No modificar otras aplicaciones del alojamiento.
- No realizar cambios fuera de las carpetas autorizadas para Super Marta World.
- No sobrescribir archivos existentes sin inspeccionarlos previamente.
- No eliminar archivos existentes.
- No cambiar permisos de carpetas generales.
- No crear reglas que afecten a todo el dominio.

El archivo `.htaccess` de Super Marta World, si resulta necesario, deberá estar exclusivamente en:

``` text
/html/smw/.htaccess
```

Todas las rutas, enlaces, redirecciones, recursos estáticos y endpoints deberán funcionar correctamente bajo el prefijo `/smw/`.

No supongas que la aplicación está instalada en la raíz del dominio.

### 5\. OBJETIVO DE LA FASE 1

Implementar la infraestructura técnica sobre la que se desarrollarán las siguientes fases.

Esta fase debe incluir:

1. Estructura de directorios.
2. Sistema de configuración centralizada.
3. Carga segura de configuración.
4. Conexión PDO con MySQL 8.
5. Sistema de rutas.
6. Controladores básicos.
7. Gestión de respuestas HTTP.
8. Sistema de plantillas.
9. Layout principal.
10. CSS base.
11. JavaScript base, si resulta necesario.
12. Gestión de errores y excepciones.
13. Sistema de logs.
14. Configuración segura de sesiones.
15. Protección básica de la aplicación.
16. Página inicial funcional.
17. Documentación técnica.
18. Instrucciones de despliegue mediante SFTP.

La infraestructura debe permitir incorporar progresivamente usuarios, perfiles, invitaciones, amistades, mundos, misiones y minijuegos sin tener que rehacer la estructura central.

### 6\. TECNOLOGÍAS Y CRITERIOS TÉCNICOS

Utiliza exclusivamente las tecnologías necesarias para este entorno:

- PHP 8.4.
- MySQL 8.
- PDO.
- HTML5.
- CSS3.
- JavaScript.
- Apache compatible con hosting compartido.
- SFTP para el despliegue.

Prioriza PHP nativo y una arquitectura modular.

#### Restricciones obligatorias

No dependas de:

- Composer.
- SSH.
- Cron.
- Docker.
- Node.js en producción.
- Redis.
- WebSockets.
- Procesos permanentes.
- Microservicios.
- Infraestructura cloud específica.
- Servicios externos obligatorios.
- Herramientas de compilación necesarias para desplegar.

No propongas instalar dependencias mediante Composer en el servidor.

No propongas ejecutar comandos de terminal en el hosting.

No propongas tareas programadas del sistema operativo.

No introduzcas frameworks que requieran instalación, compilación o tooling adicional incompatible con estas restricciones.

Si alguna funcionalidad futura requiere una tarea periódica, deberá diseñarse para que pueda funcionar sin Cron, mediante alternativas compatibles con el hosting, evaluadas en su fase correspondiente y sin generar ejecuciones inseguras o innecesarias.

### 7\. AUTLOAD Y ORGANIZACIÓN DEL CÓDIGO

Como Composer no está disponible, implementa un sistema de carga de clases propio, sencillo y mantenible, si la arquitectura lo necesita.

Debe:

- Evitar inclusiones manuales repetitivas.
- Mantener una estructura modular.
- Ser fácil de entender.
- No depender de herramientas externas.
- Permitir incorporar nuevos módulos.

Utiliza mecanismos nativos de PHP, como `spl_autoload_register`, cuando sean apropiados.

No construyas un sistema de autoload excesivamente complejo.

### 8\. ARQUITECTURA DE LA APLICACIÓN

Mantén una separación clara entre:

- Núcleo de la aplicación.
- Controladores.
- Servicios.
- Repositorios.
- Seguridad.
- Configuración.
- Acceso a datos.
- Vistas.
- Recursos públicos.

El punto de entrada público será:

``` text
/html/smw/index.php
```

El código privado deberá estar separado del directorio público siempre que la comprobación de `/data/smw` lo permita.

Utiliza un único punto de entrada para las peticiones web, salvo que exista una justificación técnica clara para otra solución.

El router debe contemplar el prefijo `/smw/` y permitir añadir nuevas rutas sin modificar continuamente el punto de entrada.

Evita duplicar lógica entre controladores.

### 9\. CONFIGURACIÓN Y BASE DE DATOS

Crea un sistema centralizado de configuración.

Debe contemplar, como mínimo:

- Entorno de ejecución.
- URL base.
- Prefijo de instalación `/smw`.
- Parámetros de conexión MySQL.
- Configuración de sesiones.
- Configuración de logs.
- Parámetros de seguridad.

Las credenciales deberán permanecer fuera del directorio público.

No inventes credenciales reales. Utiliza variables o un archivo de configuración privado con valores pendientes de completar.

Implementa una conexión PDO que:

- Utilice excepciones.
- Utilice consultas preparadas.
- Configure correctamente UTF8MB4.
- Evite mostrar información sensible de conexión.
- Gestione los errores de forma controlada.

No es necesario crear todavía todas las tablas funcionales del proyecto. La estructura de base de datos deberá prepararse para futuras migraciones, sin implementar en esta fase usuarios, amistades o misiones.

### 10\. SISTEMA DE MIGRACIONES SIN SSH NI COMPOSER

No dependas de herramientas externas para gestionar el esquema de MySQL.

Cuando se necesiten migraciones en futuras fases, deberán poder ejecutarse mediante:

- Archivos SQL preparados localmente.
- Importación mediante phpMyAdmin, si está disponible en el hosting.
- Instrucciones manuales claras.

En esta fase, crea la estructura organizativa necesaria para futuras migraciones y documenta el procedimiento previsto.

No implementes un ejecutor web de SQL arbitrario.

No habilites mecanismos de instalación accesibles públicamente que puedan permitir modificar la base de datos sin autorización.

### 11\. ROUTER Y RESPUESTAS

Implementa un sistema de rutas sencillo y mantenible.

Debe permitir:

- Definir rutas GET y POST.
- Asociar rutas con controladores.
- Gestionar rutas inexistentes.
- Gestionar errores internos.
- Generar respuestas HTML.
- Generar respuestas JSON cuando sea necesario.
- Trabajar correctamente bajo `/smw/`.

Prepara una estructura que permita incorporar posteriormente `/api/v1` y el panel `/merengue`, pero no implementes todavía sus funcionalidades.

### 12\. PLANTILLAS E INTERFAZ VISUAL

Crea un sistema de plantillas reutilizable.

Implementa:

- Layout principal.
- Cabecera.
- Zona de contenido.
- Pie de página.
- Componentes básicos reutilizables.

La página inicial debe mostrar una primera identidad visual de Super Marta World.

Debe respetar el estilo definido en `0_fase.md`:

- Inspiración en videojuegos clásicos de 16 bits.
- Pixel art.
- Colores vivos.
- Universo de aventuras.
- Diseño original.
- Responsive.
- Adaptado a menores.

No copies personajes, gráficos, sprites, logotipos ni recursos protegidos de Nintendo u otras franquicias.

No conviertas la página inicial en una web administrativa convencional.

El diseño debe transmitir aventura, curiosidad, creatividad y libertad, sin mecanismos de presión emocional ni elementos orientados a generar dependencia.

No implementes todavía registro, login ni funcionalidades sociales.

### 13\. SEGURIDAD

Aplica desde el principio buenas prácticas de seguridad:

- Cookies de sesión `Secure`, `HttpOnly` y `SameSite` cuando corresponda.
- Configuración segura de sesiones.
- Regeneración de identificador de sesión cuando corresponda.
- Protección frente a XSS mediante escape de salida.
- Protección CSRF para formularios que modifiquen estado.
- Consultas preparadas PDO.
- Gestión segura de errores.
- No mostrar trazas ni información interna en producción.
- Separación entre configuración de desarrollo y producción.
- Protección de archivos privados.
- Restricción de acceso a directorios.
- Validación de rutas y parámetros.
- Cabeceras HTTP de seguridad cuando sean compatibles.

No implementes mecanismos de seguridad ficticios ni afirmes que una medida protege frente a amenazas que no cubre.

Documenta las medidas aplicadas y sus limitaciones.

### 14\. GESTIÓN DE ERRORES Y LOGS

Implementa:

- Captura centralizada de excepciones.
- Respuestas de error controladas.
- Página 404.
- Página 500.
- Registro de errores.
- Separación entre errores públicos y detalles internos.

Los logs deben almacenarse fuera del directorio público, preferentemente en:

``` text
/data/smw/storage/logs/
```

No registres contraseñas, tokens, secretos ni información personal innecesaria.

Si no se puede utilizar `/data/smw`, detente y presenta una alternativa segura.

### 15\. ALCANCE EXCLUIDO DE ESTA FASE

No implementes todavía:

- Registro de usuarios.
- Inicio de sesión funcional.
- Recuperación de contraseñas.
- Validación de correo.
- Invitaciones.
- Perfiles.
- Amistades.
- Bloqueos.
- Notificaciones.
- Mundos.
- Misiones.
- Fases.
- Progreso.
- Recompensas.
- Minijuegos.
- Comunicación entre juegos y plataforma.
- Panel de administración funcional.

La arquitectura debe quedar preparada para esas funcionalidades, pero se desarrollarán en sus fases correspondientes.

### 16\. INSPECCIÓN PREVIA OBLIGATORIA

Antes de crear o modificar archivos:

1. Inspecciona el contenido actual de las carpetas relevantes.
2. Identifica si existen archivos o aplicaciones previas.
3. Comprueba la ubicación real de la raíz pública.
4. Verifica la viabilidad de utilizar `/data/smw` desde PHP.
5. Comprueba qué información puede obtenerse sobre la versión y configuración de PHP.
6. Comprueba las restricciones relevantes del hosting.
7. No intentes comprobar la disponibilidad de Composer, SSH o Cron: sabemos que no están disponibles.

No sobrescribas ni elimines nada durante esta inspección.

Si no puedes comprobar algo, indícalo expresamente.

No inventes resultados de comprobaciones.

### 17\. DOCUMENTACIÓN

Crea o actualiza la documentación necesaria:

**README.md**

- Descripción del proyecto.
- Tecnologías.
- Estructura.
- Requisitos.
- Estado actual.

**INSTALL.md**

- Instalación en Arsys.
- Estructura de directorios.
- Despliegue mediante SFTP.
- Configuración inicial.
- Comprobaciones.
- Resolución de problemas.
- Procedimiento de instalación sin SSH, Composer ni Cron.

**ARCHITECTURE.md**

- Arquitectura general.
- Componentes.
- Flujo de peticiones.
- Router.
- Configuración.
- Acceso a datos.

**SECURITY.md**

- Medidas de seguridad implementadas.
- Ubicación de archivos sensibles.
- Configuración de sesiones.
- Gestión de errores.
- Limitaciones conocidas.

**DEVELOPMENT.md**

- Cómo continuar desarrollando.
- Convenciones.
- Organización del código.
- Cómo incorporar nuevos módulos.
- Procedimiento para desplegar cambios mediante SFTP.
- Procedimiento para cambios de esquema MySQL mediante SQL manual.

Mantén también una lista de funcionalidades implementadas y pendientes.

### 18\. PRUEBAS Y CRITERIOS DE ACEPTACIÓN

La Fase 1 se considerará terminada cuando:

- La estructura esté creada y documentada.
- La aplicación funcione bajo `/smw/`.
- El otro dominio siga funcionando sin modificaciones.
- PHP pueda cargar correctamente el núcleo privado.
- La configuración sensible no sea accesible por HTTP.
- La conexión PDO funcione con MySQL 8, si se han facilitado credenciales reales.
- El router resuelva correctamente las rutas.
- La página inicial se muestre correctamente.
- Los recursos CSS y JavaScript carguen bajo el prefijo `/smw/`.
- Los errores se gestionen correctamente.
- Los logs se almacenen fuera de la zona pública.
- Las sesiones tengan una configuración segura.
- Existan instrucciones de instalación y despliegue.
- No haya funcionalidades de fases posteriores implementadas prematuramente.
- El despliegue no requiera Composer, SSH ni Cron.

Ejecuta las pruebas que sean posibles y documenta sus resultados reales.

Distingue entre:

- Verificado.
- No verificado.
- Pendiente de configuración.
- Pendiente de intervención del usuario.

No declares superada una prueba que no hayas ejecutado.

### 19\. FORMA DE TRABAJO

Trabaja de forma ordenada y conservadora.

Antes de modificar archivos, presenta:

1. Resumen de la inspección.
2. Comprobaciones realizadas.
3. Posibles limitaciones.
4. Estructura definitiva propuesta.
5. Archivos que vas a crear.
6. Archivos que vas a modificar.
7. Riesgos y medidas para evitar afectar al otro dominio.

Después, implementa la fase.

Al finalizar, entrega:

1. Resumen de lo implementado.
2. Árbol de archivos definitivo.
3. Código completo de los archivos creados o modificados.
4. Scripts SQL, si los hubiera.
5. Instrucciones concretas para subir los archivos mediante SFTP.
6. Configuración que debo completar.
7. Pruebas ejecutadas y resultados.
8. Problemas pendientes.
9. Documentación generada.
10. Lista de funcionalidades implementadas y pendientes.

Si puedes trabajar directamente sobre los archivos del proyecto, hazlo, pero conserva siempre la posibilidad de recuperar los archivos anteriores.

No te limites a mostrar fragmentos de código cuando debas crear archivos completos.

No avances a la Fase 2 automáticamente.

### 20\. INSTRUCCIÓN FINAL

Comienza leyendo íntegramente `0_fase.md` y realizando la inspección previa del entorno.

No crees ni modifiques archivos hasta haber presentado el resultado de esa inspección y la propuesta concreta de implementación.

Si necesitas alguna intervención mía —credenciales de base de datos, permisos, comprobaciones desde Arsys u otra configuración—, solicita únicamente la información imprescindible en ese momento.

**El objetivo es construir una base técnica sólida, segura y mantenible para que Super Marta World pueda crecer progresivamente sin comprometer el hosting ni las funcionalidades futuras.**