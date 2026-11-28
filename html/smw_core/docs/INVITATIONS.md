# Sistema de Invitaciones (Fase 2)

## 1. Funcionamiento
- Gestionado desde `/invitations` (`GET /invitations`, `POST /invitations/create`, `POST /invitations/revoke`).
- Cada código sigue el formato `SMW-XXXX-XXXX` generado con `random_int()` y almacenado con `code_hash` (SHA-256) y `code_display` para consulta y copiado por el creador.
- Durante el registro, `InvitationService::lockAndValidateForRegistration()` bloquea la fila (`SELECT ... FOR UPDATE`) para impedir que registros simultáneos consuman más usos de los permitidos.
- La invitación es independiente de la amistad: no crea relación de amistad automática entre invitador e invitado.

## 2. Reglas configurables (`config.example.php` / `config.local.php`)
- `invitations.max_active_per_user`: máximo de invitaciones activas simultáneas por jugador (por defecto `10`).
- `invitations.max_total_per_user`: máximo histórico por jugador (`25`).
- `invitations.max_uses_per_code`: usos máximos permitidos por código (`5`).
- `invitations.default_ttl_days` (`14`) / `max_ttl_days` (`90`) / `allow_no_expiration` (`true`).
- `invitations.allow_creator_revoke` (`true`).
- Las reglas globales se configuran en servidor y no pueden ser alteradas por los jugadores.

## 3. Revocación, caducidad e historial
- Las fechas de caducidad se calculan y comparan estrictamente en `UTC`.
- El creador puede revocar sus invitaciones activas; esto impide futuros registros y genera una notificación discreta (`invitation_revoked`), conservando intactos los registros históricos de `invitation_uses`.
