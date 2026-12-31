<?php if ($s['items']) $this->insert('components/partials/shelf', ['title' => $s['title'], 'items' => $s['items'], 'carousel' => $s['carousel'] ?? false, 'sale' => $s['source'] === 'offers']);
