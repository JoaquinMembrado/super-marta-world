# SUPER MARTA WORLD — FASE 2
## Registro, autenticación, perfil, invitaciones y sistema de amistades

### 1. ROL Y CONTEXTO

Actúa como arquitecto de software, desarrollador full-stack senior especializado en PHP 8.4, MySQL 8, seguridad web, privacidad de menores y desarrollo de videojuegos web.

Vamos a continuar el desarrollo de **Super Marta World**, una plataforma web de aventuras.

Debes trabajar directamente sobre el proyecto existente, respetando la arquitectura, los archivos, la infraestructura y las decisiones adoptadas en las fases anteriores.

Dispones de los siguientes documentos de referencia:

- `0_fase.md`: especificación maestra del proyecto.
- `01_Desarrollo_Infraestructura.md`: especificación de la fase de infraestructura y su despliegue.

Debes consultar ambos documentos antes de comenzar.

La Fase 0 establece la visión general del proyecto y sus principios de diseño. La Fase 1 establece la infraestructura que ya se ha desarrollado e instalado.

**No debes reconstruir la infraestructura. Debes continuar desarrollando sobre ella.**

---

### 2. ENTORNO REAL Y RESTRICCIONES

El proyecto está alojado en Arsys, en un hosting convencional.

Características del entorno:

- PHP 8.4.
- MySQL 8.
- Apache.
- HTTPS.
- SFTP.
- Sin Composer.
- Sin SSH.
- Sin Cron.
- Sin Node.js en producción.
- Sin Docker.
- Sin Redis.
- Sin WebSockets.
- Sin procesos permanentes.

### 2.1. Ubicación del proyecto

La ubicación definitiva del proyecto es dentro del directorio `/html`.

Toda la aplicación está alojada en dicho directorio, incluyendo los componentes que anteriormente se contemplaban como privados.

No presupongas que existe o que puede utilizarse `/data/smw`.

Antes de modificar nada:

1. Inspecciona la estructura real del proyecto.
2. Identifica el punto de entrada.
3. Identifica el router existente.
4. Identifica la configuración.
5. Identifica cómo se accede a MySQL.
6. Identifica las sesiones.
7. Identifica los mecanismos de seguridad existentes.
8. Identifica las plantillas y el sistema visual.
9. Identifica las rutas actuales.
10. Comprueba cómo se están protegiendo los archivos sensibles dentro de `/html`.

La ubicación actual de los archivos es la realidad del despliegue. No propongas trasladar toda la aplicación a otra carpeta ni reconstruir la infraestructura.

### 2.2. Seguridad de archivos

Dado que los archivos del proyecto están dentro de `/html`, debes analizar cuidadosamente la separación entre archivos accesibles mediante HTTP y archivos que únicamente deben poder utilizarse internamente desde PHP.

Los archivos que contengan:

- Configuración.
- Credenciales.
- Secretos.
- Logs.
- Datos internos.
- Tokens.
- Archivos de instalación.
- Scripts SQL.
- Documentación interna.
- Código que no deba ejecutarse o consultarse directamente.
- Recursos de administración no públicos.

Deberán estar protegidos frente al acceso directo mediante HTTP.

Utiliza los mecanismos compatibles con Apache y el hosting actual, preferentemente reglas locales de `.htaccess`, sin afectar a otros dominios o aplicaciones.

No modifiques `/html/.htaccess` ni configuraciones generales del hosting.

No crees reglas que afecten a otros proyectos.

No confíes exclusivamente en ocultar archivos mediante nombres, rutas poco conocidas o enlaces no visibles.

Si la estructura actual no permite garantizar una protección razonable, identifica el problema y propón una solución antes de implementarla.

---

### 3. OBJETIVO DE ESTA FASE

Implementar de forma funcional los siguientes módulos:

1. Registro de nuevos jugadores mediante invitación.
2. Verificación del correo electrónico.
3. Inicio y cierre de sesión.
4. Recuperación y cambio de contraseña.
5. Gestión de sesiones.
6. Perfil de usuario.
7. ID único de jugador.
8. Generación y gestión de invitaciones.
9. Búsqueda de jugadores.
10. Solicitudes de amistad.
11. Gestión de amistades.
12. Bloqueo de usuarios.
13. Notificaciones internas relacionadas con estas funcionalidades.
14. Interfaz visual integrada en Super Marta World.
15. Base de datos correspondiente.
16. Pruebas y documentación.

No desarrolles todavía el mapa, misiones, minijuegos, progreso, recompensas ni panel de administración completo.

Esta fase debe dejar el sistema de usuarios y relaciones sociales funcionando realmente.

---

### 4. PRINCIPIOS DE DESARROLLO

#### 4.1. Continuidad

Reutiliza los componentes existentes.

No crees una segunda arquitectura paralela.

No dupliques:

- Conexiones PDO.
- Routers.
- Sistemas de sesión.
- Sistemas de autenticación.
- Plantillas.
- Helpers.
- Mecanismos de configuración.
- Sistemas de seguridad.

Si necesitas ampliar un componente existente, hazlo de forma modular y compatible con el resto del proyecto.

#### 4.2. Desarrollo real

No quiero:

- Maquetas.
- Formularios sin funcionalidad.
- Datos ficticios.
- Funciones simuladas.
- Botones decorativos.
- Validaciones únicamente en JavaScript.
- Sistemas que aparenten funcionar sin persistencia real.

Las funcionalidades deberán implementarse con PHP y MySQL, con validación en servidor.

#### 4.3. Conservación

Antes de modificar un archivo:

- Inspecciona su contenido.
- Comprueba qué funciones realiza.
- Identifica sus dependencias.
- Evita sobrescribirlo innecesariamente.

No elimines archivos.

No reconstruyas la página inicial si no es necesario.

No modifiques funcionalidades que no pertenezcan a esta fase.

---

# 5. SISTEMA DE REGISTRO

## 5.1. Flujo de registro

El registro únicamente estará permitido mediante un código de invitación válido.

El formulario deberá incluir:

- Nickname.
- Correo electrónico.
- Contraseña.
- Confirmación de contraseña.
- Código de invitación.

El registro deberá ser intuitivo, visualmente atractivo y adaptado a dispositivos móviles.

## 5.2. Validaciones

Validar en servidor:

- Nickname obligatorio.
- Longitud mínima y máxima del nickname.
- Caracteres permitidos.
- Normalización del nickname.
- Nickname no duplicado.
- Correo válido.
- Correo no duplicado.
- Contraseña suficientemente segura.
- Confirmación de contraseña.
- Código de invitación válido.
- Código activo.
- Código no revocado.
- Código no caducado.
- Código con usos disponibles.
- Invitador existente y válido.
- Restricciones aplicables a la invitación.

Utiliza mensajes de error comprensibles.

No reveles innecesariamente si una cuenta o correo ya existe cuando esa información pueda facilitar abusos.

Define una política coherente para el tratamiento de nicknames, incluyendo caracteres especiales, espacios y comparaciones.

## 5.3. Registro transaccional

El proceso de registro deberá realizarse de forma segura.

Cuando se complete un registro:

1. Validar la invitación.
2. Validar los datos.
3. Crear la cuenta.
4. Generar el ID único de jugador.
5. Registrar la relación con el invitador.
6. Registrar el uso de la invitación.
7. Actualizar los usos de la invitación.
8. Crear el token de verificación.
9. Registrar el estado de la cuenta.

Estas operaciones deberán realizarse mediante transacciones MySQL cuando corresponda.

Evitar que dos registros simultáneos puedan consumir indebidamente los usos disponibles de una invitación.

No permitir inconsistencias entre el número de usos y los registros de invitación.

No establecer automáticamente una amistad entre invitador e invitado.

La relación de invitación es independiente de la amistad.

---

# 6. SISTEMA DE VERIFICACIÓN DEL CORREO

## 6.1. Verificación

Tras completar el registro:

- El usuario deberá quedar pendiente de verificación.
- Se deberá generar un token aleatorio criptográficamente seguro.
- Se deberá enviar un correo de verificación.
- El token deberá almacenarse de forma segura.
- El enlace deberá tener caducidad.
- El token no deberá almacenarse en texto plano.
- El servidor deberá validar el token.
- El token deberá ser de un único uso.
- La verificación deberá invalidar el token utilizado.

No permitir que un usuario no verificado acceda a las funcionalidades protegidas del juego.

Define claramente qué páginas pueden consultarse sin verificar el correo.

## 6.2. Reenvío

Implementa un mecanismo de reenvío del correo de verificación.

Debe:

- Aplicar limitación de peticiones.
- Evitar abusos.
- No permitir generación ilimitada de correos.
- Gestionar tokens anteriores de forma coherente.
- Proporcionar una respuesta clara.

## 6.3. SMTP

Reutiliza el sistema SMTP existente si ya está implementado.

Si todavía no existe una configuración SMTP funcional:

- No inventes credenciales.
- No simules el envío.
- Implementa el mecanismo de envío si la arquitectura lo permite.
- Deja claramente identificada la configuración pendiente.
- Documenta qué parámetros debo configurar.

El correo deberá tener un diseño coherente con Super Marta World.

No incluir contraseñas en correos.

---

# 7. SISTEMA DE AUTENTICACIÓN

## 7.1. Inicio de sesión

El inicio de sesión deberá permitir autenticarse mediante:

- Correo electrónico.
- Contraseña.

Implementa:

- Validación de datos.
- Autenticación segura.
- Mensajes de error adecuados.
- Protección contra fuerza bruta.
- Limitación de intentos.
- Gestión de sesiones.
- Regeneración del identificador de sesión.
- Cierre de sesión.
- Control de acceso.

## 7.2. Seguridad de contraseñas

Utiliza:

- Argon2id si está disponible.
- Bcrypt como alternativa.

Utiliza las funciones nativas de PHP para hashing y verificación.

No almacenar contraseñas en texto plano.

No almacenar contraseñas reversibles.

No enviar contraseñas por correo.

No implementar algoritmos criptográficos propios.

## 7.3. Protección de login

Implementa medidas razonables contra:

- Fuerza bruta.
- Credential stuffing.
- Enumeración de cuentas.
- Abuso de formularios.
- Intentos automatizados.
- Reutilización de sesiones.
- CSRF.

Debido a la ausencia de Cron, la gestión de limitación de intentos deberá utilizar un mecanismo compatible con el hosting.

Diseña una solución que no dependa de procesos periódicos.

Los límites deberán ser configurables.

## 7.4. Sesiones

Reutiliza el sistema de sesiones de la infraestructura.

Implementa o verifica:

- Cookies Secure.
- HttpOnly.
- SameSite.
- Regeneración de identificador.
- Expiración.
- Cierre de sesión.
- Protección frente a fijación de sesiones.
- Control de sesiones autenticadas.
- Protección de las operaciones sensibles.

No permitas que una sesión anónima pueda convertirse en una sesión autenticada sin regeneración de identificador.

---

# 8. RECUPERACIÓN DE CONTRASEÑA

Implementa un flujo completo.

## 8.1. Solicitud

El usuario podrá solicitar la recuperación de su contraseña utilizando su correo electrónico.

El sistema deberá:

- Mostrar una respuesta genérica.
- Evitar revelar si el correo está registrado.
- Generar un token seguro.
- Almacenar el hash del token.
- Establecer caducidad.
- Limitar las solicitudes.
- Enviar el correo si la cuenta existe y corresponde.

## 8.2. Restablecimiento

El enlace permitirá:

- Validar el token.
- Comprobar la caducidad.
- Comprobar que no se ha utilizado.
- Establecer una nueva contraseña.
- Invalidar el token.
- Invalidar tokens de recuperación anteriores cuando corresponda.
- Invalidar sesiones anteriores cuando sea viable y coherente con la arquitectura.

La contraseña deberá almacenarse utilizando el mecanismo seguro de hashing establecido.

No enviar la contraseña por correo.

---

# 9. ID ÚNICO DE JUGADOR

Cada jugador dispondrá de un identificador público único.

Formato orientativo:

`SMW-7K4P9X`

Define un formato definitivo adecuado.

El ID deberá:

- Ser único.
- Ser permanente.
- No ser modificable por el usuario.
- No revelar información personal.
- No utilizar directamente el ID autoincremental de MySQL.
- Ser suficientemente difícil de enumerar.
- Permitir localizar jugadores.
- Ser fácil de copiar.

Genera el identificador de forma segura.

Comprueba la unicidad en base de datos.

Incluye el identificador en el perfil.

Incluye un botón para copiarlo.

Proporciona una confirmación visual al copiar.

---

# 10. SISTEMA DE INVITACIONES

## 10.1. Concepto

Cada usuario podrá generar códigos de invitación para que otros jugadores puedan registrarse.

Las invitaciones estarán vinculadas a su creador.

La invitación no establecerá automáticamente una amistad.

## 10.2. Generación

Implementa un sistema de generación de códigos seguros.

Cada invitación deberá contemplar:

- Código.
- Usuario creador.
- Fecha de creación.
- Fecha de caducidad opcional.
- Número máximo de usos.
- Usos realizados.
- Estado.
- Fecha de revocación.
- Usuarios que la han utilizado.

No utilizar códigos previsibles.

## 10.3. Configuración

Permitir que las reglas sean configurables desde el sistema, sin modificar código para cada cambio.

Como mínimo:

- Número máximo de invitaciones que puede generar un usuario.
- Número máximo de usos por invitación.
- Caducidad.
- Invitaciones de un único uso.
- Invitaciones de múltiples usos.
- Revocación.

Define valores iniciales prudentes.

No permitas que un usuario pueda modificar las reglas globales.

## 10.4. Interfaz

En el perfil deberá existir una sección de invitaciones.

El usuario podrá:

- Generar una invitación.
- Consultar sus invitaciones.
- Copiar el código.
- Consultar el estado.
- Consultar usos.
- Consultar caducidad.
- Consultar los jugadores registrados mediante sus invitaciones.
- Revocar códigos cuando corresponda.

El diseño deberá permitir utilizar cómodamente esta sección desde móvil.

## 10.5. Revocación

Implementa la revocación de invitaciones.

La revocación deberá impedir nuevos usos.

No deberá eliminar los registros históricos de los usuarios que ya se hayan registrado.

---

# 11. PERFIL DE USUARIO

## 11.1. Perfil propio

Desarrolla un perfil funcional.

Debe mostrar:

- Avatar.
- Nickname.
- ID de jugador.
- Fecha de registro.
- Información de perfil permitida.
- Estado de verificación, si resulta necesario.
- Resumen básico del perfil.

No anticipes funcionalidades de progreso o misiones que todavía no existen.

Deja preparada la estructura para incorporar posteriormente:

- Progreso.
- Misiones.
- Logros.
- Objetos.
- Recompensas.
- Mundos.

No simules datos de estas funcionalidades.

## 11.2. Edición

Permite editar:

- Nickname.
- Avatar.
- Edad, si se mantiene este campo en el modelo de usuario.

Define claramente las restricciones de modificación.

El ID de jugador no se podrá modificar.

El correo electrónico no se podrá modificar directamente sin un proceso de verificación específico.

Si el cambio de correo no se implementa en esta fase, deja la funcionalidad fuera de la interfaz y documenta la limitación.

## 11.3. Avatares

Implementa un sistema de avatar seguro.

Prioriza inicialmente una selección de avatares originales de Super Marta World, si resulta viable.

La selección de avatares predeterminados es preferible a permitir subida libre de imágenes en la primera implementación, siempre que no comprometa los requisitos del proyecto.

Si implementas subida de imágenes:

- Validar el MIME real.
- Validar extensión.
- Validar dimensiones.
- Limitar tamaño.
- Renombrar archivos.
- Evitar ejecución.
- Evitar SVG no sanitizados.
- Evitar rutas manipulables.
- Utilizar almacenamiento protegido.
- No confiar en el nombre del archivo enviado.
- No confiar únicamente en el MIME enviado por el navegador.

No permitir subir archivos ejecutables.

## 11.4. Perfil público

El perfil público de otros usuarios mostrará exclusivamente:

- Nickname.
- Avatar.
- ID de jugador.
- Información de perfil expresamente autorizada.

No mostrar:

- Correo electrónico.
- Contraseñas.
- Tokens.
- Edad por defecto.
- Información privada.
- Datos de autenticación.
- Información de seguridad.
- Historial de acceso.
- Datos innecesarios.

La privacidad deberá ser la configuración predeterminada.

---

# 12. SISTEMA DE AMISTADES

## 12.1. Buscar jugadores

Permite buscar jugadores exclusivamente mediante su ID único de jugador.

No habilites búsqueda por correo electrónico.

No habilites búsquedas masivas.

No permitas enumerar usuarios mediante consultas automatizadas.

Implementa limitación de peticiones.

El resultado de búsqueda deberá mostrar:

- Avatar.
- Nickname.
- ID de jugador.
- Estado de relación.

Estados posibles:

- Sin relación.
- Solicitud enviada.
- Solicitud recibida.
- Amigos.
- Bloqueado, cuando sea necesario para la interfaz del propio usuario.

## 12.2. Solicitud de amistad

Desde el perfil de otro jugador, se podrá enviar una solicitud.

La solicitud deberá persistir en MySQL.

Debe registrar:

- Usuario remitente.
- Usuario destinatario.
- Fecha de creación.
- Estado.
- Fecha de respuesta.

Estados:

- Pendiente.
- Aceptada.
- Rechazada.
- Cancelada.

## 12.3. Validaciones

El servidor deberá impedir:

- Solicitudes a uno mismo.
- Solicitudes duplicadas.
- Solicitudes redundantes.
- Solicitudes cuando ya existe amistad.
- Solicitudes a usuarios bloqueados.
- Solicitudes entre usuarios bloqueados.
- Solicitudes pendientes equivalentes.
- Solicitudes inconsistentes.
- Manipulación del estado mediante peticiones directas.

Define correctamente qué ocurre cuando ya existe una solicitud en sentido contrario.

No permitas crear dos solicitudes pendientes entre las mismas personas en sentidos opuestos.

Cuando exista una solicitud pendiente del otro jugador, proporciona una solución coherente: aceptar la solicitud existente o permitir gestionar la situación sin duplicar registros.

## 12.4. Aceptación

El destinatario podrá:

- Aceptar.
- Rechazar.

Al aceptar:

1. Validar la solicitud.
2. Comprobar que sigue pendiente.
3. Comprobar bloqueos.
4. Crear la amistad.
5. Actualizar el estado.
6. Registrar la fecha.
7. Notificar al remitente.

Las operaciones deberán ser transaccionales.

La amistad deberá ser bidireccional.

No almacenes dos relaciones independientes para representar la misma amistad.

Utiliza un orden canónico de los identificadores de usuario en la tabla de amistades.

## 12.5. Gestión

Los usuarios podrán:

- Consultar sus amigos.
- Consultar perfiles.
- Eliminar amigos.
- Consultar solicitudes recibidas.
- Aceptar solicitudes.
- Rechazar solicitudes.
- Consultar solicitudes enviadas.
- Cancelar solicitudes pendientes.

## 12.6. Eliminar amistad

Implementa la eliminación de amistad.

La eliminación deberá:

- Eliminar o desactivar correctamente la relación.
- Mantener coherencia con el sistema.
- No afectar a otras amistades.
- Evitar duplicados posteriores.
- Gestionar correctamente solicitudes existentes.

Define si tras eliminar una amistad se permite volver a enviar solicitudes.

Documenta la decisión.

## 12.7. Bloqueos

Permite bloquear usuarios.

Un bloqueo deberá impedir:

- Enviar solicitudes.
- Recibir solicitudes del usuario bloqueado.
- Crear nuevas relaciones.
- Mantener solicitudes pendientes incompatibles.
- Generar interacciones sociales entre ambos.

Define qué sucede con la amistad existente.

Preferencia: al bloquear, la amistad deberá desaparecer y las solicitudes pendientes entre ambas personas deberán invalidarse.

El desbloqueo no deberá restaurar automáticamente una amistad anterior.

El usuario podrá consultar y gestionar su lista de bloqueados.

No permitas que el usuario bloqueado reciba información innecesaria sobre quién lo bloqueó.

---

# 13. INTERFAZ Y EXPERIENCIA DE USUARIO

## 13.1. Diseño

Mantén la identidad visual de Super Marta World.

Inspiración:

- Videojuegos clásicos de 16 bits.
- Pixel art original.
- Aventuras.
- Fantasía.
- Exploración.
- Colores vivos.
- Personajes originales.
- Elementos visuales propios.

No copies personajes, sprites, logotipos o recursos protegidos de franquicias comerciales.

La interfaz debe ser:

- Intuitiva.
- Responsive.
- Accesible.
- Atractiva.
- Adaptada a menores.
- Fácil de utilizar con teclado.
- Fácil de utilizar en móvil.

No conviertas el perfil en un panel administrativo.

## 13.2. Navegación

Una vez autenticado, la navegación deberá permitir acceder claramente a:

- Mundo.
- Mi perfil.
- Amigos.
- Solicitudes.
- Invitaciones.
- Notificaciones.
- Cerrar sesión.

El menú deberá adaptarse a móviles.

No implementes enlaces a páginas inexistentes.

Si alguna sección todavía no está desarrollada, no debe aparentar estar funcional.

## 13.3. Perfil

Diseña el perfil como una ficha dentro del universo del juego.

Debe permitir acceder claramente a:

- Datos del jugador.
- ID.
- Edición.
- Amigos.
- Solicitudes.
- Invitaciones.
- Bloqueos.

## 13.4. Amigos

Desarrolla una interfaz visual para:

- Buscar jugadores.
- Mostrar resultados.
- Enviar solicitudes.
- Consultar amigos.
- Gestionar solicitudes.
- Bloquear.
- Eliminar amistad.

Evita interfaces excesivamente complejas.

---

# 14. NOTIFICACIONES INTERNAS

Implementa un sistema de notificaciones para las funcionalidades de esta fase.

Como mínimo:

- Solicitud de amistad recibida.
- Solicitud aceptada.
- Invitación utilizada.
- Invitación revocada, cuando resulte relevante para el usuario.

Las notificaciones deberán:

- Persistir en MySQL.
- Estar vinculadas a un usuario.
- Registrar fecha.
- Tener estado de lectura.
- Poder marcarse como leídas.
- Mostrar información contextual.
- Evitar duplicados innecesarios.

No implementes chat ni mensajería privada.

No implementes notificaciones push.

Las notificaciones deberán ser discretas.

No deben generar presión por conectarse, responder o interactuar.

No utilices mensajes de culpabilidad, insistencia o manipulación emocional.

---

# 15. PRIVACIDAD Y BIENESTAR

La plataforma está dirigida potencialmente a menores.

La privacidad deberá prevalecer sobre la funcionalidad social.

Implementa privacidad por defecto y minimización de datos.

No desarrolles:

- Chat abierto.
- Mensajería privada.
- Mensajes anónimos.
- Sistemas de presión social.
- Rankings sociales.
- Recompensas por contacto personal.
- Seguimiento emocional.
- Cuestionarios sobre relaciones familiares.
- Mecánicas de obligación de interacción.
- Penalizaciones por inactividad.
- Alertas insistentes.
- Mecánicas de dependencia.
- Mensajes indirectos dirigidos a un menor mediante personajes del juego.

Las amistades deben ser voluntarias.

Las solicitudes podrán ignorarse, rechazarse o cancelarse sin penalización.

La eliminación de una amistad no deberá generar mensajes culpabilizadores.

No diseñes mecanismos para conseguir que un jugador se conecte, acepte solicitudes o interactúe con otro jugador.

No utilices el sistema social para influir en sentimientos personales.

El juego deberá poder disfrutarse independientemente de las relaciones personales del jugador.

Respeta íntegramente el apartado 29 de la especificación maestra.

---

# 16. BASE DE DATOS

Inspecciona la base de datos y el esquema existentes antes de crear tablas.

No destruyas datos.

No sobrescribas tablas.

No cambies la estructura existente sin justificarlo.

Prepara un script SQL independiente para esta fase, compatible con MySQL 8.

El script deberá poder importarse mediante phpMyAdmin.

Utiliza:

- InnoDB.
- UTF8MB4.
- Claves primarias.
- Claves foráneas.
- Índices.
- Restricciones de unicidad.
- Transacciones.
- Tipos de datos adecuados.

## 16.1. Usuarios

Implementa o adapta la tabla de usuarios.

Debe contemplar como mínimo:

- ID interno.
- ID público de jugador.
- Nickname.
- Nickname normalizado, si resulta necesario.
- Correo.
- Correo normalizado, si resulta necesario.
- Hash de contraseña.
- Edad, si se mantiene.
- Avatar.
- Estado de cuenta.
- Fecha de verificación.
- Fecha de creación.
- Fecha de actualización.
- Último acceso.

No duplicar información innecesariamente.

## 16.2. Verificación de correo

Tabla de tokens:

- ID.
- Usuario.
- Hash del token.
- Fecha de creación.
- Fecha de caducidad.
- Fecha de uso.

## 16.3. Recuperación de contraseña

Tabla:

- ID.
- Usuario.
- Hash del token.
- Fecha de creación.
- Fecha de caducidad.
- Fecha de uso.

## 16.4. Invitaciones

Tabla:

- ID.
- Hash del código, cuando corresponda.
- Código o mecanismo de presentación seguro.
- Usuario creador.
- Usos máximos.
- Usos realizados.
- Fecha de creación.
- Caducidad.
- Estado.
- Fecha de revocación.

## 16.5. Usos de invitaciones

Tabla:

- ID.
- Invitación.
- Usuario invitado.
- Usuario invitador.
- Fecha de uso.

## 16.6. Solicitudes de amistad

Tabla:

- ID.
- Remitente.
- Destinatario.
- Estado.
- Fecha de creación.
- Fecha de actualización.
- Fecha de respuesta.

## 16.7. Amistades

Tabla:

- ID.
- Usuario A.
- Usuario B.
- Fecha de creación.

Los usuarios deberán almacenarse en orden canónico.

Establece restricciones para evitar duplicados.

## 16.8. Bloqueos

Tabla:

- ID.
- Usuario bloqueador.
- Usuario bloqueado.
- Fecha de creación.

## 16.9. Notificaciones

Tabla:

- ID.
- Usuario destinatario.
- Tipo.
- Datos necesarios para contextualizar la notificación.
- Fecha.
- Estado de lectura.

Evita almacenar datos sensibles innecesarios.

## 16.10. Limitación de peticiones

Diseña una estructura compatible con el hosting para limitar:

- Login.
- Recuperación de contraseña.
- Verificación de correo.
- Búsqueda de jugadores.
- Generación de invitaciones.
- Solicitudes de amistad.

No dependas de Cron.

## 16.11. Auditoría

Si la arquitectura existente dispone de auditoría, reutilízala.

Si no, incorpora un mecanismo razonable para registrar acciones críticas, especialmente bloqueos, operaciones relevantes de seguridad y cambios sensibles.

No almacenes:

- Contraseñas.
- Tokens completos.
- Secretos.
- Datos innecesarios.

---

# 17. API Y CONTROLADORES

Integra las funcionalidades en el sistema de rutas existente.

No crees un router paralelo.

Implementa rutas coherentes para:

### Autenticación

- Registro.
- Verificación.
- Reenvío de verificación.
- Login.
- Logout.
- Recuperación.
- Restablecimiento.

### Perfil

- Consulta del perfil propio.
- Edición.
- Cambio de avatar.
- Consulta de perfil público.

### Invitaciones

- Generación.
- Consulta.
- Revocación.
- Historial.

### Amistades

- Búsqueda.
- Envío.
- Aceptación.
- Rechazo.
- Cancelación.
- Consulta.
- Eliminación.

### Bloqueos

- Bloquear.
- Desbloquear.
- Consultar lista.

### Notificaciones

- Consulta.
- Marcar como leída.

Define claramente las rutas y métodos HTTP.

Utiliza GET para consultas y POST para operaciones que modifican estado, salvo que la arquitectura existente contemple otro mecanismo seguro.

No permitas operaciones sensibles mediante enlaces GET.

Todas las operaciones autenticadas que modifiquen estado deberán disponer de protección CSRF.

Las API deberán validar:

- Sesión.
- Permisos.
- Datos.
- Estado.
- CSRF.
- Limitación de peticiones.

No confiar en datos proporcionados por el navegador.

---

# 18. SEGURIDAD

Implementa y verifica:

- SQL injection.
- XSS.
- CSRF.
- Protección de sesiones.
- Cookies seguras.
- Fuerza bruta.
- Credential stuffing.
- Enumeración de cuentas.
- Validación de entradas.
- Escape de salidas.
- Control de permisos.
- Rate limiting.
- Tokens seguros.
- Hashes de tokens.
- Protección de invitaciones.
- Protección de archivos.
- Protección de rutas.
- Protección de operaciones sensibles.
- Protección contra manipulación de parámetros.
- Protección contra duplicación de solicitudes.
- Protección contra condiciones de carrera.

Utiliza PDO y consultas preparadas.

Utiliza transacciones cuando corresponda.

No confíes en la validación del cliente.

No confíes en campos ocultos.

No confíes en estados enviados por JavaScript.

No utilices mecanismos criptográficos propios.

No expongas errores SQL.

No expongas rutas internas.

No expongas credenciales.

No expongas tokens.

No afirmes que una medida protege frente a amenazas que realmente no cubre.

Documenta las limitaciones de seguridad.

---

# 19. COMPATIBILIDAD CON EL HOSTING

Todas las funcionalidades deberán ser compatibles con:

- PHP 8.4.
- MySQL 8.
- Apache.
- HTTPS.
- Hosting compartido.
- SFTP.

No dependas de:

- Composer.
- SSH.
- Cron.
- Node.js.
- Redis.
- Docker.
- WebSockets.
- Procesos permanentes.
- Servicios externos obligatorios.

Utiliza PHP nativo y las dependencias ya presentes.

No introduzcas dependencias que obliguen a modificar la infraestructura.

Si alguna funcionalidad requiere una capacidad no disponible, explica el problema y plantea una solución compatible.

---

# 20. MIGRACIÓN DE BASE DE DATOS

Antes de implementar:

1. Inspecciona el esquema actual.
2. Comprueba si existen tablas.
3. Identifica las tablas que ya se hayan creado.
4. Comprueba si existen datos.
5. Identifica conflictos.
6. Diseña los cambios necesarios.

Genera un archivo SQL independiente.

El archivo deberá:

- Ser compatible con MySQL 8.
- Poder ejecutarse desde phpMyAdmin.
- Crear únicamente las tablas y estructuras necesarias.
- No eliminar tablas.
- No eliminar datos.
- No sobrescribir estructuras existentes sin justificación.
- Incluir índices.
- Incluir restricciones.
- Incluir claves foráneas.
- Mantener la compatibilidad con las fases posteriores.

Si necesitas modificar una estructura existente, documenta exactamente el cambio y su impacto.

No implementes un ejecutor SQL web.

No habilites una ruta pública de instalación.

---

# 21. PRUEBAS

Realiza pruebas reales siempre que sea posible.

## 21.1. Registro

- Registro válido.
- Registro sin invitación.
- Invitación inválida.
- Invitación caducada.
- Invitación revocada.
- Invitación agotada.
- Invitación de múltiples usos.
- Nickname duplicado.
- Correo duplicado.
- Contraseña inválida.
- Confirmación incorrecta.
- Registro simultáneo.
- Consistencia de invitaciones.
- Generación de ID único.

## 21.2. Verificación

- Token válido.
- Token inválido.
- Token caducado.
- Token reutilizado.
- Reenvío.
- Limitación de peticiones.
- Acceso de usuario no verificado.

## 21.3. Login

- Login válido.
- Login inválido.
- Usuario no verificado.
- Limitación de intentos.
- Sesión.
- Regeneración de sesión.
- Logout.
- Acceso no autorizado.
- CSRF.

## 21.4. Recuperación

- Solicitud válida.
- Solicitud para correo inexistente.
- Token válido.
- Token inválido.
- Token caducado.
- Token reutilizado.
- Limitación de peticiones.
- Cambio de contraseña.
- Invalidación de tokens.

## 21.5. Perfil

- Consulta.
- Edición.
- Nickname duplicado.
- Validación.
- Avatar.
- Privacidad.
- ID no modificable.

## 21.6. Amistades

- Búsqueda válida.
- ID inexistente.
- Solicitud válida.
- Solicitud duplicada.
- Solicitud a uno mismo.
- Solicitud en sentido contrario.
- Aceptación.
- Rechazo.
- Cancelación.
- Eliminación.
- Bloqueo.
- Desbloqueo.
- Solicitudes entre usuarios bloqueados.
- Duplicación.
- Manipulación de peticiones.

## 21.7. Invitaciones

- Generación.
- Uso.
- Consulta.
- Revocación.
- Caducidad.
- Limitación.
- Consistencia.

## 21.8. Seguridad

- CSRF.
- XSS.
- SQL injection.
- Control de permisos.
- Acceso directo a archivos.
- Manipulación de parámetros.
- Sesiones.
- Tokens.
- Rate limiting.

No declares realizadas pruebas que no hayas ejecutado.

Distingue claramente entre:

- Verificado.
- No verificado.
- Pendiente.
- Requiere intervención.

---

# 22. DOCUMENTACIÓN

Actualiza o crea la documentación de esta fase.

### AUTHENTICATION.md

Documenta:

- Registro.
- Login.
- Verificación.
- Recuperación.
- Sesiones.
- Seguridad.

### USERS.md

Documenta:

- Perfil.
- ID de jugador.
- Edición.
- Privacidad.
- Avatares.

### FRIENDS.md

Documenta:

- Búsqueda.
- Solicitudes.
- Aceptación.
- Rechazo.
- Cancelación.
- Eliminación.
- Bloqueos.

### INVITATIONS.md

Documenta:

- Generación.
- Reglas.
- Usos.
- Caducidad.
- Revocación.
- Registro mediante invitación.

### DATABASE.md

Documenta:

- Tablas.
- Relaciones.
- Índices.
- Restricciones.
- Migración.
- Esquema.

### SECURITY.md

Actualiza las medidas implementadas y las limitaciones.

### README.md

Actualiza el estado del proyecto.

### CHANGELOG.md

Añade los cambios de esta fase.

La documentación deberá reflejar el código realmente implementado.

No documentes funcionalidades inexistentes como si estuvieran terminadas.

---

# 23. FORMA DE TRABAJO

Trabaja de forma ordenada.

## Paso 1. Inspección

Antes de modificar archivos:

- Lee los documentos de referencia.
- Inspecciona la estructura.
- Inspecciona el código.
- Inspecciona el sistema de rutas.
- Inspecciona la configuración.
- Inspecciona la base de datos.
- Inspecciona las sesiones.
- Inspecciona los sistemas de seguridad.
- Inspecciona el diseño actual.
- Inspecciona los archivos que se vayan a modificar.

No modifiques archivos todavía.

## Paso 2. Presentación del plan

Antes de implementar, presenta:

1. Resumen de la infraestructura actual.
2. Arquitectura existente que vas a reutilizar.
3. Estado actual de la base de datos.
4. Estructura propuesta para esta fase.
5. Archivos que vas a crear.
6. Archivos que vas a modificar.
7. Tablas que vas a crear.
8. Rutas que vas a incorporar.
9. Medidas de seguridad.
10. Posibles riesgos.
11. Compatibilidad con el hosting.
12. Plan de pruebas.

No vuelvas a diseñar la infraestructura general.

## Paso 3. Implementación

Una vez realizado el análisis, implementa esta fase.

Si puedes trabajar directamente sobre los archivos, hazlo.

No te limites a presentar fragmentos de código.

Crea los archivos completos necesarios.

No sobrescribas archivos sin inspeccionarlos.

No elimines archivos.

No modifiques archivos ajenos a Super Marta World.

No modifiques `/html/.htaccess`.

## Paso 4. Pruebas

Realiza las pruebas que sean posibles.

Documenta resultados reales.

Si alguna prueba requiere acceso al hosting, SMTP, navegador o base de datos real y no puedes ejecutarla, indica claramente qué debo hacer.

## Paso 5. Entrega

Al finalizar, entrega:

1. Resumen de lo implementado.
2. Árbol de archivos.
3. Archivos creados.
4. Archivos modificados.
5. SQL de migración.
6. Instrucciones de importación.
7. Instrucciones SFTP.
8. Configuración pendiente.
9. Pruebas ejecutadas.
10. Resultados.
11. Problemas pendientes.
12. Documentación.
13. Funcionalidades implementadas.
14. Funcionalidades pendientes.
15. Procedimiento para comprobar el funcionamiento desde el navegador.

No avances automáticamente a la siguiente fase.

---

# 24. CRITERIO DE ACEPTACIÓN

La Fase 2 se considerará completada cuando:

- El registro mediante invitación funcione.
- La invitación se gestione correctamente.
- El correo de verificación funcione, si SMTP está configurado.
- La verificación sea segura.
- El login funcione.
- El logout funcione.
- La recuperación de contraseña funcione.
- Las sesiones estén protegidas.
- El perfil funcione.
- El ID de jugador sea único.
- El perfil público respete la privacidad.
- Las invitaciones funcionen.
- La búsqueda de jugadores funcione mediante ID.
- Las solicitudes de amistad funcionen.
- La aceptación funcione.
- El rechazo funcione.
- La cancelación funcione.
- La eliminación de amistades funcione.
- Los bloqueos funcionen.
- Las notificaciones funcionen.
- Los datos persistan en MySQL.
- Los formularios se validen en servidor.
- La aplicación funcione bajo la ruta actual del proyecto.
- No se haya alterado la infraestructura innecesariamente.
- No se haya afectado a otros dominios.
- No se requiera Composer, SSH ni Cron.
- La documentación esté actualizada.

---

# 25. INSTRUCCIÓN FINAL

Comienza por inspeccionar íntegramente el proyecto existente y los documentos de referencia.

La infraestructura ya está instalada.

La ubicación definitiva del proyecto está dentro de `/html`.

No reconstruyas la infraestructura.

No cambies la ubicación del proyecto.

No modifiques otros dominios.

No implementes funcionalidades de fases posteriores.

No modifiques archivos hasta presentar la inspección y el plan de implementación.

Desarrolla una solución funcional, modular, segura, mantenible y compatible con el hosting actual.

**Super Marta World debe crecer como un universo de aventuras, no como una red social convencional. La seguridad, la autonomía y el bienestar de los menores prevalecerán sobre cualquier objetivo de interacción o participación.**