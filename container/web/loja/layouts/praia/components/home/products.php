<?php
// A primeira vitrine em carrossel mostra um pedaço do quarto produto; as outras mostram três inteiros.
if ($s['items']) $this->insert('components/partials/shelf', ['title' => $s['title'], 'items' => $s['items'], 'carousel' => $s['carousel'] ?? false, 'peek' => !empty($s['carousel']) && $s['turn'] === 1]);
