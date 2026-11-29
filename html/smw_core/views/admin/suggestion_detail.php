<?php
declare(strict_types=1);
/** @var array<string, mixed> $suggestion */
/** @var array<string, array<string, string>> $statuses */
/** @var array<int, array{id: string, label: string, text: string}> $replyTemplates */
/** @var string $csrfField */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$id = (int) $suggestion['id'];
$cat = $suggestion['category_meta'];
$area = $suggestion['area_meta'];
$sub = $suggestion['sub_area_meta'];
$feel = $suggestion['feeling_meta'];
$st = $suggestion['status_meta'];
$tags = is_array($suggestion['quick_tags'] ?? null) ? $suggestion['quick_tags'] : [];
$ctx = is_array($suggestion['context'] ?? null) ? $suggestion['context'] : [];
$isUrgent = !empty($suggestion['is_urgent_bug']);
$currentStatus = (string) ($suggestion['status'] ?? 'new');
$currentReply = (string) ($suggestion['admin_public_reply'] ?? '');
$currentNote = (string) ($suggestion['admin_internal_note'] ?? '');
$defaultNotifyChecked = in_array($currentStatus, ['planned', 'done'], true) || $currentReply !== '';
?>

<div class="adm-back-row">
    <a href="/merengue/suggestions" class="adm-btn adm-btn-ghost adm-btn-sm">← Volver al Buzón de ideas</a>
    <span class="adm-muted">Sugerencia #<?= $id ?> · Recibida el <?= $e($suggestion['created_at_formatted']) ?> (Europe/Madrid)</span>
</div>

<div class="adm-suggestion-detail-grid">
    <!-- COLUMNA IZQUIERDA: FICHA COMPLETA ESTRUCTURADA -->
    <section class="adm-card adm-suggestion-card<?= $isUrgent ? ' adm-suggestion-card--urgent' : '' ?>">
        <header class="adm-suggestion-head">
            <div>
                <div class="adm-suggestion-title-row">
                    <h1 class="adm-h1">Idea #<?= $id ?></h1>
                    <span class="adm-badge <?= $e($st['admin_badge']) ?>">
                        <?= $e($st['icon']) ?> <?= $e($st['admin_label']) ?>
                    </span>
                    <?php if ($isUrgent): ?>
                        <span class="adm-badge adm-badge-danger">🛑 Fallo bloqueante</span>
                    <?php endif; ?>
                </div>
                <p class="adm-muted">
                    Enviada por
                    <a href="/merengue/users/<?= (int) $suggestion['user_id'] ?>" class="adm-inline-link">
                        <strong><?= $e($suggestion['user_nickname']) ?></strong>
                    </a>
                    <code><?= $e($suggestion['user_player_id']) ?></code>
                    · <a href="/merengue/users/<?= (int) $suggestion['user_id'] ?>" class="adm-inline-link">Abrir ficha del jugador ↗</a>
                </p>
            </div>
        </header>

        <div class="adm-suggestion-pills">
            <div class="adm-suggestion-pill-box">
                <span class="adm-suggestion-pill-label">Categoría</span>
                <strong><?= $e($cat['icon']) ?> <?= $e($cat['label']) ?></strong>
            </div>
            <div class="adm-suggestion-pill-box">
                <span class="adm-suggestion-pill-label">Lugar del juego</span>
                <strong>
                    <?= $e($area['icon']) ?> <?= $e($area['label']) ?>
                    <?php if (is_array($sub)): ?>
                        <span class="adm-muted">· <?= $e($sub['icon']) ?> <?= $e($sub['label']) ?></span>
                    <?php endif; ?>
                </strong>
            </div>
            <div class="adm-suggestion-pill-box">
                <span class="adm-suggestion-pill-label">Emoción / Impacto</span>
                <strong><?= $e($feel['icon']) ?> <?= $e($feel['label']) ?></strong>
            </div>
        </div>

        <?php if ($tags !== []): ?>
            <div class="adm-suggestion-block">
                <h2 class="adm-h3">Pistas rápidas seleccionadas</h2>
                <div class="adm-suggestion-tag-row">
                    <?php foreach ($tags as $tag): ?>
                        <span class="adm-mini-badge adm-mini-badge--info"># <?= $e($tag['label']) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="adm-suggestion-block">
            <h2 class="adm-h3"><?= $e($suggestion['prompt_primary_label']) ?></h2>
            <div class="adm-suggestion-quote"><?= nl2br($e($suggestion['prompt_primary'])) ?></div>
        </div>

        <?php if (!empty($suggestion['prompt_secondary'])): ?>
            <div class="adm-suggestion-block">
                <h2 class="adm-h3"><?= $e($suggestion['prompt_secondary_label']) ?></h2>
                <div class="adm-suggestion-quote adm-suggestion-quote--secondary">
                    <?= nl2br($e($suggestion['prompt_secondary'])) ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="adm-suggestion-block adm-suggestion-context">
            <h2 class="adm-h3">Contexto técnico seguro (sin PII)</h2>
            <div class="adm-context-pills">
                <?php if (!empty($ctx['device_label'])): ?>
                    <span class="adm-mini-badge"><?= $e($ctx['device_label']) ?></span>
                <?php endif; ?>
                <?php if (!empty($ctx['display_mode_label'])): ?>
                    <span class="adm-mini-badge"><?= $e($ctx['display_mode_label']) ?></span>
                <?php endif; ?>
                <?php if (!empty($ctx['source_path'])): ?>
                    <span class="adm-mini-badge">Origen: <code><?= $e($ctx['source_path']) ?></code></span>
                <?php else: ?>
                    <span class="adm-mini-badge">Origen: acceso directo a <code>/ideas</code></span>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($suggestion['reviewer_name']) || ($suggestion['reviewed_at_formatted'] ?? '—') !== '—'): ?>
            <div class="adm-suggestion-audit-line">
                Última gestión:
                <strong><?= $e($suggestion['reviewed_at_formatted'] ?? '—') ?></strong>
                <?php if (!empty($suggestion['reviewer_name'])): ?>
                    por <strong><?= $e($suggestion['reviewer_name']) ?></strong>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- COLUMNA DERECHA: FORMULARIO DE GESTIÓN Y RESPUESTA UNIDIRECCIONAL -->
    <aside class="adm-card adm-suggestion-manage-card" aria-labelledby="manage-suggestion-title">
        <h2 id="manage-suggestion-title" class="adm-h2">Gestión y respuesta al jugador</h2>
        <p class="adm-muted">
            Actualiza el estado de la idea y, si lo deseas, deja un mensaje breve de agradecimiento o aviso (unidireccional, sin chat).
        </p>

        <form method="post"
              action="/merengue/suggestions/<?= $id ?>/update"
              class="adm-form adm-mt-sm"
              data-suggestion-manage-form
              data-moderation-form>
            <?= $csrfField ?>

            <div class="adm-field">
                <label for="sg_status" class="adm-label">Estado de la sugerencia</label>
                <select id="sg_status" name="status" class="adm-select" data-suggestion-status required>
                    <?php foreach ($statuses as $stCode => $stMeta): ?>
                        <option value="<?= $e($stCode) ?>"<?= $currentStatus === $stCode ? ' selected' : '' ?>>
                            <?= $e($stMeta['icon'] . ' ' . $stMeta['admin_label'] . ' (' . $stMeta['player_label'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="adm-help">Entre paréntesis aparece cómo verá el estado el jugador en «Mis ideas enviadas».</span>
            </div>

            <div class="adm-field">
                <div class="adm-label-row">
                    <label for="sg_public_reply" class="adm-label">Respuesta amigable para el jugador (opcional, máx. 280 chars)</label>
                    <span class="adm-char-counter" data-char-counter="sg_public_reply"><?= mb_strlen($currentReply, 'UTF-8') ?> / 280</span>
                </div>

                <div class="adm-reply-templates" aria-label="Plantillas de respuesta rápida en 1 clic">
                    <?php foreach ($replyTemplates as $tpl): ?>
                        <button type="button"
                                class="adm-template-btn"
                                data-reply-template="<?= $e($tpl['text']) ?>">
                            <?= $e($tpl['label']) ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <textarea id="sg_public_reply"
                          name="admin_public_reply"
                          class="adm-textarea"
                          rows="4"
                          maxlength="280"
                          placeholder="Mensaje breve y cercano visible en la tarjeta del jugador…"
                          data-reply-textarea
                          data-char-target="sg_public_reply"
                          data-char-max="280"><?= $e($currentReply) ?></textarea>
                <span class="adm-help">Visible solo para este jugador en <code>/ideas#my-ideas</code>. Sin botón de responder.</span>
            </div>

            <label class="adm-check adm-notify-check">
                <input type="checkbox"
                       name="notify_user"
                       value="1"
                       data-suggestion-notify
                       <?= $defaultNotifyChecked ? 'checked' : '' ?>>
                <span>
                    <strong>Avisar al jugador en sus notificaciones</strong>
                    <small class="adm-help-inline">Envía un aviso amigable a <code>/notifications</code> con enlace directo al Taller de Ideas.</small>
                </span>
            </label>

            <div class="adm-field">
                <div class="adm-label-row">
                    <label for="sg_internal_note" class="adm-label">Nota interna privada (solo visible en /merengue)</label>
                    <span class="adm-char-counter" data-char-counter="sg_internal_note"><?= mb_strlen($currentNote, 'UTF-8') ?> / 500</span>
                </div>
                <textarea id="sg_internal_note"
                          name="admin_internal_note"
                          class="adm-textarea"
                          rows="3"
                          maxlength="500"
                          placeholder="Apuntes técnicos, versión prevista o seguimiento interno…"
                          data-char-target="sg_internal_note"
                          data-char-max="500"><?= $e($currentNote) ?></textarea>
                <span class="adm-help">Nunca se muestra al jugador ni se incluye en notificaciones.</span>
            </div>

            <div class="adm-suggestion-form-actions">
                <button type="submit"
                        class="adm-btn adm-btn-primary"
                        data-moderation-submit
                        data-submitting-label="Guardando cambios…">
                    Guardar cambios
                </button>
            </div>
        </form>
    </aside>
</div>
