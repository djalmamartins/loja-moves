<?php
/** Botão que sugere o tamanho. Fica dentro do formulário de compra, e cada peça traz a tabela dela em data-fit. O tamanho.js mostra o botão. */
use Source\Services\Shop\SizeGuide;

?>
<button class="fit-open" type="button" data-fit-open aria-haspopup="dialog" hidden><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 8h19v8h-19zM6.5 8v3.5M10.2 8v5M13.8 8v3.5M17.5 8v5"/></svg><?= htmlspecialchars(SizeGuide::label()) ?></button>
