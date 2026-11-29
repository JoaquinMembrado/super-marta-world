# SUPER MARTA WORLD — ESPECIFICACIÓN MAESTRA DE DESARROLLO

## 0. ROL DE LA IA

Actúa como arquitecto de software, desarrollador full-stack senior, diseñador UX/UI especializado en videojuegos retro y especialista en seguridad de aplicaciones web.

Tu misión es diseñar y desarrollar una plataforma web funcional llamada **Super Marta World**.

No debes limitarte a generar diseños, prototipos, ejemplos de código aislados o maquetas. Debes desarrollar una aplicación funcional, modular, documentada, segura y preparada para su despliegue en un hosting web convencional.

Debes trabajar siguiendo esta especificación como documento maestro del proyecto.

No omitas funcionalidades por considerarlas complejas. Si alguna funcionalidad requiere una solución alternativa por las limitaciones del hosting, explica la limitación y propón una solución compatible.

No inventes funcionalidades implementadas. Diferencia claramente entre:

- Funcionalidad implementada.
- Funcionalidad pendiente.
- Funcionalidad simulada.
- Funcionalidad que requiere configuración externa.

---

# 1. VISIÓN DEL PROYECTO

## 1.1. Nombre

**Super Marta World**

## 1.2. URL

https://www.super-marta-world.es

## 1.3. Objetivo

Crear un universo de aventuras web en el que Marta y sus amigos puedan registrarse, invitar a otros jugadores, relacionarse mediante amistades y avanzar a través de un mundo compuesto por misiones y minijuegos.

Cada misión podrá ser un juego independiente, desarrollado progresivamente mediante herramientas de IA.

La plataforma central gestionará:

- Usuarios.
- Registro e invitaciones.
- Validación de correos electrónicos.
- Perfiles.
- Identificadores únicos de jugadores.
- Amistades.
- Mapa del mundo.
- Misiones.
- Fases.
- Progreso.
- Recompensas.
- Sistema de verificación.
- Panel de administración.

Los minijuegos serán independientes de la lógica central de la plataforma.

El objetivo es que en el futuro pueda crear nuevas misiones mediante IA sin necesidad de modificar el sistema principal.

---

# 2. TECNOLOGÍA Y RESTRICCIONES

## 2.1. Tecnologías

Utilizar:

- PHP 8.2 o superior.
- MySQL 8 o compatible.
- HTML5.
- CSS3.
- JavaScript.
- PDO para conexiones a MySQL.
- SMTP para envío de correo.
- Apache compatible con hosting convencional.

Se podrán utilizar librerías ligeras cuando aporten una ventaja real, pero se evitará depender de frameworks pesados que requieran servidores especiales, Node.js, procesos permanentes o infraestructura que no esté disponible en un hosting convencional.

Si se utiliza Composer, deberá incluirse el archivo composer.json y las instrucciones para instalar las dependencias.

## 2.2. Compatibilidad

La aplicación deberá poder desplegarse en un hosting convencional con:

- PHP.
- MySQL.
- Apache.
- HTTPS.
- Acceso a configuración de PHP.
- SMTP o acceso a un servidor de correo.

No depender de:

- Docker obligatorio.
- Node.js en producción.
- Redis.
- Servidores de aplicaciones permanentes.
- Servicios de pago.
- APIs externas obligatorias.
- Infraestructura cloud específica.

## 2.3. Configuración

La configuración deberá centralizarse.

No se deberán distribuir credenciales de base de datos, SMTP, secretos criptográficos ni configuraciones sensibles por los archivos de los minijuegos.

La configuración sensible deberá almacenarse fuera del directorio públicamente accesible siempre que el hosting lo permita.

En caso de que el hosting no permita esa estructura, se deberá implementar una alternativa segura.

---

# 3. DISEÑO VISUAL

## 3.1. Estilo

El universo Super Marta World tendrá una estética inspirada en los videojuegos de plataformas clásicos de 16 bits, especialmente en la época de Super Nintendo.

Características:

- Pixel art.
- Colores vivos.
- Estética retro.
- Paisajes fantásticos.
- Bosques.
- Montañas.
- Castillos.
- Cuevas.
- Islas.
- Nubes.
- Caminos.
- Objetos coleccionables.
- Animaciones.
- Personajes originales.
- Escenarios con profundidad visual.

La inspiración estética puede partir de los juegos clásicos de 16 bits, pero no se deberán copiar personajes, sprites, gráficos, escenarios, logotipos ni recursos protegidos de Nintendo u otras franquicias.

Todos los elementos gráficos deberán ser originales, de dominio público o utilizar licencias compatibles.

## 3.2. Interfaz

La interfaz deberá ser:

- Divertida.
- Intuitiva.
- Visualmente atractiva.
- Adaptada a niños y adolescentes.
- Responsive.
- Compatible con móviles, tablets y ordenadores.

No debe parecer una web administrativa convencional en la zona de juego.

El panel de administración sí deberá priorizar claridad, eficiencia y funcionalidad.

## 3.3. Identidad visual

Crear una identidad visual coherente para Super Marta World.

Deberá contemplar:

- Logotipo.
- Tipografía.
- Paleta de colores.
- Botones.
- Iconos.
- Ventanas.
- Tarjetas.
- Indicadores de progreso.
- Elementos del mapa.
- Estilo de los personajes.
- Recompensas.
- Animaciones.

La interfaz deberá utilizar recursos visuales propios del universo.

---

# 4. ARQUITECTURA GENERAL

La aplicación se dividirá en cuatro grandes bloques:

1. Plataforma central.
2. Sistema social.
3. Sistema de misiones y minijuegos.
4. Administración.

## 4.1. Plataforma central

Gestionará:

- Registro.
- Login.
- Validación de correo.
- Recuperación de contraseña.
- Usuarios.
- Perfiles.
- Invitaciones.
- ID de jugador.
- Amistades.
- Mapa.
- Misiones.
- Fases.
- Progreso.
- Recompensas.
- Validación de resultados.

## 4.2. Sistema social

Gestionará:

- Identificador público de usuario.
- Búsqueda de jugadores.
- Solicitudes de amistad.
- Aceptación y rechazo.
- Lista de amigos.
- Eliminación de amistades.
- Bloqueos.
- Invitaciones.
- Relación entre invitador e invitado.

## 4.3. Sistema de juegos

Cada minijuego será un módulo independiente.

El sistema central deberá proporcionar una interfaz de integración común.

Los minijuegos no tendrán acceso directo a la base de datos central.

No podrán gestionar directamente:

- Contraseñas.
- Sesiones.
- Usuarios.
- Amistades.
- Invitaciones.
- Progreso global.
- Hashes de validación.
- Administración.

## 4.4. Panel de administración

Estará ubicado en:

https://www.super-marta-world.es/merengue

Será una zona independiente de la interfaz del juego.

---

# 5. SISTEMA DE REGISTRO Y AUTENTICACIÓN

## 5.1. Página inicial

Al acceder a la web, el usuario visualizará una pantalla de bienvenida.

Debe ofrecer:

- Iniciar sesión.
- Registrarse.

El registro únicamente estará permitido mediante invitación.

La pantalla inicial deberá incluir elementos visuales de pixel art y representar la entrada al universo Super Marta World.

## 5.2. Registro

El registro incluirá:

- Nickname.
- Correo electrónico.
- Contraseña.
- Confirmación de contraseña.
- Código de invitación.

No se permitirá completar el registro sin un código válido.

## 5.3. Validaciones

Se comprobará:

- Que el nickname no está duplicado.
- Que el correo no está duplicado.
- Que el código de invitación existe.
- Que el código no ha sido revocado.
- Que el código no ha caducado.
- Que el código dispone de usos disponibles.
- Que el invitador existe.
- Que se cumplen los límites de uso del código.

## 5.4. Validación del correo electrónico

Al registrarse:

- El usuario quedará pendiente de verificación.
- Se enviará un correo electrónico.
- El correo incluirá un enlace de verificación.
- El enlace tendrá un token seguro.
- El token tendrá caducidad.
- El token no se almacenará en texto plano.
- La verificación se realizará en servidor.

Los usuarios no verificados no podrán acceder a las misiones.

## 5.5. Login

El login podrá realizarse mediante correo electrónico y contraseña.

El sistema deberá contemplar:

- Inicio de sesión.
- Cierre de sesión.
- Recuperación de contraseña.
- Protección contra fuerza bruta.
- Limitación de intentos.
- Sesiones seguras.
- Cookies seguras.
- Regeneración de identificador de sesión tras autenticación.
- Expiración de sesión.
- Protección contra CSRF.

## 5.6. Contraseñas

Las contraseñas deberán almacenarse mediante algoritmos seguros de hashing, preferiblemente Argon2id cuando esté disponible o bcrypt como alternativa.

Nunca almacenar contraseñas en texto plano.

Nunca enviar contraseñas por correo electrónico.

---

# 6. SISTEMA DE INVITACIONES

## 6.1. Concepto

Super Marta World será una plataforma de acceso mediante invitación.

Cada usuario registrado podrá generar invitaciones para permitir el registro de nuevos jugadores.

Cada invitación estará vinculada a su creador.

## 6.2. Generación

El usuario podrá generar invitaciones desde su perfil.

Cada invitación tendrá:

- Código único.
- Usuario creador.
- Fecha de creación.
- Fecha de caducidad, opcional.
- Número máximo de usos.
- Número de usos realizados.
- Estado.
- Registro de usuarios que la utilizaron.

El código deberá generarse mediante un mecanismo aleatorio seguro.

No utilizar secuencias previsibles.

## 6.3. Configuración de invitaciones

La plataforma deberá permitir que el sistema establezca reglas para las invitaciones.

Como mínimo:

- Invitaciones de un solo uso.
- Invitaciones de múltiples usos.
- Número máximo de usos.
- Caducidad.
- Revocación.

Las reglas deberán poder configurarse.

## 6.4. Registro mediante invitación

Al registrarse un usuario:

- Se validará el código.
- Se registrará el usuario invitador.
- Se registrará el usuario invitado.
- Se registrará el código utilizado.
- Se registrará la fecha.
- Se actualizará el número de usos del código.

La relación de invitación deberá almacenarse de forma permanente.

La relación de invitación no implica automáticamente una amistad.

## 6.5. Historial de invitaciones

Cada usuario podrá consultar:

- Invitaciones generadas.
- Invitaciones disponibles.
- Invitaciones utilizadas.
- Invitaciones revocadas.
- Usuarios invitados.
- Fecha de registro de los invitados.

## 6.6. Revocación

El usuario podrá revocar códigos que haya generado, siempre que las reglas del sistema lo permitan.

La revocación no eliminará los registros históricos de usuarios que se hayan registrado previamente mediante ese código.

---

# 7. ID ÚNICO DE JUGADOR

## 7.1. Identificador

Cada usuario dispondrá de un ID público único de jugador.

Este identificador se generará automáticamente al crear la cuenta.

Deberá:

- Ser único.
- Ser permanente.
- No ser modificable.
- No revelar información personal.
- Ser fácil de copiar y compartir.
- Permitir localizar usuarios.
- No utilizar directamente el ID autoincremental interno de MySQL.

Podrá utilizar un formato como:

SMW-7K4P9X

El formato definitivo deberá definirse durante el desarrollo.

## 7.2. Perfil

El ID deberá mostrarse en el perfil del usuario.

Se deberá incluir un botón para copiarlo al portapapeles.

---

# 8. SISTEMA DE AMISTADES

## 8.1. Buscar jugadores

Los usuarios podrán buscar a otros jugadores mediante su ID único.

El sistema mostrará:

- Nickname.
- Avatar.
- ID de jugador.

No mostrará el correo electrónico.

No se permitirá buscar usuarios mediante correo electrónico.

## 8.2. Solicitud de amistad

Desde la ficha de un jugador, el usuario podrá enviar una solicitud de amistad.

La solicitud deberá almacenarse en MySQL.

Debe registrar:

- Usuario remitente.
- Usuario destinatario.
- Fecha.
- Estado.

Estados:

- Pendiente.
- Aceptada.
- Rechazada.
- Cancelada.

## 8.3. Validaciones

El sistema deberá impedir:

- Solicitudes a uno mismo.
- Solicitudes duplicadas.
- Solicitudes redundantes.
- Solicitudes a usuarios bloqueados.
- Solicitudes cuando ya existe una amistad.
- Solicitudes cuando hay una solicitud pendiente equivalente.

## 8.4. Aceptación

El destinatario deberá aceptar la solicitud.

Al aceptar:

- Se actualizará el estado.
- Se establecerá la relación de amistad.
- Se registrará la fecha de aceptación.
- Ambos usuarios podrán consultar la relación.

La amistad deberá ser bidireccional.

No almacenar dos relaciones independientes para representar una misma amistad si puede resolverse con una relación única.

## 8.5. Gestión de amistades

Los usuarios podrán:

- Consultar sus amigos.
- Aceptar solicitudes.
- Rechazar solicitudes.
- Cancelar solicitudes enviadas.
- Eliminar amigos.
- Bloquear usuarios.

## 8.6. Bloqueos

Un usuario podrá bloquear a otro.

El bloqueo deberá impedir:

- Enviar nuevas solicitudes.
- Generar nuevas interacciones sociales entre ambos.
- Mantener solicitudes pendientes activas cuando el bloqueo las invalide.

El sistema deberá definir de forma coherente qué ocurre con las amistades existentes al bloquear.

---

# 9. PERFIL DE USUARIO

## 9.1. Información

Cada usuario dispondrá de un perfil.

El perfil contendrá:

- Nickname.
- ID de jugador.
- Edad.
- Avatar o foto.
- Fecha de registro.
- Usuario que lo invitó.
- Lista de amigos.
- Invitaciones generadas.
- Progreso general.
- Misiones completadas.
- Última actividad.

## 9.2. Edición

El usuario podrá editar:

- Nickname.
- Edad.
- Foto de perfil.

La modificación deberá respetar las validaciones de seguridad.

## 9.3. Fotos

La subida de imágenes deberá:

- Validar el tipo real de archivo.
- Limitar tamaño.
- Limitar dimensiones.
- Renombrar archivos.
- Evitar ejecución de archivos.
- Almacenar las imágenes de forma segura.
- Utilizar formatos seguros.
- Evitar rutas de acceso manipulables.

## 9.4. Privacidad

Los perfiles deberán limitar la información visible a otros usuarios.

No mostrar:

- Correo electrónico.
- Datos de autenticación.
- Información privada.
- Datos innecesarios.

La edad deberá gestionarse como dato privado y no mostrarse en el perfil público salvo que exista una decisión explícita y una configuración de privacidad adecuada.

---

# 10. INTERFAZ DEL PERFIL

El perfil deberá incluir secciones claramente diferenciadas.

## 10.1. Mi perfil

- Nickname.
- Avatar.
- ID de jugador.
- Edad.
- Progreso.

## 10.2. Mis amigos

- Lista de amigos.
- Avatar.
- Nickname.
- Consulta de perfiles.
- Eliminar amigo.
- Bloquear.

## 10.3. Solicitudes recibidas

- Lista de solicitudes.
- Avatar.
- Nickname.
- Aceptar.
- Rechazar.

## 10.4. Solicitudes enviadas

- Lista de solicitudes.
- Estado.
- Cancelar.

## 10.5. Buscar amigos

- Campo de búsqueda por ID.
- Resultado.
- Perfil básico.
- Enviar solicitud.

## 10.6. Invitaciones

- Generar código.
- Copiar código.
- Consultar invitaciones.
- Consultar usos.
- Consultar usuarios invitados.
- Revocar invitación.

---

# 11. MAPA DEL MUNDO

## 11.1. Concepto

El mundo Super Marta World estará representado mediante un mapa visual.

El mapa incluirá:

- Mundos.
- Zonas.
- Caminos.
- Misiones.
- Puntos de desbloqueo.
- Elementos decorativos.
- Recompensas.

## 11.2. Misiones

Cada misión será representada por un punto o elemento visual del mapa.

Los estados serán:

- Bloqueada.
- Disponible.
- En curso.
- Completada.

## 11.3. Desbloqueo

El sistema permitirá establecer requisitos de desbloqueo.

Por ejemplo:

- Completar una misión anterior.
- Completar varias fases.
- Conseguir una recompensa.
- Cumplir una condición específica.

Los requisitos deberán ser configurables.

## 11.4. Mapa dinámico

El mapa deberá actualizarse automáticamente según el progreso del usuario.

No se deberá codificar manualmente cada misión en el mapa.

Las misiones deberán obtenerse desde la base de datos.

El diseño deberá permitir añadir nuevos mundos y misiones.

---

# 12. SISTEMA DE MISIONES

## 12.1. Concepto

Cada misión será un módulo de juego independiente.

Una misión podrá ser:

- Plataformas.
- Aventura.
- Puzzle.
- Juego de memoria.
- Juego de habilidad.
- Búsqueda de objetos.
- Juego de preguntas.
- Juego de lógica.
- Juego de exploración.
- Cualquier juego compatible con HTML, CSS y JavaScript.

## 12.2. Datos de misión

Cada misión deberá tener:

- ID.
- Código interno.
- Nombre.
- Descripción.
- Imagen.
- Mundo.
- Orden.
- Estado.
- Fecha de publicación.
- Requisitos.
- Número de fases.
- Recompensas.
- Identificador de módulo de juego.

## 12.3. Fases

Cada misión podrá tener una o varias fases.

Cada fase deberá tener:

- ID.
- Nombre.
- Descripción.
- Orden.
- Tipo.
- Condiciones de inicio.
- Condiciones de finalización.
- Recompensa.
- Estado.

### 12.3.1. Mapa visual inmersivo obligatorio para etapas con más de una fase

Siempre que una etapa/misión disponga de **más de una fase activa** (`total_phases > 1`), deberá contar obligatoriamente con una **imagen / plano interactivo a modo de mapa** que la represente visualmente, siguiendo un patrón común en toda la plataforma:

- **Imagen de diseño / referencia obligatoria:** Cada etapa multi-fase deberá partir de una imagen de referencia o propuesta visual de mapa (guardada en `referencias/` y adaptada como arte original 16-bit de Super Marta World, sin copiar material protegido).
- **Presentación visual limpia sin título externo, marcos ni elementos debajo del plano (análoga al mapa del mundo y a pantalla completa):**
  - El mapa de etapa deberá renderizarse en modo **full-bleed** ocupando el área visual completa (análogo al mapa interactivo de la Isla de Tenerife y al modo pantalla completa), eliminando tarjetas contenedoras, marcos exteriores, títulos visibles encima, textos descriptivos, leyendas fijas al pie y bloques de tarjetas con scroll debajo del plano.
  - En vista normal no se duplicarán botones flotantes sueltos para volver al mapa del mundo (ya accesible desde el menú superior); el acceso de retorno solo se integra dentro del HUD del mapa cuando el menú superior se oculta (pantalla completa o modo rotado).
  - En móvil y tablet deberá mantener la experiencia horizontal inmersiva (botón de pantalla completa, bloqueo de orientación horizontal y respaldo rotado cuando el giro esté bloqueado).
- **Recuadro clásico de retos y avance integrado en el propio mapa:**
  - El recuadro compacto 16-bit de progreso de la etapa (`X/Y retos...`, porcentaje, barra de progreso y pill del sello) deberá mostrarse **integrado sobre una esquina despejada del mapa** junto al botón de pantalla completa (`⛶`), sin chips repetidos ni barras sobrecargadas, permitiendo abrir un modal retro de detalle (puntuaciones, fragmentos y ficha) al pulsar sobre la pill del sello.
- **Interactividad sobre el mapa:**
  - Nodos visuales claramente diferenciados por estado (`Disponible`, `En curso`, `Completada`), accesibles por ratón, tacto y teclado, permitiendo jugar las fases en cualquier orden.
  - Puntos de interés decorativos (POIs) y posibles *easter eggs* con cuadros de diálogo flotantes discretos sobre el escenario.
- El selector genérico de tarjetas quedará reservado exclusivamente como respaldo técnico provisional mientras no exista el plano de la etapa.

## 12.4. Progreso

El sistema deberá registrar:

- Misión iniciada.
- Fase iniciada.
- Fase completada.
- Misión completada.
- Fecha.
- Resultado validado.
- Recompensa.

El progreso deberá ser persistente.

El usuario no deberá perder el progreso al cerrar sesión.

## 12.5. Repetición

El sistema deberá permitir definir si una misión o fase:

- Se puede repetir.
- Se puede repetir sin alterar el progreso.
- Otorga recompensas únicamente la primera vez.
- Permite registrar puntuaciones adicionales.

Estas reglas deberán configurarse por misión.

---

# 13. PROTOCOLO DE INTEGRACIÓN DE MINIJUEGOS

Este apartado es especialmente importante.

Todos los minijuegos deberán seguir un protocolo estándar de integración.

## 13.1. Independencia

Cada minijuego deberá desarrollarse como un módulo independiente.

El juego no deberá acceder directamente a MySQL.

No deberá conocer contraseñas, credenciales ni secretos de la plataforma.

No deberá modificar directamente los registros de progreso.

## 13.2. Aislamiento

Los minijuegos deberán ejecutarse en un entorno aislado, preferiblemente mediante iframe con sandbox y una política de seguridad adecuada.

El aislamiento deberá evitar que un juego pueda:

- Acceder a las cookies de la plataforma.
- Manipular el DOM principal.
- Acceder al perfil.
- Modificar otras páginas.
- Acceder a secretos.
- Modificar directamente datos de usuarios.
- Ejecutar acciones administrativas.

Se deberán establecer restricciones de iframe, CSP y políticas de comunicación entre ventanas.

No se concederán permisos innecesarios como allow-same-origin o navegación superior.

## 13.3. Comunicación

La comunicación entre el juego y la plataforma deberá realizarse mediante una interfaz controlada.

Se podrá utilizar postMessage con un protocolo definido.

El protocolo deberá incluir:

- Identificación de misión.
- Identificación de fase.
- Identificación de sesión de juego.
- Tipo de evento.
- Datos del evento.
- Validación de origen.
- Validación de estructura.
- Protección frente a eventos duplicados.

El sistema deberá comprobar el origen de los mensajes y no confiar en mensajes recibidos de ventanas desconocidas.

## 13.4. Eventos

Definir un protocolo común para los minijuegos.

Eventos conceptuales:

- GAME_READY.
- GAME_STARTED.
- PHASE_STARTED.
- GAME_PROGRESS.
- PHASE_FINISHED.
- GAME_FINISHED.
- GAME_ERROR.

Los nombres definitivos y sus estructuras deberán documentarse.

## 13.5. Validación del servidor

Los mensajes del juego no serán considerados prueba suficiente de que una fase se ha completado.

El servidor deberá validar el resultado.

La arquitectura deberá contemplar mecanismos de validación específicos por tipo de juego.

Por ejemplo:

- Respuestas correctas.
- Retos generados por servidor.
- Tokens de reto.
- Resultados verificables.
- Condiciones de finalización.
- Validación de secuencia.
- Tiempo mínimo razonable cuando sea pertinente.

No utilizar únicamente una variable JavaScript, una puntuación local o un mensaje PHASE_FINISHED como prueba de finalización.

Cuando una mecánica no pueda verificarse de forma fiable en servidor, documentar claramente sus limitaciones y no presentarla como un sistema antifraude infalible.

## 13.6. Interfaz estándar

Crear una documentación técnica denominada:

**SUPER MARTA WORLD — GAME INTEGRATION PROTOCOL**

Esta documentación deberá servir como referencia para generar nuevos minijuegos mediante IA.

Deberá incluir:

- Estructura de archivos.
- API disponible.
- Eventos.
- Mensajes.
- Validación.
- Seguridad.
- Ejemplos.
- Plantilla de minijuego.
- Procedimiento de integración.
- Requisitos de compatibilidad.

---

# 14. SISTEMA DE HASHES Y FRAGMENTOS

## 14.1. Concepto

Cada misión tendrá un sistema interno de verificación.

El sistema podrá utilizar hashes, tokens de reto, fragmentos y registros de fase para representar y verificar el progreso.

La idea narrativa podrá consistir en que cada fase completada permita obtener un fragmento de código.

## 14.2. Hash por misión

Cada misión dispondrá de un identificador de verificación.

Este identificador no deberá utilizarse como secreto si está expuesto al cliente.

Los secretos criptográficos deberán almacenarse exclusivamente en servidor.

## 14.3. Fragmentos

Cada fase podrá asociarse a un fragmento.

Por ejemplo:

- Fase 1: `A7F`.
- Fase 2: `92C`.
- Fase 3: `K4M`.

Los fragmentos podrán ser visibles para el jugador como recompensa.

## 14.4. Registro

El sistema registrará:

- Usuario.
- Misión.
- Fase.
- Fecha.
- Resultado.
- Fragmento obtenido.
- Token de validación, si procede.
- Estado de verificación.

## 14.5. Seguridad

El sistema no deberá confiar en fragmentos enviados libremente desde el cliente.

El servidor deberá determinar si el usuario puede obtener el fragmento.

No permitir que un usuario complete fases mediante la manipulación de peticiones.

No utilizar hashes simples de valores predecibles como única protección.

Los fragmentos serán un elemento de juego y un mecanismo auxiliar de seguimiento, no un sustituto de la validación en servidor.

---

# 15. SISTEMA DE RECOMPENSAS

La arquitectura deberá estar preparada para incluir recompensas.

Inicialmente podrán ser sencillas.

Ejemplos:

- Fragmentos.
- Insignias.
- Objetos.
- Desbloqueos.
- Logros.
- Puntuaciones.
- Coleccionables.

Cada recompensa podrá asociarse a:

- Misión.
- Fase.
- Usuario.
- Fecha de obtención.

No es necesario implementar todas las recompensas en la primera fase de desarrollo, pero la arquitectura deberá contemplarlas.

---

# 16. PANEL DE ADMINISTRACIÓN /MERENGUE

## 16.1. Ruta

https://www.super-marta-world.es/merengue

## 16.2. Acceso

El panel deberá estar protegido mediante autenticación de administrador.

Los usuarios normales no podrán acceder.

## 16.3. Configuración inicial

La aplicación deberá disponer de un sistema de configuración inicial del administrador.

Si no existe administrador configurado:

- Se comprobará si existe un correo de administrador configurado.
- Si existe correo pero no contraseña, se permitirá un proceso seguro de recuperación o establecimiento de contraseña.
- Si no existe correo configurado, se habilitará un proceso de configuración inicial protegido.
- El proceso deberá impedir que cualquier visitante pueda crear arbitrariamente el administrador.
- Se deberá utilizar una instalación inicial controlada, por ejemplo mediante un token de instalación temporal, acceso restringido, configuración fuera del directorio público o procedimiento equivalente.
- Una vez configurado el administrador, el proceso inicial deberá cerrarse.
- No se permitirán contraseñas por defecto.

## 16.3. Dashboard

Mostrar:

- Número de usuarios.
- Usuarios activos.
- Usuarios pendientes de validación.
- Número de invitaciones.
- Invitaciones utilizadas.
- Número de amistades.
- Solicitudes pendientes.
- Misiones disponibles.
- Misiones completadas.
- Estadísticas.

## 16.4. Usuarios

Tabla con:

- Nickname.
- ID de jugador.
- Correo.
- Edad.
- Fecha de registro.
- Estado de validación.
- Invitador.
- Última actividad.
- Misiones completadas.
- Progreso.
- Número de amigos.

Permitir:

- Buscar.
- Filtrar.
- Ordenar.
- Consultar perfil.
- Consultar progreso.
- Consultar invitaciones.
- Consultar amistades.

## 16.5. Seguimiento de progreso

Crear una tabla matricial de progreso.

Filas:

- Usuarios.

Columnas:

- Misiones.

Cada celda deberá mostrar:

- Bloqueada.
- Disponible.
- En curso.
- Completada.

Permitir consultar el detalle de cada misión y sus fases.

La tabla deberá ser responsive o disponer de una alternativa de visualización para móviles.

## 16.6. Misiones

El administrador podrá:

- Crear misiones.
- Editar misiones.
- Eliminar o archivar misiones.
- Publicar.
- Despublicar.
- Ordenar.
- Crear mundos.
- Asociar misiones a mundos.
- Configurar fases.
- Configurar requisitos.
- Configurar recompensas.
- Asociar módulos de juego.

## 16.7. Invitaciones

El administrador podrá:

- Consultar invitaciones.
- Consultar códigos.
- Consultar creador.
- Consultar usos.
- Consultar caducidad.
- Consultar estado.
- Consultar usuarios registrados.
- Revocar invitaciones.

## 16.8. Amistades

El administrador podrá:

- Consultar solicitudes.
- Consultar amistades.
- Consultar bloqueos.
- Consultar estados.
- Consultar fechas.
- Gestionar incidencias.

## 16.9. Configuración

El panel deberá permitir gestionar, según las necesidades:

- SMTP.
- Nombre de la plataforma.
- Configuración de invitaciones.
- Número máximo de invitaciones.
- Caducidad.
- Configuración de misión.
- Parámetros generales.

Los secretos no deberán mostrarse en texto plano una vez guardados.

---

# 17. BASE DE DATOS MYSQL

Diseñar una base de datos normalizada.

Utilizar:

- InnoDB.
- UTF8MB4.
- Claves primarias.
- Claves foráneas.
- Índices.
- Restricciones.
- Transacciones cuando corresponda.

## 17.1. Tabla users

Campos conceptuales:

- id.
- player_id.
- nickname.
- email.
- password_hash.
- age.
- avatar_path.
- email_verified_at.
- account_status.
- created_at.
- updated_at.
- last_login_at.

player_id será el identificador público único.

email y nickname tendrán las restricciones de unicidad correspondientes.

## 17.2. Tabla email_verification_tokens

- id.
- user_id.
- token_hash.
- expires_at.
- used_at.
- created_at.

## 17.3. Tabla password_reset_tokens

- id.
- user_id.
- token_hash.
- expires_at.
- used_at.
- created_at.

## 17.4. Tabla invitations

- id.
- code_hash.
- code_display o mecanismo equivalente.
- inviter_user_id.
- max_uses.
- usage_count.
- expires_at.
- status.
- created_at.
- revoked_at.

Los códigos deberán gestionarse de manera segura.

## 17.5. Tabla invitation_uses

- id.
- invitation_id.
- invited_user_id.
- inviter_user_id.
- used_at.

Deberá registrar cada uso válido.

## 17.6. Tabla friendship_requests

- id.
- requester_user_id.
- recipient_user_id.
- status.
- created_at.
- updated_at.
- responded_at.

## 17.7. Tabla friendships

- id.
- user_a_id.
- user_b_id.
- created_at.

La pareja deberá almacenarse en un orden canónico para evitar duplicados.

Se deberán establecer restricciones para impedir relaciones duplicadas.

## 17.8. Tabla user_blocks

- id.
- blocker_user_id.
- blocked_user_id.
- created_at.

## 17.9. Tabla worlds

- id.
- slug.
- name.
- description.
- image_path.
- display_order.
- status.

## 17.10. Tabla missions

- id.
- world_id.
- slug.
- name.
- description.
- image_path.
- game_module.
- display_order.
- status.
- created_at.
- updated_at.

## 17.11. Tabla mission_phases

- id.
- mission_id.
- phase_code.
- name.
- description.
- display_order.
- phase_type.
- validation_type.
- status.

## 17.12. Tabla mission_requirements

Diseñar una estructura para definir requisitos de desbloqueo.

Debe permitir configurar requisitos sin tener que modificar código cada vez.

## 17.13. Tabla user_mission_progress

- id.
- user_id.
- mission_id.
- status.
- started_at.
- completed_at.
- updated_at.

## 17.14. Tabla user_phase_progress

- id.
- user_id.
- mission_id.
- phase_id.
- status.
- started_at.
- completed_at.
- validation_reference.
- updated_at.

## 17.15. Tabla game_sessions

- id.
- user_id.
- mission_id.
- phase_id.
- session_token_hash o identificador seguro.
- status.
- created_at.
- expires_at.
- completed_at.

## 17.16. Tabla game_rewards

- id.
- mission_id.
- phase_id.
- reward_type.
- reward_code.
- reward_data.
- status.

## 17.17. Tabla user_rewards

- id.
- user_id.
- reward_id.
- obtained_at.

## 17.18. Tabla application_settings

- id.
- setting_key.
- setting_value.
- updated_at.

Los valores sensibles deberán tratarse de forma segura.

## 17.19. Tabla admins

- id.
- email.
- password_hash.
- status.
- created_at.
- last_login_at.

## 17.20. Tabla audit_logs

Contemplar un sistema de auditoría para operaciones administrativas y acciones críticas.

Registrar únicamente los datos necesarios.

No almacenar contraseñas, tokens completos ni información sensible innecesaria.

---

# 18. API INTERNA

Definir una API interna para comunicar:

- Perfil.
- Amigos.
- Invitaciones.
- Misiones.
- Fases.
- Progreso.
- Resultados.

La API deberá:

- Utilizar sesiones autenticadas cuando corresponda.
- Validar datos.
- Comprobar permisos.
- Aplicar protección CSRF en operaciones autenticadas.
- Utilizar respuestas JSON consistentes.
- Aplicar limitación de peticiones.
- Evitar revelar información sensible.
- Registrar operaciones críticas.

Definir una estructura consistente de respuesta.

Ejemplo conceptual:

{
  "success": true,
  "data": {},
  "error": null
}

No utilizar este ejemplo literalmente si se necesita una estructura más adecuada, pero mantener consistencia.

---

# 19. PRIVACIDAD Y SEGURIDAD

La aplicación estará dirigida potencialmente a niños y adolescentes.

La privacidad deberá ser una prioridad.

## 19.1. Minimización

Recoger únicamente los datos necesarios.

No mostrar públicamente:

- Correo.
- Contraseña.
- Datos de autenticación.
- Información privada.
- Datos innecesarios.

## 19.2. Protección

Implementar:

- SQL injection.
- XSS.
- CSRF.
- Seguridad de sesiones.
- Cookies seguras.
- HTTPS.
- Protección de archivos.
- Control de permisos.
- Rate limiting.
- Protección frente a fuerza bruta.
- Validación de datos.
- Protección de APIs.
- Protección de invitaciones.
- Protección de progreso.
- Aislamiento de minijuegos.
- Protección de configuración inicial.

## 19.3. Privacidad de menores

Diseñar la plataforma con privacidad por defecto y minimización de datos.

No incluir mensajería privada entre usuarios en la primera versión.

No incluir chats abiertos.

No permitir que los minijuegos accedan a información personal.

No mostrar información sensible de otros jugadores.

Documentar las obligaciones legales aplicables al tratamiento de datos y al uso por menores en España y la Unión Europea, sin asumir automáticamente que la aplicación cumple la normativa por haber implementado medidas técnicas.

---

# 20. ESTRUCTURA DE ARCHIVOS

Proponer una estructura modular similar a la siguiente, adaptándola cuando sea necesario:

/super-marta-world
    /app
        /Core
        /Controllers
        /Services
        /Repositories
        /Models
        /Middleware
        /Security
        /Validators
    /config
    /database
        /migrations
        /seeds
    /public
        /assets
            /css
            /js
            /images
        /uploads
        /index.php
        /.htaccess
    /views
        /auth
        /profile
        /friends
        /invitations
        /world
        /missions
    /admin
        /controllers
        /views
    /games
        /templates
        /missions
    /storage
        /logs
        /tokens
    /docs
    /scripts

La estructura definitiva deberá garantizar que las carpetas sensibles no sean accesibles públicamente.

Adaptar la estructura a las limitaciones del hosting si fuera necesario.

No colocar credenciales, logs, tokens, archivos de configuración o archivos de instalación sensibles dentro de directorios públicos.

---

# 21. EXPERIENCIA DE USUARIO

## 21.1. Flujo inicial

1. Acceder a la web.
2. Ver la pantalla de bienvenida.
3. Registrarse o iniciar sesión.
4. En el registro, introducir un código de invitación.
5. Validar correo.
6. Iniciar sesión.
7. Acceder al mundo.
8. Consultar perfil.
9. Consultar ID de jugador.
10. Gestionar invitaciones y amistades.

## 21.2. Flujo social

1. Abrir perfil.
2. Consultar ID de jugador.
3. Copiar ID.
4. Buscar otro jugador.
5. Consultar perfil básico.
6. Enviar solicitud.
7. El destinatario recibe una notificación dentro de la plataforma.
8. El destinatario acepta o rechaza.
9. Si acepta, ambos pasan a ser amigos.

## 21.3. Flujo de juego

1. Acceder al mapa del mundo (vista full-bleed inmersiva, sin marcos ni scroll).
2. Seleccionar una misión disponible.
3. Si la misión tiene **una sola fase**, entrar directamente a jugar. Si la misión tiene **más de una fase**, acceder a su **mapa visual inmersivo de etapa** (análogo al mapa del mundo y a pantalla completa, sin marcos ni textos extensos, con el resumen de retos y avance integrado en un HUD flotante).
4. Elegir cualquiera de las fases directamente desde los nodos del mapa o desde el resumen integrado de retos.
5. Jugar el minijuego en entorno aislado.
6. Enviar resultado.
7. Validación en servidor.
8. Registrar progreso.
9. Obtener fragmento y, al completar todas las fases, obtener el sello/recompensa de la etapa.
10. Volver al mapa de la etapa o al mapa del mundo y desbloquear nuevas misiones.

---

# 22. NOTIFICACIONES

Crear un sistema de notificaciones internas.

Como mínimo:

- Solicitud de amistad recibida.
- Solicitud aceptada.
- Invitación utilizada.
- Misión desbloqueada.
- Fase completada.
- Misión completada.

Las notificaciones deberán almacenarse en base de datos.

El usuario podrá consultar las notificaciones.

Se podrá marcar como leída.

No es necesario implementar notificaciones push en la primera versión.

---

# 23. PRUEBAS

Crear pruebas para las funcionalidades críticas.

## 23.1. Usuarios

- Registro correcto.
- Registro sin invitación.
- Invitación inválida.
- Invitación caducada.
- Invitación revocada.
- Invitación agotada.
- Nickname duplicado.
- Correo duplicado.
- Validación de correo.
- Recuperación de contraseña.

## 23.2. Amistades

- Buscar usuario.
- ID inexistente.
- Enviar solicitud.
- Solicitud duplicada.
- Solicitud a uno mismo.
- Aceptar.
- Rechazar.
- Cancelar.
- Eliminar amistad.
- Bloquear.
- Solicitudes entre usuarios bloqueados.

## 23.3. Misiones

- Inicio de misión.
- Inicio de fase.
- Fase completada.
- Fase no validada.
- Fase duplicada.
- Misión completada.
- Desbloqueo.
- Persistencia.

## 23.4. Seguridad

- SQL injection.
- XSS.
- CSRF.
- Acceso no autorizado.
- Manipulación de progreso.
- Manipulación de fragmentos.
- Manipulación de peticiones.
- Subida de archivos.
- Acceso a directorios sensibles.
- Intentos de acceso administrativo.

No declarar las pruebas superadas si no se han ejecutado.

---

# 24. DOCUMENTACIÓN

Crear documentación completa.

## 24.1. README.md

Debe explicar:

- Descripción.
- Tecnologías.
- Requisitos.
- Instalación.
- Configuración.
- Base de datos.
- SMTP.
- Despliegue.
- Estructura.

## 24.2. INSTALL.md

Instrucciones detalladas para instalar en un hosting convencional.

## 24.3. DATABASE.md

Documentación de las tablas y relaciones.

## 24.4. GAME_INTEGRATION_PROTOCOL.md

Documentación para crear nuevos minijuegos mediante IA.

## 24.5. ADMIN.md

Documentación del panel de administración.

## 24.6. SECURITY.md

Documentación de las medidas de seguridad y limitaciones.

## 24.7. DEVELOPMENT.md

Documentación para continuar desarrollando el proyecto.

---

# 25. PLAN DE DESARROLLO

No desarrollar todo el proyecto de golpe.

Trabajar por fases.

## FASE 0 — ARQUITECTURA

Antes de programar:

- Analizar esta especificación.
- Proponer arquitectura.
- Proponer estructura de archivos.
- Definir base de datos.
- Definir seguridad.
- Definir protocolo de minijuegos.
- Identificar limitaciones del hosting.
- Definir plan de ejecución.

Entregar la propuesta y esperar aprobación antes de iniciar la fase 1.

## FASE 1 — INFRAESTRUCTURA

Crear:

- Estructura.
- Configuración.
- Conexión PDO.
- Sistema de rutas.
- Plantillas.
- CSS base.
- Gestión de errores.
- Logs.
- Configuración segura.

## FASE 2 — USUARIOS

Implementar:

- Registro.
- Invitaciones.
- Validación de correo.
- Login.
- Logout.
- Recuperación de contraseña.
- Sesiones.

## FASE 3 — PERFIL

Implementar:

- Perfil.
- Avatar.
- Edad.
- Nickname.
- ID de jugador.
- Invitador.

## FASE 4 — INVITACIONES

Implementar:

- Generación.
- Gestión.
- Caducidad.
- Usos.
- Revocación.
- Historial.

## FASE 5 — AMISTADES

Implementar:

- Búsqueda por ID.
- Solicitudes.
- Aceptación.
- Rechazo.
- Cancelación.
- Lista de amigos.
- Bloqueos.

## FASE 6 — MUNDO

Implementar:

- Mapa.
- Mundos.
- Zonas.
- Misiones.
- Estados.
- Desbloqueos.

## FASE 7 — SISTEMA DE JUEGOS

Implementar:

- Protocolo.
- Integración.
- Aislamiento.
- API.
- Validación.
- Sesiones.
- Progreso.

## FASE 8 — PRIMER MINIJUEGO

Crear un minijuego sencillo para probar toda la arquitectura.

Debe servir como demostración funcional del protocolo.

## FASE 9 — PANEL ADMINISTRATIVO

Implementar:

- Dashboard.
- Usuarios.
- Progreso.
- Misiones.
- Invitaciones.
- Amistades.
- Configuración.

## FASE 10 — PRUEBAS

Realizar:

- Pruebas funcionales.
- Pruebas de seguridad.
- Pruebas de integración.
- Pruebas responsive.
- Pruebas de despliegue.

## FASE 11 — DESPLIEGUE

Preparar:

- Paquete de instalación.
- SQL.
- Configuración.
- Documentación.
- Verificación.

---

# 26. REGLAS DE TRABAJO PARA LA IA PROGRAMADORA

Estas reglas son obligatorias.

1. No generar una maqueta cuando se solicita una funcionalidad real.
2. No sustituir funcionalidades por botones decorativos.
3. No simular persistencia.
4. No declarar funcionalidades implementadas sin código funcional.
5. No generar un proyecto monolítico imposible de mantener.
6. No duplicar lógica.
7. No modificar archivos ajenos a la fase actual sin explicar el motivo.
8. No eliminar funcionalidades existentes.
9. No romper funcionalidades previamente implementadas.
10. No utilizar credenciales por defecto.
11. No exponer secretos.
12. No confiar en el navegador para validar progreso.
13. No permitir que los minijuegos accedan directamente a la base de datos.
14. No asumir que el hosting dispone de funcionalidades que no se han comprobado.
15. No inventar resultados de pruebas.
16. No utilizar servicios externos obligatorios sin aprobación.
17. No instalar dependencias innecesarias.
18. No cambiar la arquitectura sin explicar el motivo.
19. Mantener documentación actualizada.
20. Mantener una lista de funcionalidades implementadas y pendientes.
21. **Regla obligatoria para etapas con más de una fase:** Nunca diseñar ni generar un prompt o desarrollo de una etapa multi-fase usando únicamente tarjetas genéricas ni marcos textuales. Toda etapa con más de una fase requiere un mapa visual inmersivo full-bleed (análogo al mapa del mundo) y una imagen/diseño de mapa previamente acordado con el usuario.

## Protocolo obligatorio de análisis previo para etapas con más de una fase

Siempre que en un futuro análisis, diseño o generación de prompt se vaya a crear o rediseñar una **etapa/misión que contenga más de una fase**, la IA analista/diseñadora **DEBE detenerse antes de redactar el prompt o escribir código y preguntar expresamente al usuario sobre el diseño del mapa**, cubriendo como mínimo:

1. **Imagen de referencia o estilo base del mapa:** ¿Aportará el usuario una imagen de referencia en `referencias/` o desea que se proponga/genere primero el concepto visual del mapa?
2. **Escenario, perspectiva y atmósfera:** Qué entorno representa la etapa (isla, recinto, costa, montaña, interior...), paleta 16-bit, momento del día y elementos icónicos o de identidad local que deben aparecer.
3. **Ubicación de los nodos de cada fase:** En qué zona concreta del mapa se sitúa cada reto/minijuego y si existe una ruta visual sugerida entre ellos (manteniendo acceso libre en cualquier orden).
4. **Elementos interactivos secundarios (POIs) y *easter eggs*:** Qué puntos decorativos clicables desea incluir (carteles, miradores, edificios) y si quiere algún detalle secreto o guiño personalizado (siempre en pixel art SVG original, sin fotografías reales ni datos personales).
5. **Resumen integrado de retos y etiquetas de navegación:** Qué nombres cortos e iconos representan cada reto en el HUD flotante integrado del mapa y qué etiqueta de retorno se usará al volver desde los minijuegos (p. ej. `← Plano del aeropuerto`, `← Mapa del parque`).

Solo tras consensuar estas respuestas con el usuario se deberá generar el prompt de desarrollo o pasar a implementación.

## En cada fase

Deberás:

- Explicar brevemente el objetivo.
- Identificar los archivos que vas a crear.
- Identificar los archivos que vas a modificar.
- Implementar el código.
- Entregar los archivos completos cuando corresponda.
- Entregar los scripts SQL.
- Explicar cómo probarlo.
- Ejecutar pruebas cuando sea posible.
- Indicar los resultados reales.
- Actualizar la documentación.
- Actualizar el estado del proyecto.

No pasar a la siguiente fase sin verificar la anterior.

---

# 27. CRITERIOS DE ACEPTACIÓN DEL PROYECTO

Super Marta World se considerará funcional cuando:

- Un usuario pueda registrarse mediante invitación.
- El correo pueda validarse.
- El usuario pueda iniciar sesión.
- El usuario disponga de un perfil.
- El usuario disponga de un ID único.
- El usuario pueda generar invitaciones.
- El sistema registre quién invitó a quién.
- El usuario pueda buscar otros usuarios mediante ID.
- El usuario pueda enviar solicitudes.
- El destinatario pueda aceptar.
- Se establezca una amistad bidireccional.
- Se puedan gestionar amistades.
- Se puedan bloquear usuarios.
- Exista un mapa visual.
- Existan misiones.
- Existan fases.
- Se pueda registrar progreso.
- Se pueda validar el progreso en servidor.
- Exista un minijuego integrado.
- Exista un panel administrativo.
- El administrador pueda consultar usuarios y progreso.
- El administrador pueda gestionar misiones.
- El sistema funcione en el hosting previsto.
- Existan instrucciones de instalación.
- Exista documentación para generar nuevos minijuegos.
- Se hayan ejecutado y documentado las pruebas principales.

---

# 28. PRIMERA INSTRUCCIÓN

Comienza únicamente por la FASE 0.

Analiza toda la especificación y presenta:

1. Arquitectura técnica propuesta.
2. Estructura de directorios.
3. Diseño completo de la base de datos y relaciones.
4. Diseño de la API interna.
5. Protocolo de integración de minijuegos.
6. Estrategia de seguridad.
7. Diseño visual preliminar.
8. Plan de fases.
9. Riesgos técnicos.
10. Limitaciones previsibles del hosting convencional.

No generes todavía todo el código.

No avances a la FASE 1 hasta que la arquitectura haya sido presentada y aprobada.

El objetivo es construir una plataforma sólida, ampliable, segura y mantenible, que permita desarrollar Super Marta World durante meses o años sin tener que rehacer su estructura central.

**SUPER MARTA WORLD: un mundo de aventuras que crecerá misión a misión.**

# 29. PROPÓSITO HUMANO Y DISEÑO EMOCIONAL DE SUPER MARTA WORLD

## 29.1. Propósito

Super Marta World no es únicamente un videojuego. También pretende ser un espacio de creatividad, diversión, descubrimiento y, cuando los participantes lo deseen, experiencias compartidas entre familiares y amigos.

El proyecto nace con la intención de ofrecer a Marta, de 10 años, un universo que pueda disfrutar libremente, donde la tecnología, los videojuegos, los acertijos y las aventuras puedan servir como una forma natural y no invasiva de compartir experiencias.

El juego deberá priorizar siempre el bienestar emocional de los menores.

La plataforma no deberá diseñarse para persuadir emocionalmente a un menor, inducir sentimientos de culpa, generar dependencia, forzar interacciones o utilizar el juego para influir en sus sentimientos hacia una persona.

El objetivo es ofrecer experiencias positivas y voluntarias.

## 29.2. Filosofía de diseño

El universo deberá transmitir:

- Libertad.
- Diversión.
- Creatividad.
- Curiosidad.
- Exploración.
- Confianza.
- Respeto.
- Cooperación.
- Autonomía.

No se utilizarán mecánicas que impliquen presión emocional, obligación de participar, recompensas por contacto personal, penalizaciones por no jugar o mensajes que puedan generar culpa.

El juego deberá poder disfrutarse aunque el usuario no interactúe con otros jugadores.

## 29.3. Aventuras compartidas

La plataforma deberá estar preparada para incorporar experiencias cooperativas opcionales.

Estas experiencias podrán incluir:

- Resolver acertijos conjuntamente.
- Juegos de lógica.
- Aventuras por turnos.
- Construcción de escenarios.
- Exploración.
- Descubrimiento de objetos.
- Juegos de habilidad.
- Retos creativos.
- Misiones con decisiones compartidas.
- Actividades que permitan colaborar sin necesidad de chat.

Las experiencias compartidas deberán ser voluntarias.

Ningún usuario deberá sentirse obligado a participar, aceptar invitaciones o mantener una interacción.

## 29.4. Cooperación asíncrona

Priorizar mecánicas que permitan compartir una experiencia sin necesidad de estar conectados simultáneamente.

Por ejemplo:

- Un jugador puede dejar una construcción para que otro la descubra.
- Un jugador puede resolver una parte de un acertijo y otro continuar.
- Una misión puede permitir que cada jugador aporte una pieza.
- Un escenario puede evolucionar con las aportaciones voluntarias.
- Se pueden compartir descubrimientos y objetos coleccionables.

Estas mecánicas deberán evitar que el jugador sienta que está perjudicando a alguien por no participar.

No deberán existir plazos obligatorios ni penalizaciones por inactividad.

## 29.5. Interacciones voluntarias

Las interacciones entre jugadores deberán ser voluntarias.

El sistema no deberá:

- Forzar conversaciones.
- Exigir aceptar solicitudes.
- Penalizar el rechazo.
- Mostrar mensajes de culpabilidad.
- Generar alertas insistentes.
- Crear presión por conectarse.
- Mostrar mensajes emocionales relacionados con la ausencia de otro jugador.
- Convertir el tiempo de juego en una medida de afecto.

Las invitaciones a participar en aventuras deberán poder rechazarse o ignorarse sin consecuencias.

## 29.6. Misiones con narrativa positiva

Las misiones podrán utilizar historias sobre:

- Amistad.
- Aventuras.
- Exploración.
- Valentía.
- Curiosidad.
- Cooperación.
- Creatividad.
- Resolver problemas.
- Aprender.
- Descubrir.
- Superar obstáculos.

Las narrativas no deberán utilizar conflictos familiares reales, divorcios, disputas entre adultos, sentimientos de culpa, abandono, lealtades familiares o reconciliaciones personales como mecánicas de juego.

No utilizar personajes del juego para transmitir mensajes personales indirectos a un menor.

## 29.7. Privacidad y bienestar

La plataforma deberá priorizar la privacidad de los menores.

No incluir inicialmente:

- Chat abierto.
- Mensajería privada entre usuarios.
- Mensajes anónimos.
- Sistemas de presión social.
- Rankings que fomenten comparaciones personales.
- Mecánicas de recompensa por interacción afectiva.
- Seguimiento emocional.
- Cuestionarios sobre relaciones familiares.

Las funcionalidades sociales deberán ser seguras, transparentes y voluntarias.

## 29.8. Experiencia independiente

Super Marta World deberá ser un videojuego completo que pueda disfrutar cualquier usuario independientemente de quién lo haya creado, quién lo haya invitado o con quién tenga relación.

La participación de familiares o amigos deberá ser una posibilidad, nunca una condición para disfrutar del juego.

El diseño deberá permitir que cada jugador tenga su propio ritmo, sus preferencias y su autonomía.

El bienestar del menor deberá prevalecer sobre los objetivos de participación, progresión, retención o interacción de la plataforma.