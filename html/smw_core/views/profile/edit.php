<?php
declare(strict_types=1);
/** @var array<string, mixed> $profile */
/** @var array<string, array{label: string, file: string}> $avatars */
/** @var array{min: string, max: string} $birthDateBounds */
/** @var array<int, string> $errors */
/** @var string $csrfField */
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$selectedAvatar = (string) ($profile['avatar_key'] ?? 'marta_explorer');
$birthDateMin = (string) ($birthDateBounds['min'] ?? '');
$birthDateMax = (string) ($birthDateBounds['max'] ?? '');
$birthDateVal = is_string($profile['birth_date'] ?? null) ? $profile['birth_date'] : '';
?>
<section class="smw-card">
    <h1 class="smw-title">Editar perfil</h1>
    <p class="smw-subtitle">Tu ID público (<strong><?= $e($profile['player_id'] ?? '') ?></strong>) es permanente y no puede modificarse.</p>

    <?php if ($errors !== []): ?>
        <div class="smw-alert smw-alert-error" role="alert">
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= $e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="/profile/edit" class="smw-form">
        <?= $csrfField ?>

        <div class="smw-field">
            <label for="nickname">Nickname *</label>
            <input id="nickname" name="nickname" type="text" required minlength="3" maxlength="20"
                   value="<?= $e($profile['nickname'] ?? '') ?>">
        </div>

        <div class="smw-field">
            <label for="birth_date">Fecha de cumpleaños (opcional, siempre privada)</label>
            <input id="birth_date" name="birth_date" type="date"
                   min="<?= $e($birthDateMin) ?>" max="<?= $e($birthDateMax) ?>"
                   value="<?= $e($birthDateVal) ?>">
            <small>Tu fecha de cumpleaños nunca se muestra en tu perfil público. Puedes dejarla vacía si prefieres no indicarla.</small>
        </div>

        <fieldset class="smw-field">
            <legend>Elige tu avatar de Super Marta World *</legend>
            <div class="smw-avatar-grid">
                <?php foreach ($avatars as $key => $info): ?>
                    <label class="smw-avatar-option">
                        <input type="radio" name="avatar_key" value="<?= $e($key) ?>" <?= $selectedAvatar === $key ? 'checked' : '' ?>>
                        <img src="/assets/images/avatars/<?= $e($info['file']) ?>" alt="<?= $e($info['label']) ?>">
                        <span><?= $e($info['label']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div class="smw-actions">
            <button type="submit" class="smw-btn smw-btn-primary">Guardar cambios</button>
            <a href="/profile" class="smw-btn smw-btn-ghost">Cancelar</a>
        </div>
    </form>
</section>
