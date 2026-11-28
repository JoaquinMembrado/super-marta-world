# Sistema de Amistades, Bloqueos y Notificaciones (Fase 2)

## 1. Búsqueda de jugadores
- Exclusivamente por `player_id` (`POST /friends/search`) con limitación de peticiones (`rate_limits`, 20 búsquedas / 5 min). No se permite búsqueda por correo ni listados masivos.
- Si el jugador buscado ha bloqueado al solicitante, la búsqueda devuelve el mismo mensaje genérico de jugador no encontrado/disponible para no revelar bloqueos.

## 2. Solicitudes y amistades bidireccionales
- Estados de `friendship_requests`: `pending`, `accepted`, `rejected`, `cancelled` (mostrados en español en la interfaz).
- Se impiden solicitudes a uno mismo, duplicadas, cuando ya existe amistad o cuando existe algún bloqueo entre ambos usuarios.
- Si existe una solicitud pendiente en sentido contrario, enviar solicitud o aceptar desde el perfil/búsqueda acepta la solicitud existente dentro de una transacción sin duplicar registros.
- Al aceptar (`POST /friends/accept`), la amistad se guarda en `friendships` con orden canónico `user_a_id < user_b_id` y clave única `(user_a_id, user_b_id)`.
- Eliminar amistad (`POST /friends/remove`) elimina la fila de `friendships`; se permite volver a enviar una solicitud en el futuro sin generar duplicados ni mensajes culpabilizadores.

## 3. Bloqueos (`/blocks`)
- Bloquear (`POST /blocks/add`) registra el bloqueo en `user_blocks`, elimina cualquier amistad existente y cancela solicitudes pendientes entre ambos usuarios dentro de una transacción.
- Desbloquear (`POST /blocks/remove`) elimina el bloqueo pero **no** restaura amistades anteriores.
- El usuario bloqueado no recibe notificaciones ni detalles sobre quién lo ha bloqueado.

## 4. Notificaciones internas (`/notifications`)
- Persisten en `notifications` (`friendship_received`, `friendship_accepted`, `invitation_used`, `invitation_revoked`) con ventana de deduplicación de 60 segundos y marcado individual o global como leídas (`POST /notifications/read`).
- Sin chat privado, sin notificaciones push y sin mensajes de presión emocional.
