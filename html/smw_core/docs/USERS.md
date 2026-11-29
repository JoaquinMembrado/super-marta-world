# Perfiles de Jugador, ID Único y Privacidad (Fase 2)

## 1. ID público de jugador
- Formato definitivo: `SMW-XXXXXX` (6 caracteres alfanuméricos de alfabeto sin caracteres ambiguos `0/O`, `1/I`).
- Generado criptográficamente con `random_int()` verificando unicidad en `users.player_id`. Es permanente y no modificable.

## 2. Perfil propio (`/profile`, `/profile/edit` y `/profile/password`)
- Muestra avatar, nickname, ID de jugador con botón de copiado al portapapeles, fecha de registro, invitador, contadores sociales y datos privados (correo y fecha de cumpleaños opcional con edad calculada dinámicamente).
- Permite editar nickname, avatar y fecha de cumpleaños opcional (selector nativo `<input type="date">` validado en servidor por `BirthDateValidator` para fechas reales de calendario correspondientes a 4–120 años en `Europe/Madrid`, siempre privada y borrable dejando el campo vacío), además de cambiar la contraseña desde `/profile/password`.
- En `audit_logs` nunca se guarda el valor real de `birth_date`, únicamente el indicador booleano `birth_date_set`.
- **Limitación documentada:** el cambio de correo electrónico no está habilitado en esta fase porque requiere un flujo dedicado de doble verificación; queda excluido de la interfaz de edición.
- Deja espacio reservado para módulos de fases futuras (mundos, misiones, logros, objetos y recompensas) sin simular datos ficticios.

## 3. Avatares
- Selección cerrada de 6 avatares pixel-art SVG originales en `/assets/images/avatars/` (`avatar-marta.svg`, `avatar-star.svg`, `avatar-forest.svg`, `avatar-cloud.svg`, `avatar-crystal.svg`, `avatar-fox.svg`) para evitar riesgos asociados a la subida libre de archivos.

## 4. Perfil público (`/players/{playerId}`) y privacidad por defecto
- Muestra exclusivamente nickname, avatar, ID de jugador y fecha de registro.
- Oculta correo electrónico, fecha de cumpleaños, edad calculada, tokens, datos de autenticación, historial de acceso e invitador.
- Si el usuario visitante está bloqueado por el titular del perfil público, el sistema responde con `404` genérico sin revelar que existe un bloqueo.
