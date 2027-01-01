<?php
$this->layout('layouts/loja');
$this->insert('components/partials/reels', ['s' => ['title' => $title, 'items' => $reels, 'themes' => $themes, 'page' => true]]);
