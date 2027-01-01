<li class="home-item" data-row>
    <label class="studio-field studio-label">Produto<input class="studio-input" name="<?= $base ?>[picks][<?= $i ?>]" list="site-pecas" maxlength="255" value="<?= htmlspecialchars((string)$pick) ?>" placeholder="Escreva o nome e escolha"></label>
    <?php $this->insert('components/site/partials/controls') ?>
</li>
