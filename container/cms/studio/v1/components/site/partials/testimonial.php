<?php $e = static fn($v): string => htmlspecialchars((string)$v); $name = "{$base}[items][{$i}]"; ?>
<li class="home-item" data-row>
    <label class="studio-field studio-label">O que o cliente disse<textarea class="studio-input" name="<?= $name ?>[text]" rows="4" maxlength="400"><?= $e($item['text'] ?? '') ?></textarea></label>
    <label class="studio-field studio-label">Nome<input class="studio-input" name="<?= $name ?>[name]" maxlength="60" value="<?= $e($item['name'] ?? '') ?>"></label>
    <label class="studio-field studio-label">Cidade ou produto<input class="studio-input" name="<?= $name ?>[detail]" maxlength="60" value="<?= $e($item['detail'] ?? '') ?>" placeholder="Vazio não mostra"></label>
    <label class="studio-field studio-label">Nota que ele deu<select class="studio-select" name="<?= $name ?>[rating]"><option value="0">Não mostrar</option><?php foreach ([5, 4, 3, 2, 1] as $stars): ?><option value="<?= $stars ?>" <?= (int)($item['rating'] ?? 0) === $stars ? 'selected' : '' ?>><?= $stars ?></option><?php endforeach; ?></select></label>
    <?php $this->insert('components/site/partials/controls') ?>
</li>
