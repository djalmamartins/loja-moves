<?php
/**
 * Assinatura de quem fez a loja, igual em todos os layouts. Texto, logo e endereço vêm de config/cms.php, que é da
 * plataforma: o lojista não tira por aqui. O logo vai junto da página e herda a cor do texto, no claro ou no escuro.
 */
$text = cms('credit');
$file = moves_container_path('cms', 'studio') . '/v1/assets/images/' . cms('maker_logo');
$logo = $text !== '' && is_file($file) ? (string)file_get_contents($file) : '';
$box = preg_match('/viewBox="([\d. -]+)"/', $logo, $found) ? $found[1] : '';
preg_match_all('~<path d="[^"<>]+"/>~', $logo, $shapes);
?>
<?php if ($text !== ''): ?><a class="maker" href="<?= htmlspecialchars(cms('maker_url')) ?>" target="_blank" rel="noopener" aria-label="<?= htmlspecialchars("{$text} amor pela " . cms('maker')) ?>. Abre em outra aba"><span><?= htmlspecialchars($text) ?></span><svg class="maker__heart" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21C5.6 16.3 2.2 12.6 2.2 8.4A5.3 5.3 0 0 1 12 5.6a5.3 5.3 0 0 1 9.8 2.8c0 4.2-3.4 7.9-9.8 12.6Z"/></svg><?php if ($box !== '' && $shapes[0]): ?><svg class="maker__logo" viewBox="<?= $box ?>" aria-hidden="true"><?= implode('', $shapes[0]) ?></svg><?php else: ?><strong><?= htmlspecialchars(cms('maker')) ?></strong><?php endif; ?></a><?php endif; ?>
